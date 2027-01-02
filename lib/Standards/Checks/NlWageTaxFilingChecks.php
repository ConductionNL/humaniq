<?php

/**
 * NL Wage-Tax Filing Check Provider
 *
 * Executable checks for the Dutch loonaangifte filing + retention rules of the
 * payroll corpus (lib/Standards/rules/payroll.json), mapped onto the
 * LoonaangifteFiling object type: the filing must be electronic with a valid
 * tijdvak (nl-loonaangifte-tijdvak), submitted on or before the statutory
 * deadline (nl-loonaangifte-termijn), the payroll records retained for at
 * least 7 years (nl-loonadministratie-bewaarplicht), the tijdvakcode consistent
 * with the period + tijdvak (nl-loonaangifte-tijdvakcode), the deadline
 * correctly derived as period end + one calendar month with no weekend/holiday
 * extension (nl-loonaangifte-deadline-derivation), and an unsent filing not
 * approaching or past its deadline (nl-loonaangifte-deadline-alert). Each
 * predicate is side-effect free; the seedObjects() sample satisfies them all.
 *
 * Converted in part to the table-backed check form
 * (rules-onto-or-decision-tables, next conversion wave):
 * `nl-loonaangifte-tijdvak` (electronic filing x a recognised tijdvak) and
 * `nl-loonaangifte-tijdvakcode` (the code LH 210 expects for the period) are
 * declared as OpenRegister decision tables via the ProvidesTables
 * capability; their closures stay as legacyChecks(), the oracle
 * NlWageTaxFilingTableParityTest compares with, never registered in the
 * engine. The termijn and bewaarplicht rules only delegate to the shared
 * FilingDates arithmetic, the deadline derivation recomputes the deadline,
 * the alert counts days to it and the drift rule compares the message with
 * its run: those stay closures.
 *
 * @category Standards
 * @package  OCA\Humaniq\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use DateTimeImmutable;
use OCA\Humaniq\Payroll\Loonaangifte\MessageDrift;
use OCA\Humaniq\Standards\RuleParameters;
use OCA\Humaniq\Support\ChecksFilingDeadlines;
use Override;

/**
 * Dutch loonaangifte filing + payroll-record-retention executable checks.
 */
final class NlWageTaxFilingChecks implements CheckProvider, ProvidesTables, SeedsObjects {

	use BuildsSatisfiedTables;
	use ChecksFilingDeadlines;

	/**
	 * {@inheritDoc}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MessageDrift is a stateless comparison helper with static functions, read the same way by every check provider.
	 *
	 * @return array<string, array<string, callable>>
	 */
	#[Override]
	public static function checks(): array {
		return [
			'LoonaangifteFiling' => [
				// AWR art. 19 — the loonaangifte is filed and paid no later than the
				// deadline (last working day of the month following the wage period).
				'nl-loonaangifte-termijn' => self::forLoonaangifte(self::submittedByDeadline(...)),
				// AWR art. 52 lid 4 — payroll administration is retained at least 7 years
				// after the end of the relevant financial year of the period.
				'nl-loonadministratie-bewaarplicht' => self::forLoonaangifte(self::retainedSevenYears(...)),
				// AWR art. 19 / LH 210 — the deadline is period end + 1 calendar month, no
				// weekend/holiday extension.
				'nl-loonaangifte-deadline-derivation' => self::forNlLoonaangifte(self::deadlineDerivationCorrect(...)),
				// AWR art. 19 — an unsent filing does not sit within 14 days of, or past, its deadline.
				'nl-loonaangifte-deadline-alert' => self::forNlLoonaangifte(self::deadlineNotAlerting(...)),
				// Gegevensspecificaties 2026 p39-55 (0001, 0002, 2315): the message reports
				// the run's figures, so a run recalculated after the message was made, or
				// whose wage tax changed, leaves a message that no longer matches it
				// (filings-wage-tax-message D4).
				'nl-loonaangifte-message-drift' => self::forNlLoonaangifte(MessageDrift::matchesRun(...)),
			],
		];

	}//end checks()

