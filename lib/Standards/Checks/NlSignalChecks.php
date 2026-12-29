<?php

/**
 * NL HR-Signals Check Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Executable checks for the three hr-signals corpus rules
 * (lib/Standards/rules/labour.json, framework `hr-signals` /`bw7-10`): two
 * keyed on `EmploymentContract` -- a temporary contract nearing its `endDate`
 * with no successor is signalled for HR follow-up
 * (nl-signaal-contract-verloopt, advisory), and a fixed-term contract of six
 * months or longer whose written aanzegging deadline has passed without a
 * recorded `aanzegdOn` violates the statutory aanzegplicht
 * (nl-aanzegtermijn-bewaking, BW 7:668 lid 1, mandatory) -- and a third keyed
 * on `BhvCertificering` (bhv-organisatie): a certification nearing its
 * `certificaatGeldigTot` is signalled for HR follow-up
 * (nl-bhv-certificaat-verloopt, advisory). All three are literal siblings in
 * the same `hr-signals` framework/provider -- no second alerting mechanism
 * (bhv-organisatie design.md D1).
 *
 * The successor predicate is cross-object: it reads
 * `context['signals']['contractsByEmployeeId']`, a FULL-LIST index
 * `RuleAuditService::buildSignalsContext()` populates in its pre-pass
 * (design.md D4) -- unlike the existing
 * `context['related']['EmploymentContract']['byEmployeeId']` index (last-wins,
 * consumed by NlOnboardingChecks), which cannot see sibling contracts. The
 * aanzegtermijn and BHV-certificate predicates are both object-local -- no
 * context needed.
 *
 * This provider does NOT implement SeedsObjects: the seeded
 * `contract-devries-tijdelijk` (deliberately violating both EmploymentContract
 * rules at the seed anchor) and the seeded BHV-certificate violation
 * (bhv-organisatie) live declaratively in lib/Settings/register.d/hr-seed.json
 * (ADR-001), the same pattern NlOnboardingChecks/NlDocumentChecks document for
 * predicates whose sample needs a resolvable cross-reference or an
 * intentional-violation demonstration rather than a compliant sample.
 *
 * Converted to the table-backed check form (rules-onto-or-decision-tables,
 * next conversion wave): the four signals are declared as OpenRegister
 * decision tables via the ProvidesTables capability. The date windows and
 * the successor lookup stay here as derivations (null where a date does not
 * read); the shared Dmn\DecisionTableEvaluator decides. The pre-table
 * closures stay as legacyChecks(), the oracle NlSignalTableParityTest
 * compares with, never registered in the engine, until staged retirement
 * (REQ-RULE-009).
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
 * @spec openspec/specs/hr-signals/spec.md
 * @spec openspec/specs/bhv-organisatie/spec.md#REQ-BHV-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use DateTimeImmutable;
use Override;

/**
 * Contract-expiry signal + statutory aanzegtermijn executable checks.
 */
final class NlSignalChecks implements CheckProvider, ProvidesTables {

	use BuildsSatisfiedTables;

	/**
	 * `nl-signaal-contract-verloopt` window, days (parameters.windowDays in
	 * labour.json -- kept in sync here since the predicate is code, not data).
	 *
	 * @var int
	 */
	private const WINDOW_DAYS = 60;

	/**
	 * `nl-aanzegtermijn-bewaking` minimum fixed-term duration, months
	 * (parameters.minContractMonths in labour.json).
	 *
	 * @var int
	 */
	private const MIN_CONTRACT_MONTHS = 6;

	/**
	 * `nl-aanzegtermijn-bewaking` required notice period, months
	 * (parameters.noticeMonths in labour.json).
	 *
	 * @var int
	 */
	private const NOTICE_MONTHS = 1;

