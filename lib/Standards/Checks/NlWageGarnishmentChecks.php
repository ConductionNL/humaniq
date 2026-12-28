<?php

/**
 * NL Loonbeslag (Wage Garnishment) Check Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The two loonbeslag executable checks (design.md D6), auto-discovered by
 * `RuleEngine::providers()` with zero manual registration:
 *
 * - `nl-loonbeslag-beslagvrije-voet-floor` (Payslip): vacuous when
 *   `loonbeslagId` is null (no garnishment on this payslip). Else resolves
 *   the referenced Loonbeslag via `$context['payroll']['loonbeslagenById']`
 *   (`RuleAuditService::buildPayrollContext()`'s `runsById` precedent) and
 *   asserts cents-exact `nettoPay >= Loonbeslag.beslagvrijeVoet` -- `>=` not
 *   `=`, since the employee may legitimately keep more than the floor when
 *   the order's `orderedAmount` was smaller than the available headroom.
 *   Vacuous also when the reference is dangling (a different, pre-existing
 *   class of data-integrity problem, not this rule's job).
 * - `nl-loonbeslag-single-active` (Loonbeslag): vacuous when the record
 *   itself is not `actief`, or the employee has zero or one `actief`
 *   Loonbeslag. Else flags every Loonbeslag in an overlapping-effective-range
 *   group of two or more `actief` records for the same `employeeId` -- the
 *   MVP's single-active-beslag assumption (design.md D4), made
 *   machine-checkable rather than a silent doc note.
 *
 * Converted to the table-backed check form (rules-onto-or-decision-tables,
 * next conversion wave): each of the two loonbeslag rules is declared as an OpenRegister decision table via
 * the ProvidesTables capability. The derivations stay here; the shared
 * Dmn\DecisionTableEvaluator decides. The closure predicate remains
 * available as legacyChecks() -- the parity oracle, NOT registered in the
 * engine -- until staged retirement (REQ-RULE-009).
 *
 * @category Standards
 * @package  OCA\Humaniq\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-002
 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-005
 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use OCA\Humaniq\Support\RoundsToCents;
use Override;

/**
 * Loonbeslag floor-enforcement + single-active-beslag executable checks.
 *
 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-005
 */
final class NlWageGarnishmentChecks implements CheckProvider, SeedsObjects, ProvidesTables {

	use BuildsSatisfiedTables;
	use RoundsToCents;

	/**
	 * {@inheritDoc}
	 *
	 * Empty: the check this provider owns is table-declared (see tables()).
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	#[Override]
	public static function checks(): array {
		return [];

	}//end checks()

	/**
	 * {@inheritDoc}
	 *
	 * Both loonbeslag rules as derivation + FIRST-hit decision tables: net pay
	 * below the beslagvrije voet fails, and an active beslag overlapping
	 * another active beslag of the same employee fails. A payslip without a
	 * (resolvable) beslag derives null and passes, as before.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-005
	 */
	#[Override]
	public static function tables(): array {
		return [
			'Payslip' => [
				'nl-loonbeslag-beslagvrije-voet-floor' => self::nlLoonbeslagBeslagvrijeVoetFloorRule(),
			],
			'Loonbeslag' => [
				'nl-loonbeslag-single-active' => self::nlLoonbeslagSingleActiveRule(),
			],
		];

	}//end tables()

	/**
	 * The nl-loonbeslag-beslagvrije-voet-floor rule: its input derivation and decision table.
	 *
	 * @return array<string, mixed>
	 */
	private static function nlLoonbeslagBeslagvrijeVoetFloorRule(): array {
		return [
			'derive' => static fn (array $object, array $context): ?array => self::floorInputs($object, $context),
			'table' => self::satisfiedTable(
				[['name' => 'marginCents', 'type' => 'number']],
				[['id' => 'net-pay-below-voet', 'inputEntries' => ['< 0'], 'outputEntries' => [false]]]
			),
		];

	}//end nlLoonbeslagBeslagvrijeVoetFloorRule()

	/**
	 * The nl-loonbeslag-single-active rule: its input derivation and decision table.
	 *
	 * @return array<string, mixed>
	 */
	private static function nlLoonbeslagSingleActiveRule(): array {
		return [
			'derive' => static fn (array $object, array $context): array => [
				'canConflict' => self::canConflict(object: $object),
				'overlappingActive' => self::overlappingActiveCount($object, $context),
			],
			'table' => self::satisfiedTable(
				[['name' => 'canConflict', 'type' => 'boolean'], ['name' => 'overlappingActive', 'type' => 'number']],
				[['id' => 'second-active-beslag', 'inputEntries' => ['true', '> 0'], 'outputEntries' => [false]]]
			),
		];

	}//end nlLoonbeslagSingleActiveRule()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-005
	 */
	#[Override]
	public static function seedSpec(): array {
		return [];
	}//end seedSpec()