	/**
	 * {@inheritDoc}
	 *
	 * `nl-loonaangifte-tijdvak`: a loonaangifte not filed electronically, or
	 * for a tijdvak outside maand/vierweken/kwartaal/jaar, fails.
	 * `nl-loonaangifte-tijdvakcode`: an NL loonaangifte past concept without a
	 * tijdvakcode, or with one other than LH 210 expects for its period, fails.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	#[Override]
	public static function tables(): array {
		return [
			'LoonaangifteFiling' => [
				// Wet LB 1964 art. 28 / AWR art. 19 — the loonaangifte is filed
				// electronically for each wage period (a recognised NL tijdvak).
				'nl-loonaangifte-tijdvak' => self::nlLoonaangifteTijdvakRule(),
				// Belastingdienst LH 210 (2026) — the tijdvakcode matches the period + tijdvak.
				'nl-loonaangifte-tijdvakcode' => self::nlLoonaangifteTijdvakcodeRule(),
			],
		];

	}//end tables()

	/**
	 * The nl-loonaangifte-tijdvak rule: its input derivation and decision table.
	 *
	 * @return array<string, mixed>
	 */
	private static function nlLoonaangifteTijdvakRule(): array {
		return [
			'derive' => static fn (array $object): array => [
				'loonaangifte' => (($object['filingType'] ?? '') === 'loonaangifte'),
				'electronic' => (($object['electronicallyFiled'] ?? false) === true),
				'tijdvak' => (string)($object['tijdvak'] ?? ''),
			],
			'table' => self::satisfiedTable(
				[['name' => 'loonaangifte', 'type' => 'boolean'], ['name' => 'electronic', 'type' => 'boolean'], ['name' => 'tijdvak', 'type' => 'string']],
				[
					['id' => 'electronic-for-a-known-tijdvak', 'inputEntries' => ['true', 'true', 'in ("maand","vierweken","kwartaal","jaar")'], 'outputEntries' => [true]],
					['id' => 'not-electronic-or-unknown-tijdvak', 'inputEntries' => ['true', '-', '-'], 'outputEntries' => [false]],
				]
			),
		];

	}//end nlLoonaangifteTijdvakRule()

	/**
	 * The nl-loonaangifte-tijdvakcode rule: its input derivation and decision table.
	 *
	 * @return array<string, mixed>
	 */
	private static function nlLoonaangifteTijdvakcodeRule(): array {
		return [
			'derive' => static fn (array $object): array => self::tijdvakcodeInputs($object),
			'table' => self::satisfiedTable(
				[['name' => 'nlLoonaangifte', 'type' => 'boolean'], ['name' => 'codeRecorded', 'type' => 'boolean'], ['name' => 'concept', 'type' => 'boolean'], ['name' => 'codeAsExpected', 'type' => 'boolean']],
				[
					['id' => 'code-missing-after-concept', 'inputEntries' => ['true', 'false', 'false', '-'], 'outputEntries' => [false]],
					['id' => 'code-not-the-expected', 'inputEntries' => ['true', 'true', '-', 'false'], 'outputEntries' => [false]],
				]
			),
		];

	}//end nlLoonaangifteTijdvakcodeRule()

	/**
	 * The tijdvakcode table's inputs: whether this is an NL loonaangifte,
	 * whether a code is recorded, whether the filing is still a concept, and
	 * whether the code is the one expected (also true when the corpus has no
	 * code parameters or no code is expected for the period).
	 *
	 * @param array<string, mixed> $object The LoonaangifteFiling.
	 *
	 * @return array{nlLoonaangifte: bool, codeRecorded: bool, concept: bool, codeAsExpected: bool}
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function tijdvakcodeInputs(array $object): array {
		$tijdvakcode = trim((string)($object['tijdvakcode'] ?? ''));
		$parameters = self::tijdvakcodeParameters();
		$expected = ($parameters === null ? null : self::expectedTijdvakcode($object, $parameters));

		return [
			'nlLoonaangifte' => self::isNlLoonaangifte($object),
			'codeRecorded' => ($tijdvakcode !== ''),
			'concept' => ((string)($object['status'] ?? 'concept') === 'concept'),
			'codeAsExpected' => ($expected === null || $tijdvakcode === $expected),
		];

	}//end tijdvakcodeInputs()

	/**
	 * A predicate that holds for every filing that is not a loonaangifte and applies the rule to one.
	 *
	 * @param callable $rule The rule for a loonaangifte filing.
	 *
	 * @return \Closure(array<string, mixed>): bool
	 */
	private static function forLoonaangifte(callable $rule): \Closure {
		return static fn (array $object): bool => (($object['filingType'] ?? '') !== 'loonaangifte') || $rule($object);

	}//end forLoonaangifte()

	/**
	 * A predicate that holds for every filing that is not a Dutch loonaangifte and applies the rule to one.
	 *
	 * @param callable $rule The rule for a Dutch loonaangifte, given the filing and the context.
	 *
	 * @return \Closure(array<string, mixed>, array<string, mixed>=): bool
	 */
	private static function forNlLoonaangifte(callable $rule): \Closure {
		return static fn (array $object, array $context = []): bool => self::isNlLoonaangifte($object) === false || $rule($object, $context);

	}//end forNlLoonaangifte()