	/**
	 * `nl-bhv-certificaat-verloopt` window, days (parameters.windowDays in
	 * labour.json -- kept in sync here since the predicate is code, not
	 * data; also the window the "Aflopende BHV-certificaten" dashboard
	 * widget filter must stay in sync with, src/manifest.json).
	 *
	 * @var int
	 */
	private const BHV_WINDOW_DAYS = 90;

	/**
	 * Days before a probation period ends that the probation-end signal
	 * starts; mirrors `nl-signaal-proeftijd-eindigt` `parameters.windowDays`.
	 */
	private const PROBATION_WINDOW_DAYS = 14;

	/**
	 * {@inheritDoc}
	 *
	 * Empty: the four signals this provider owns are table-declared (see tables()).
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
	 * `nl-signaal-contract-verloopt`: a temporary contract ending inside the
	 * window without a successor fails. `nl-aanzegtermijn-bewaking`: a running
	 * monitored temporary contract past its notice deadline without a timely
	 * aanzegging fails. `nl-signaal-proeftijd-eindigt` and
	 * `nl-bhv-certificaat-verloopt`: a date inside its window fails. A date
	 * that does not read, or a term too short to monitor, derives null.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	#[Override]
	public static function tables(): array {
		$windowTable = self::windowTable();

		return [
			'EmploymentContract' => self::contractTables(),
			'BhvCertificering' => [
				'nl-bhv-certificaat-verloopt' => [
					'derive' => static fn (array $object): ?array => self::windowInputs((string)($object['certificaatGeldigTot'] ?? ''), self::BHV_WINDOW_DAYS),
					'table' => $windowTable,
				],
			],
		];

	}//end tables()

	/**
	 * A table that flags a date inside the signal window.
	 *
	 * @return array<string, mixed>
	 */
	private static function windowTable(): array {
		return self::satisfiedTable(
			[['name' => 'withinWindow', 'type' => 'boolean']],
			[['id' => 'date-inside-window', 'inputEntries' => ['true'], 'outputEntries' => [false]]]
		);
	}//end windowTable()