	/**
	 * {@inheritDoc}
	 *
	 * One seeded `actief` Loonbeslag for the existing seeded anchor employee
	 * (`EMP-NL-0001`, 3.800/wit/permanent -- the `NlPayrollChecks::seedObjects()`
	 * anchor whose engine-computed nettoPay is €3.081,17, design.md Seed
	 * Data): `orderedAmount` €800,00 exceeds the headroom above
	 * `beslagvrijeVoet` €2.950,00, exercising the CLAMPED branch of the floor
	 * formula rather than the trivial unclamped case.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-001
	 */
	#[Override]
	public static function seedObjects(): array {
		return [
			'Loonbeslag' => [
				[
					'employeeId' => 'EMP-NL-0001',
					'creditor' => 'Gerechtsdeurwaarderskantoor Van Dijk',
					'dossierRef' => 'GDW-2026-00123',
					'totalClaim' => 4200.00,
					'orderedAmount' => 800.00,
					'beslagvrijeVoet' => 2950.00,
					'status' => 'actief',
					'effectiveFrom' => '2026-01-01',
					'effectiveTo' => null,
					'activatedBy' => 'admin',
					'activatedAt' => '2026-01-02T09:00:00Z',
				],
			],
		];

	}//end seedObjects()

	/**
	 * The `nl-loonbeslag-beslagvrije-voet-floor` predicate (spec.md
	 * REQ-BESLAG-002/-007, design.md D6): vacuous when `loonbeslagId` is null
	 * or the reference is dangling; else asserts cents-exact `nettoPay >=
	 * beslagvrijeVoet`.
	 *
	 * @param array<string, mixed> $object The Payslip object.
	 * @param array<string, mixed> $context Evaluation context; reads `payroll.loonbeslagenById`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-002
	 */
	private static function isFloorRespected(array $object, array $context): bool {
		$loonbeslagId = trim((string)($object['loonbeslagId'] ?? ''));
		if ($loonbeslagId === '') {
			// No garnishment on this payslip -- out of scope (vacuous pass).
			return true;
		}

		$loonbeslag = ($context['payroll']['loonbeslagenById'][$loonbeslagId] ?? null);
		if (is_array($loonbeslag) === false) {
			// Dangling reference -- a different, pre-existing class of
			// data-integrity problem, not this rule's job.
			return true;
		}

		$nettoPayCents = self::cents($object['nettoPay'] ?? null);
		$voetCents = self::cents($loonbeslag['beslagvrijeVoet'] ?? null);

		return $nettoPayCents >= $voetCents;
	}//end isFloorRespected()

	/**
	 * The `nl-loonbeslag-single-active` predicate (spec.md REQ-BESLAG-005/
	 * -007, design.md D4): vacuous when the record itself is not `actief`, or
	 * no OTHER `actief` Loonbeslag for the same employee overlaps its
	 * effective range; else a violation for every record in the overlapping
	 * group.
	 *
	 * @param array<string, mixed> $object The Loonbeslag object.
	 * @param array<string, mixed> $context Evaluation context; reads `payroll.loonbeslagenById`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-005
	 */
	private static function isSingleActive(array $object, array $context): bool {
		if (self::canConflict(object: $object) === false) {
			// Only actief records of a named employee can conflict for the
			// single-active-beslag MVP assumption.
			return true;
		}

		$selfId = trim((string)($object['id'] ?? $object['@self']['id'] ?? ''));

		foreach ((array)($context['payroll']['loonbeslagenById'] ?? []) as $id => $other) {
			if ((string)$id !== $selfId && self::conflictsWith(object: $object, other: $other) === true) {
				return false;
			}
		}

		return true;
	}//end isSingleActive()

	/**
	 * Whether a garnishment is actief and names its employee.
	 *
	 * @param array<string, mixed> $object The Loonbeslag.
	 *
	 * @return bool
	 */
	private static function canConflict(array $object): bool {
		return (string)($object['status'] ?? '') === 'actief' && trim((string)($object['employeeId'] ?? '')) !== '';
	}//end canConflict()