	/**
	 * Whether the filing was transmitted electronically for a recognised NL tijdvak.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function filedElectronicallyForNlTijdvak(array $object): bool {
		return (($object['electronicallyFiled'] ?? false) === true)
			&& in_array((string)($object['tijdvak'] ?? ''), ['maand', 'vierweken', 'kwartaal', 'jaar'], true);

	}//end filedElectronicallyForNlTijdvak()

	/**
	 * Whether the filing was submitted on or before its deadline.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilingDates is a stateless date helper with static functions, read the same way by every filing check.
	 *
	 * @return bool
	 */
	private static function submittedByDeadline(array $object): bool {
		return FilingDates::onOrBeforeDeadline($object, 'submittedDate');

	}//end submittedByDeadline()

	/**
	 * Whether the payroll administration is retained at least 7 years after the period.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilingDates is a stateless date helper with static functions, read the same way by every filing check.
	 *
	 * @return bool
	 */
	private static function retainedSevenYears(array $object): bool {
		return FilingDates::retainedYearsAfterPeriod($object, 7);

	}//end retainedSevenYears()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, mixed>>
	 */
	#[Override]
	public static function seedSpec(): array {
		return [];
	}//end seedSpec()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	#[Override]
	public static function seedObjects(): array {
		return [
			'LoonaangifteFiling' => [
				[
					'period' => '2026-01',
					'jurisdiction' => 'NL',
					'filingType' => 'loonaangifte',
					'tijdvak' => 'maand',
					// 2026-02-28 (a Saturday) is the correct calendar-exact deadline for
					// the 2026-01 period — nl-loonaangifte-deadline-derivation asserts no
					// weekend/holiday extension, so this is NOT the same as "last working day".
					'deadline' => '2026-02-28',
					'submittedDate' => '2026-02-20',
					'paidDate' => '2026-02-20',
					'electronicallyFiled' => true,
					'retainedUntil' => '2033-12-31',
					'status' => 'verzonden',
					'tijdvakcode' => '6010',
				],
			],
		];

	}//end seedObjects()

	/**
	 * True when the object is an NL loonaangifte filing (the scope of the
	 * lifecycle-related tijdvakcode/deadline checks — DE/FR/US filings and
	 * non-loonaangifte filingTypes are unaffected).
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function isNlLoonaangifte(array $object): bool {
		return (string)($object['filingType'] ?? '') === 'loonaangifte' && (string)($object['jurisdiction'] ?? '') === 'NL';
	}//end isNlLoonaangifte()

	/**
	 * True when the filing's tijdvakcode is consistent with its period + tijdvak
	 * per the nl-loonaangifte-tijdvakcode rule's `parameters` code tables (read
	 * from the corpus, never hard-coded here). A non-concept filing with no
	 * tijdvakcode at all is a violation; a concept filing may still be missing
	 * one. When the period/tijdvak shape yields no deterministic expectation
	 * (e.g. an unrecognised vierweken period format), the check does not flag —
	 * only structured, decidable mismatches are reported.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function tijdvakcodeConsistent(array $object): bool {
		$tijdvakcode = trim((string)($object['tijdvakcode'] ?? ''));
		if ($tijdvakcode === '') {
			return (string)($object['status'] ?? 'concept') === 'concept';
		}

		$parameters = self::tijdvakcodeParameters();
		if ($parameters === null) {
			return true;
		}

		$expected = self::expectedTijdvakcode($object, $parameters);

		return $expected === null || $tijdvakcode === $expected;
	}//end tijdvakcodeConsistent()

	/**
	 * The `parameters` object of the nl-loonaangifte-tijdvakcode corpus rule, or
	 * null when the rule is missing from the catalogue.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function tijdvakcodeParameters(): ?array {
		return (new RuleParameters())->forRule('nl-loonaangifte-tijdvakcode');
	}//end tijdvakcodeParameters()

	/**
	 * The expected tijdvakcode for a filing's period + tijdvak, per the rule's
	 * code tables. Returns null when the tijdvak/period shape has no
	 * deterministic mapping (e.g. `jaar` needs only the year, `maand` needs
	 * YYYY-MM, and `vierweken` needs a YYYY-P## period-index convention not
	 * otherwise modelled on this schema).
	 *
	 * @param array<string, mixed> $object          The filing.
	 * @param array<string, mixed> $parameters The rule's parameters.
	 *
	 * @return string|null
	 */
	private static function expectedTijdvakcode(array $object, array $parameters): ?string {
		$period = (string)($object['period'] ?? '');

		return match ((string)($object['tijdvak'] ?? '')) {
			'jaar' => self::jaarCode($parameters),
			'maand' => self::maandCode($period, $parameters),
			'vierweken' => self::vierwekenCode($period, $parameters),
			default => null,
		};
	}//end expectedTijdvakcode()