	/**
	 * Signal tables of the EmploymentContract schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function contractTables(): array {
		$windowTable = self::windowTable();

		return [
			'nl-signaal-contract-verloopt' => [
				'derive' => static fn (array $object, array $context): ?array => self::expiryInputs($object, $context),
				'table' => self::satisfiedTable(
					[['name' => 'temporary', 'type' => 'boolean'], ['name' => 'withinWindow', 'type' => 'boolean'], ['name' => 'hasSuccessor', 'type' => 'boolean']],
					[['id' => 'ends-soon-without-successor', 'inputEntries' => ['true', 'true', 'false'], 'outputEntries' => [false]]]
				),
			],
			'nl-aanzegtermijn-bewaking' => [
				'derive' => static fn (array $object): ?array => self::noticeInputs($object),
				'table' => self::satisfiedTable(
					[['name' => 'temporary', 'type' => 'boolean'], ['name' => 'ended', 'type' => 'boolean'], ['name' => 'pastDeadline', 'type' => 'boolean'], ['name' => 'notifiedInTime', 'type' => 'boolean']],
					[['id' => 'notice-deadline-missed', 'inputEntries' => ['true', 'false', 'true', 'false'], 'outputEntries' => [false]]]
				),
			],
			'nl-signaal-proeftijd-eindigt' => [
				'derive' => static fn (array $object): ?array => self::windowInputs((string)($object['proeftijdEndDate'] ?? ''), self::PROBATION_WINDOW_DAYS),
				'table' => $windowTable,
			],
		];
	}//end contractTables()

	/**
	 * A window table's input: whether the date falls between today and the
	 * given number of days ahead. Null when the date does not read.
	 *
	 * @param string $date The date.
	 * @param int    $days The window, in days.
	 *
	 * @return array{withinWindow: bool}|null
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function windowInputs(string $date, int $days): ?array {
		$within = (new DateWindow())->contains($date, $days);

		return $within === null ? null : ['withinWindow' => $within];

	}//end windowInputs()

	/**
	 * The expiry table's inputs: whether the contract is temporary, whether it
	 * ends inside the window, and whether a successor is on file. Null when
	 * the end date does not read.
	 *
	 * @param array<string, mixed> $object       The EmploymentContract.
	 * @param array<string, mixed> $context Evaluation context; reads `signals.contractsByEmployeeId`.
	 *
	 * @return array{temporary: bool, withinWindow: bool, hasSuccessor: bool}|null
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function expiryInputs(array $object, array $context): ?array {
		$window = self::windowInputs((string)($object['endDate'] ?? ''), self::WINDOW_DAYS);
		if ($window === null) {
			return null;
		}

		return ['temporary' => ((string)($object['type'] ?? '') === 'temporary'), 'withinWindow' => $window['withinWindow'], 'hasSuccessor' => self::hasSuccessor($object, $context)];

	}//end expiryInputs()

	/**
	 * The notice table's inputs: whether the contract is temporary, whether
	 * its monitored term has ended, whether today is past the notice deadline,
	 * and whether the aanzegging was given by that deadline. Null when the
	 * term is unreadable or too short to monitor.
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return array{temporary: bool, ended: bool, pastDeadline: bool, notifiedInTime: bool}|null
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function noticeInputs(array $object): ?array {
		$endDate = self::monitoredTermEnd($object);
		if ($endDate === null) {
			return null;
		}

		$today = (new DateTimeImmutable('today'))->getTimestamp();
		$deadline = strtotime('-' . self::NOTICE_MONTHS . ' months', $endDate);

		return ['temporary' => ((string)($object['type'] ?? '') === 'temporary'), 'ended' => ($endDate < $today), 'pastDeadline' => ($today > $deadline), 'notifiedInTime' => self::aanzegdBy($object, $deadline)];

	}//end noticeInputs()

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
	 * `nl-signaal-proeftijd-eindigt`: true unless the contract's
	 * `proeftijdEndDate` is a parseable date within `[today, today +
	 * PROBATION_WINDOW_DAYS]`. A contract without a probation period, one
	 * further out than the window, and one whose probation already ended all
	 * pass.
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/hr-signals/spec.md#REQ-SIG-007
	 */
	private static function proeftijdEindigtSatisfied(array $object): bool {
		return (new DateWindow())->contains((string)($object['proeftijdEndDate'] ?? ''), self::PROBATION_WINDOW_DAYS) !== true;
	}//end proeftijdEindigtSatisfied()

	/**
	 * `nl-signaal-contract-verloopt`: true unless the contract is temporary,
	 * its `endDate` is a parseable date, and today is within
	 * `[today, today + WINDOW_DAYS]` of it AND no successor contract resolves
	 * for the same employee. Permanent/agency/minijob contracts, open-ended
	 * contracts, contracts further out than the window, and already-expired
	 * contracts all pass vacuously (design.md D2).
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 * @param array<string, mixed> $context Evaluation context; reads `signals.contractsByEmployeeId`.
	 *
	 * @return bool
	 */
	private static function contractVerloeptSatisfied(array $object, array $context): bool {
		if ((string)($object['type'] ?? '') !== 'temporary') {
			return true;
		}

		$endDate = strtotime((string)($object['endDate'] ?? ''));
		if ($endDate === false) {
			return true;
		}

		$today = (new DateTimeImmutable('today'))->getTimestamp();
		$windowEnd = strtotime('+' . self::WINDOW_DAYS . ' days', $today);
		$withinWindow = $endDate >= $today && $endDate <= $windowEnd;
		if ($withinWindow === false) {
			return true;
		}

		return self::hasSuccessor($object, $context);
	}//end contractVerloeptSatisfied()