	/**
	 * Whether another record is an actief garnishment of the same employee over an overlapping range.
	 *
	 * @param array<string, mixed> $object The Loonbeslag.
	 * @param mixed $other Another stored record.
	 *
	 * @return bool
	 */
	private static function conflictsWith(array $object, mixed $other): bool {
		return is_array($other) === true
			&& (string)($other['status'] ?? '') === 'actief'
			&& trim((string)($other['employeeId'] ?? '')) === trim((string)($object['employeeId'] ?? ''))
			&& self::rangesOverlap($object, $other) === true;
	}//end conflictsWith()

	/**
	 * Whether two Loonbeslag records' effective ranges overlap: a null
	 * `effectiveTo` is treated as open-ended (never before any other range's
	 * start).
	 *
	 * @param array<string, mixed> $a One Loonbeslag.
	 * @param array<string, mixed> $b The other Loonbeslag.
	 *
	 * @return bool
	 */
	private static function rangesOverlap(array $a, array $b): bool {
		[$aStart, $aEnd] = self::rangeBounds($a);
		[$bStart, $bEnd] = self::rangeBounds($b);

		return $aStart <= $bEnd && $bStart <= $aEnd;
	}//end rangesOverlap()

	/**
	 * A Loonbeslag's [effectiveFrom, effectiveTo] range as unix timestamps,
	 * an open/unparseable `effectiveTo` mapped to `PHP_INT_MAX` and an
	 * unparseable `effectiveFrom` mapped to `0` (defensively wide, never
	 * narrow -- an unparseable date must never hide a real overlap).
	 *
	 * @param array<string, mixed> $range The Loonbeslag.
	 *
	 * @return array{0: int, 1: int}
	 */
	private static function rangeBounds(array $range): array {
		$from = strtotime((string)($range['effectiveFrom'] ?? ''));

		$toRaw = trim((string)($range['effectiveTo'] ?? ''));
		$to = $toRaw === '' ? PHP_INT_MAX : strtotime($toRaw);

		return [
			($from === false ? 0 : $from),
			($to === false ? PHP_INT_MAX : $to),
		];

	}//end rangeBounds()

	/**
	 * The floor table's input: net pay minus the beslagvrije voet, in cents.
	 * Null when the payslip carries no beslag or it does not resolve.
	 *
	 * @param array<string, mixed> $object       The Payslip.
	 * @param array<string, mixed> $context Evaluation context; reads `payroll.loonbeslagenById`.
	 *
	 * @return array{marginCents: int}|null
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function floorInputs(array $object, array $context): ?array {
		$loonbeslagId = trim((string)($object['loonbeslagId'] ?? ''));
		$loonbeslag = ($loonbeslagId === '') ? null : ($context['payroll']['loonbeslagenById'][$loonbeslagId] ?? null);
		if (is_array($loonbeslag) === false) {
			return null;
		}

		return ['marginCents' => (self::cents($object['nettoPay'] ?? null) - self::cents($loonbeslag['beslagvrijeVoet'] ?? null))];

	}//end floorInputs()

	/**
	 * How many other active beslagen of the same employee overlap this one.
	 *
	 * @param array<string, mixed> $object       The Loonbeslag.
	 * @param array<string, mixed> $context Evaluation context; reads `payroll.loonbeslagenById`.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function overlappingActiveCount(array $object, array $context): int {
		$selfId = trim((string)($object['id'] ?? $object['@self']['id'] ?? ''));
		$count = 0;
		foreach ((array)($context['payroll']['loonbeslagenById'] ?? []) as $id => $other) {
			if ((string)$id !== $selfId && self::conflictsWith(object: $object, other: $other) === true) {
				$count++;
			}
		}

		return $count;

	}//end overlappingActiveCount()

	/**
	 * The loonbeslag closures as they ran before the tables, the reference
	 * NlWageGarnishmentTableParityTest compares them with. Not registered;
	 * retired after the OpenRegister audit run confirms the tables.
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-005
	 */
	public static function legacyChecks(): array {
		return [
			'Payslip' => [
				'nl-loonbeslag-beslagvrije-voet-floor' => static fn (array $object, array $context): bool => self::isFloorRespected($object, $context),
			],
			'Loonbeslag' => [
				'nl-loonbeslag-single-active' => static fn (array $object, array $context): bool => self::isSingleActive($object, $context),
			],
		];

	}//end legacyChecks()

}//end class