	/**
	 * The rule's code for a `jaar` filing.
	 *
	 * @param array<string, mixed> $parameters The rule's parameters.
	 *
	 * @return string|null
	 */
	private static function jaarCode(array $parameters): ?string {
		$jaarCode = ($parameters['jaarCode'] ?? null);
		return $jaarCode !== null ? (string)$jaarCode : null;

	}//end jaarCode()

	/**
	 * The rule's code for a `maand` filing's YYYY-MM period.
	 *
	 * @param string               $period     The filing's period.
	 * @param array<string, mixed> $parameters The rule's parameters.
	 *
	 * @return string|null
	 */
	private static function maandCode(string $period, array $parameters): ?string {
		if (preg_match('/^\d{4}-(\d{2})$/', $period, $match) !== 1) {
			return null;
		}

		$maandCodes = (is_array($parameters['maandCodes'] ?? null) === true) ? $parameters['maandCodes'] : [];
		return isset($maandCodes[$match[1]]) === true ? (string)$maandCodes[$match[1]] : null;

	}//end maandCode()

	/**
	 * The rule's code for a `vierweken` filing's YYYY-P## period.
	 *
	 * @param string               $period     The filing's period.
	 * @param array<string, mixed> $parameters The rule's parameters.
	 *
	 * @return string|null
	 */
	private static function vierwekenCode(string $period, array $parameters): ?string {
		if (preg_match('/^\d{4}-P(\d{2})$/', $period, $match) !== 1) {
			return null;
		}

		$codes = (is_array($parameters['vierwekenCodes'] ?? null) === true) ? $parameters['vierwekenCodes'] : [];
		$index = ((int)$match[1] - 1);
		return isset($codes[$index]) === true ? (string)$codes[$index] : null;

	}//end vierwekenCode()

	/**
	 * True when the filing's deadline equals period end + 1 calendar month, with
	 * no weekend/holiday extension. Only `maand` (YYYY-MM) and `jaar` (YYYY..)
	 * periods carry a calendar-derivable period end on this schema; `vierweken`
	 * deadlines follow a different statutory table and are out of scope here.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function deadlineDerivationCorrect(array $object): bool {
		$tijdvak = (string)($object['tijdvak'] ?? '');
		$period = (string)($object['period'] ?? '');

		if ($tijdvak === 'maand' && preg_match('/^(\d{4})-(\d{2})$/', $period, $match) === 1) {
			return (string)($object['deadline'] ?? '') === self::expectedDeadline((int)$match[1], (int)$match[2]);
		}

		if ($tijdvak === 'jaar' && preg_match('/^(\d{4})/', $period, $match) === 1) {
			return (string)($object['deadline'] ?? '') === self::expectedDeadline((int)$match[1], 12);
		}

		// Any other tijdvak/period shape has no derivable deadline to check.
		return true;
	}//end deadlineDerivationCorrect()

	/**
	 * The last calendar day of the month following {$year}-{$month}, formatted
	 * YYYY-MM-DD. No weekend/public-holiday adjustment is applied.
	 *
	 * @param int $year Period-end year.
	 * @param int $month Period-end month (1-12).
	 *
	 * @return string
	 */
	private static function expectedDeadline(int $year, int $month): string {
		$followingMonth = ($month + 1);
		$followingYear = $year;
		if ($followingMonth > 12) {
			$followingMonth = 1;
			$followingYear++;
		}

		$lastDay = (int)date('t', mktime(0, 0, 0, $followingMonth, 1, $followingYear));
		return sprintf('%04d-%02d-%02d', $followingYear, $followingMonth, $lastDay);
	}//end expectedDeadline()

	/**
	 * The tijdvak and tijdvakcode closures, wrapped as the engine registered
	 * them before tables(). NlWageTaxFilingTableParityTest compares the
	 * tables with them; the engine does not register them.
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 */
	public static function legacyChecks(): array {
		return [
			'LoonaangifteFiling' => [
				'nl-loonaangifte-tijdvak' => self::forLoonaangifte(self::filedElectronicallyForNlTijdvak(...)),
				'nl-loonaangifte-tijdvakcode' => self::forNlLoonaangifte(self::tijdvakcodeConsistent(...)),
			],
		];

	}//end legacyChecks()
}//end class