	/**
	 * True when another contract for the same employeeId (a different object
	 * id) starts after this one AND either has no endDate or an endDate after
	 * this one's -- the shape-based successor heuristic (design.md D2/Risks).
	 *
	 * @param array<string, mixed> $object The EmploymentContract being evaluated.
	 * @param array<string, mixed> $context Evaluation context; reads `signals.contractsByEmployeeId`.
	 *
	 * @return bool
	 */
	private static function hasSuccessor(array $object, array $context): bool {
		$ownStart = strtotime((string)($object['startDate'] ?? ''));
		if ($ownStart === false) {
			return false;
		}

		$own = ['id' => (string)($object['id'] ?? $object['@self']['id'] ?? ''), 'start' => $ownStart, 'end' => strtotime((string)($object['endDate'] ?? ''))];
		foreach ((self::contractsByEmployeeId($context)[(string)($object['employeeId'] ?? '')] ?? []) as $sibling) {
			if (self::succeeds(sibling: $sibling, own: $own) === true) {
				return true;
			}
		}

		return false;
	}//end hasSuccessor()

	/**
	 * Whether one sibling contract succeeds the contract: another contract
	 * (never itself) that starts later and is open-ended or ends later.
	 *
	 * @param array<string, mixed> $sibling The sibling contract.
	 * @param array{id: string, start: int, end: int|false} $own The contract's id, start and parsed end (false when unparseable).
	 *
	 * @return bool
	 */
	private static function succeeds(array $sibling, array $own): bool {
		$siblingId = (string)($sibling['id'] ?? '');
		if ($own['id'] !== '' && $siblingId === $own['id']) {
			// Never count itself as its own successor.
			return false;
		}

		$siblingStart = strtotime((string)($sibling['startDate'] ?? ''));
		if ($siblingStart === false || $siblingStart <= $own['start']) {
			return false;
		}

		return self::endsAfter(sibling: $sibling, own: $own);
	}//end succeeds()

	/**
	 * Whether the sibling is open-ended or ends after the own contract.
	 *
	 * @param array<string, mixed> $sibling The sibling contract.
	 * @param array<string, mixed> $own     The own contract: id, start and end timestamps.
	 *
	 * @return bool
	 */
	private static function endsAfter(array $sibling, array $own): bool {
		$siblingEndRaw = trim((string)($sibling['endDate'] ?? ''));
		if ($siblingEndRaw === '') {
			// Open-ended successor.
			return true;
		}

		$siblingEnd = strtotime($siblingEndRaw);
		return ($siblingEnd !== false && $own['end'] !== false && $siblingEnd > $own['end']);
	}//end endsAfter()

	/**
	 * The `signals.contractsByEmployeeId` index from the context, or an empty
	 * array when the pre-pass has not populated it.
	 *
	 * @param array<string, mixed> $context Evaluation context.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private static function contractsByEmployeeId(array $context): array {
		$byEmployeeId = ($context['signals']['contractsByEmployeeId'] ?? []);
		return is_array($byEmployeeId) === true ? $byEmployeeId : [];
	}//end contractsByEmployeeId()

	/**
	 * `nl-aanzegtermijn-bewaking`: true unless the contract is temporary, its
	 * `startDate`/`endDate` are parseable dates, the fixed term runs at least
	 * `MIN_CONTRACT_MONTHS`, the contract is still live (`endDate >= today`),
	 * the aanzeg deadline (`endDate` minus `NOTICE_MONTHS`) has passed, AND
	 * `aanzegdOn` is empty or later than that deadline. Short fixed terms,
	 * non-temporary contracts, contracts whose deadline has not yet passed,
	 * and already-expired contracts all pass vacuously (design.md D2).
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return bool
	 */
	private static function aanzegtermijnSatisfied(array $object): bool {
		if ((string)($object['type'] ?? '') !== 'temporary') {
			return true;
		}

		$endDate = self::monitoredTermEnd($object);
		if ($endDate === null) {
			return true;
		}

		$today = (new DateTimeImmutable('today'))->getTimestamp();
		if ($endDate < $today) {
			// Already expired -- historical breaches are not re-flagged
			// (monitoring-window scope, design.md D2).
			return true;
		}

		$deadline = strtotime('-' . self::NOTICE_MONTHS . ' months', $endDate);
		if ($today <= $deadline) {
			// Deadline has not passed yet.
			return true;
		}

		return self::aanzegdBy($object, $deadline);
	}//end aanzegtermijnSatisfied()

	/**
	 * The end of a fixed term the check monitors, or null when its dates are
	 * unreadable or the term is shorter than the statutory threshold.
	 *
	 * @param array<string, mixed> $object The EmploymentContract object.
	 *
	 * @return int|null The end date as a timestamp.
	 */
	private static function monitoredTermEnd(array $object): ?int {
		$startDate = strtotime((string)($object['startDate'] ?? ''));
		$endDate = strtotime((string)($object['endDate'] ?? ''));
		if ($startDate === false || $endDate === false) {
			return null;
		}

		$minTermEnd = strtotime('+' . self::MIN_CONTRACT_MONTHS . ' months', $startDate);
		if ($endDate < $minTermEnd) {
			// Fixed term shorter than the statutory threshold -- out of scope.
			return null;
		}

		return $endDate;

	}//end monitoredTermEnd()

	/**
	 * Whether a readable aanzegdOn date lies on or before the deadline.
	 *
	 * @param array<string, mixed> $object        The EmploymentContract object.
	 * @param int                  $deadline The aanzeg deadline, as a timestamp.
	 *
	 * @return bool
	 */
	private static function aanzegdBy(array $object, int $deadline): bool {
		$aanzegdOn = trim((string)($object['aanzegdOn'] ?? ''));
		if ($aanzegdOn === '') {
			return false;
		}

		$aanzegdOnDate = strtotime($aanzegdOn);
		if ($aanzegdOnDate === false) {
			return false;
		}

		return $aanzegdOnDate <= $deadline;

	}//end aanzegdBy()

	/**
	 * `nl-bhv-certificaat-verloopt`: true unless `certificaatGeldigTot` is a
	 * parseable date AND today is within `[today, today + BHV_WINDOW_DAYS]`
	 * of it. A certificate further out, or already expired, passes vacuously
	 * -- the same "expiring date, no successor-equivalent needed" shape as
	 * `nl-signaal-contract-verloopt`, minus the successor lookup (a BHV
	 * certificate has no "successor contract" concept; a renewal is simply a
	 * new record, bhv-organisatie design.md D4). Object-local: no context
	 * needed.
	 *
	 * @param array<string, mixed> $object The BhvCertificering.
	 *
	 * @return bool
	 */
	private static function bhvCertificaatVerloeptSatisfied(array $object): bool {
		return (new DateWindow())->contains((string)($object['certificaatGeldigTot'] ?? ''), self::BHV_WINDOW_DAYS) !== true;
	}//end bhvCertificaatVerloeptSatisfied()

	/**
	 * The four signal closures as the engine registered them until tables()
	 * took over. NlSignalTableParityTest replays its matrix through both;
	 * this list is never handed to the engine.
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 */
	public static function legacyChecks(): array {
		return [
			'EmploymentContract' => [
				'nl-signaal-contract-verloopt' => static fn (array $object, array $context): bool => self::contractVerloeptSatisfied($object, $context),
				'nl-aanzegtermijn-bewaking' => static fn (array $object): bool => self::aanzegtermijnSatisfied($object),
				'nl-signaal-proeftijd-eindigt' => static fn (array $object): bool => self::proeftijdEindigtSatisfied($object),
			],
			'BhvCertificering' => [
				'nl-bhv-certificaat-verloopt' => static fn (array $object): bool => self::bhvCertificaatVerloeptSatisfied($object),
			],
		];

	}//end legacyChecks()

}//end class
