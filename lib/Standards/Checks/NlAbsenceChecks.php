<?php

/**
 * NL Verzuim (Wet verbetering poortwachter) Check Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Executable checks for the Dutch sickness/re-integration rules of the labour
 * corpus (lib/Standards/rules/labour.json, framework nl-poortwachter /
 * bw7-10), mapped onto the SickLeaveCase object type (leave-verzuim-mvp):
 * each non-null WVP milestone Due date must equal firstSickDay plus its
 * rule-parameterised week offset, with no null Due allowed on an open case
 * (nl-wvp-milestone-derivation); an open case with a milestone overdue or
 * approaching and not yet Done is flagged (nl-wvp-milestone-overdue); and an
 * open case's loondoorbetalingPercentage must be at least 70
 * (nl-loondoorbetaling-minimum). All three predicates are single-object and
 * side-effect free; the seed SickLeaveCase objects live in
 * lib/Settings/register.d/hr-seed.json (ADR-001), not via SeedsObjects — the
 * seeds are deliberately chosen to exercise recovery, an overdue milestone,
 * and an approaching milestone.
 *
 * Deviation note (design.md / REQ-VWP-004 said "overdue mandatory / within-14-
 * days advisory"): RuleCatalogue's `severity` enum is `mandatory | conditional
 * | recommended` (rules/SCHEMA.md) — there is no `advisory` severity, and
 * RuleEngine::violationFor() always takes the Violation's severity from the
 * catalogue rule, not from the predicate call site, so a single rule id cannot
 * emit two different severities for the same object. This mirrors the exact
 * precedent already shipped for nl-loonaangifte-deadline-alert /
 * nl-upa-deadline-alert: "past OR within the alert window" is one boolean
 * condition producing one Violation at the rule's declared severity
 * (mandatory here). nl-wvp-milestone-overdue therefore reports a single
 * mandatory violation whenever ANY open milestone is overdue or within the
 * 14-day window and not Done — both the "overdue" and "approaching" cases in
 * the design's seed narrative surface via this one check.
 *
 * sick-pay-calc adds a fourth predicate, `nl-loondoorbetaling-floor`, keyed
 * under `Payslip` (not `SickLeaveCase`) — the below-floor invariant is a fact
 * about the generated Payslip's own recorded doorbetaald loon, not the case.
 * Vacuous on a normal payslip (null `sickLeaveCaseId`); on a sick-pay payslip
 * it independently recomputes the 70%/WML floor from the payslip's own
 * `sickPayReferenceWage`/`sickPayYearOne`/`sickPayMinimumWageFloor` fields and
 * the corpus rule's `parameters` (never a stored answer echoed back), so it
 * catches both an engine regression and a hand-edit that drops the paid
 * amount below the floor (design.md D5).
 *
 * Converted in part to the table-backed check form
 * (rules-onto-or-decision-tables, next conversion wave):
 * `nl-wvp-milestone-overdue`, `nl-loondoorbetaling-minimum` and
 * `nl-loondoorbetaling-floor` are declared as OpenRegister decision tables
 * via the ProvidesTables capability, the date and floor arithmetic staying
 * here as their derivations; their closures stay as legacyChecks(), the
 * oracle NlAbsenceTableParityTest compares with, never registered in the
 * engine. `nl-wvp-milestone-derivation` recomputes every due date from the
 * first sick day and compares, which is a formula, not a table, and stays a
 * closure.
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
 * @spec openspec/specs/verzuim-wvp/spec.md
 * @spec openspec/specs/sick-pay-calc/spec.md#REQ-SICK-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use DateTimeImmutable;
use OCA\Humaniq\Standards\RuleCatalogue;
use Override;

/**
 * Dutch sickness / Wet verbetering poortwachter executable checks.
 */
final class NlAbsenceChecks implements CheckProvider, ProvidesTables {

	use BuildsSatisfiedTables;

	/**
	 * Number of days before (and including) a milestone Due date that an
	 * undone milestone on an open case starts alerting
	 * (nl-wvp-milestone-overdue).
	 *
	 * @var int
	 */
	private const ALERT_WINDOW_DAYS = 14;

	/**
	 * The four WVP milestone Due/Done field pairs, in derivation order, each
	 * mapped to its `parameters.milestoneWeeks` key on the
	 * nl-wvp-milestone-derivation corpus rule.
	 *
	 * @var array<int, array{due: string, done: string, weeksKey: string}>
	 */
	private const MILESTONES = [
		['due' => 'probleemanalyseDue', 'done' => 'probleemanalyseDone', 'weeksKey' => 'probleemanalyse'],
		['due' => 'planVanAanpakDue', 'done' => 'planVanAanpakDone', 'weeksKey' => 'planVanAanpak'],
		['due' => 'uwv42WeekMeldingDue', 'done' => 'uwv42WeekMeldingDone', 'weeksKey' => 'uwv42WeekMelding'],
		['due' => 'eerstejaarsevaluatieDue', 'done' => 'eerstejaarsevaluatieDone', 'weeksKey' => 'eerstejaarsevaluatie'],
	];

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, callable>>
	 */
	#[Override]
	public static function checks(): array {
		return [
			'SickLeaveCase' => [
				// Regeling procesgang art. 2/4; ZW art. 38 — each Due equals
				// firstSickDay + its rule-parameterised week offset; no null Due
				// on an open case.
				'nl-wvp-milestone-derivation' => static fn (array $object): bool => self::derivationSatisfied($object),
			],
		];

	}//end checks()

	/**
	 * {@inheritDoc}
	 *
	 * `nl-wvp-milestone-overdue`: an open case with an undone milestone due
	 * within the alert window (or past it) fails. `nl-loondoorbetaling-minimum`:
	 * an open case without a recorded percentage, or below 70, fails.
	 * `nl-loondoorbetaling-floor`: a sick-pay payslip without numeric figures,
	 * or paying below the floor, fails; a payslip outside a sick case, or no
	 * floor parameters in the corpus, derives null.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	#[Override]
	public static function tables(): array {
		return [
			'SickLeaveCase' => self::sickLeaveCaseTables(),
			'Payslip' => self::payslipTables(),
		];
	}//end tables()

	/**
	 * The decision-table checks of the SickLeaveCase schema.
	 *
	 * @return array<string, array{derive: callable, table: array<string, mixed>}>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function sickLeaveCaseTables(): array {
		return [
			// Regeling procesgang art. 2/4; ZW art. 38.
			'nl-wvp-milestone-overdue' => [
				'derive' => static fn (array $object): array => ['open' => self::isOpen($object), 'alertingMilestones' => self::alertingMilestones($object)],
				'table' => self::satisfiedTable(
					[['name' => 'open', 'type' => 'boolean'], ['name' => 'alertingMilestones', 'type' => 'number']],
					[['id' => 'milestone-due-soon-or-overdue', 'inputEntries' => ['true', '> 0'], 'outputEntries' => [false]]]
				),
			],
			// BW art. 7:629 lid 1.
			'nl-loondoorbetaling-minimum' => [
				'derive' => static fn (array $object): array => [
					'open' => self::isOpen($object),
					'percentageRecorded' => in_array(($object['loondoorbetalingPercentage'] ?? null), [null, ''], true) === false,
					'percentage' => (float)($object['loondoorbetalingPercentage'] ?? 0),
				],
				'table' => self::satisfiedTable(
					[['name' => 'open', 'type' => 'boolean'], ['name' => 'percentageRecorded', 'type' => 'boolean'], ['name' => 'percentage', 'type' => 'number']],
					[
						['id' => 'percentage-missing', 'inputEntries' => ['true', 'false', '-'], 'outputEntries' => [false]],
						['id' => 'percentage-below-statutory', 'inputEntries' => ['true', 'true', '< 70'], 'outputEntries' => [false]],
					]
				),
			],
		];
	}//end sickLeaveCaseTables()

	/**
	 * The decision-table checks of the Payslip schema.
	 *
	 * @return array<string, array{derive: callable, table: array<string, mixed>}>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function payslipTables(): array {
		return [
			// BW art. 7:629 lid 1 jo. WML art. 12 (sick-pay-calc design.md D5).
			'nl-loondoorbetaling-floor' => [
				'derive' => static fn (array $object): ?array => (new SickPayFloor())->inputs($object, self::continuedWagePaymentFloorParameters()),
				'table' => self::satisfiedTable(
					[['name' => 'figuresRecorded', 'type' => 'boolean'], ['name' => 'shortfallCents', 'type' => 'number']],
					[
						['id' => 'sick-pay-figures-missing', 'inputEntries' => ['false', '-'], 'outputEntries' => [false]],
						['id' => 'sick-pay-below-floor', 'inputEntries' => ['true', '> 0'], 'outputEntries' => [false]],
					]
				),
			],
		];
	}//end payslipTables()

	/**
	 * Whether the sick case is still open (status `gemeld`, the default).
	 *
	 * @param array<string, mixed> $object The SickLeaveCase.
	 *
	 * @return bool
	 */
	private static function isOpen(array $object): bool {
		return (string)($object['status'] ?? 'gemeld') === 'gemeld';

	}//end isOpen()

	/**
	 * How many undone milestones with a readable due date fall within the
	 * alert window from today, or before it.
	 *
	 * @param array<string, mixed> $object The SickLeaveCase.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function alertingMilestones(array $object): int {
		$today = (new DateTimeImmutable('today'))->getTimestamp();
		$count = 0;
		foreach (self::MILESTONES as $milestone) {
			$due = strtotime((string)($object[$milestone['due']] ?? ''));
			if (trim((string)($object[$milestone['done']] ?? '')) === '' && $due !== false && (int)floor(($due - $today) / 86400) <= self::ALERT_WINDOW_DAYS) {
				$count++;
			}
		}

		return $count;

	}//end alertingMilestones()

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
	 * True when every non-null Due date equals firstSickDay plus its rule-
	 * parameterised week offset, and (on an open/gemeld case) no Due date is
	 * null. On a hersteld case, null Due dates are allowed (the clock never
	 * mattered). Passes vacuously when firstSickDay is unparseable or the
	 * corpus rule/parameters are missing (not decidable).
	 *
	 * @param array<string, mixed> $object The SickLeaveCase.
	 *
	 * @return bool
	 */
	private static function derivationSatisfied(array $object): bool {
		$clock = self::clockOf(object: $object);
		if ($clock === null) {
			return true;
		}

		foreach (self::MILESTONES as $milestone) {
			if (self::milestoneDerived(clock: $clock, milestone: $milestone) === false) {
				return false;
			}
		}

		return true;
	}//end derivationSatisfied()

	/**
	 * The case's clock, or null when the corpus weeks are missing or the first sick day is unparseable.
	 *
	 * @param array<string, mixed> $object The SickLeaveCase.
	 *
	 * @return SickCaseClock|null
	 */
	private static function clockOf(array $object): SickCaseClock|null {
		$milestoneWeeks = self::milestoneWeeks();
		if ($milestoneWeeks === null) {
			return null;
		}

		$firstSickDay = strtotime((string)($object['firstSickDay'] ?? ''));
		if ($firstSickDay === false) {
			return null;
		}

		$clock = new SickCaseClock();
		$clock->case = $object;
		$clock->firstSickDay = $firstSickDay;
		$clock->isOpen = (string)($object['status'] ?? 'gemeld') === 'gemeld';
		$clock->weeks = $milestoneWeeks;

		return $clock;
	}//end clockOf()

	/**
	 * Whether one milestone's Due date is derived correctly: equal to the first sick day plus its weeks, and present while the case is open.
	 *
	 * @param SickCaseClock $clock The case's clock.
	 * @param array{due: string, done: string, weeksKey: string} $milestone The milestone.
	 *
	 * @return bool
	 */
	private static function milestoneDerived(SickCaseClock $clock, array $milestone): bool {
		$weeks = ($clock->weeks[$milestone['weeksKey']] ?? null);
		if (is_numeric($weeks) === false) {
			return true;
		}

		$due = trim((string)($clock->case[$milestone['due']] ?? ''));
		if ($due === '') {
			return $clock->isOpen === false;
		}

		return $due === date('Y-m-d', strtotime('+' . ((int)$weeks * 7) . ' days', $clock->firstSickDay));
	}//end milestoneDerived()

	/**
	 * True on a hersteld (closed) case, or when every WVP milestone on an
	 * open case is either Done or more than 14 days from its Due date.
	 * Mirrors the nl-loonaangifte-deadline-alert / nl-upa-deadline-alert
	 * pattern: "past OR within the alert window" collapses to one boolean
	 * condition, evaluated against the audit run date.
	 *
	 * @param array<string, mixed> $object The SickLeaveCase.
	 *
	 * @return bool
	 */
	private static function overdueSatisfied(array $object): bool {
		if ((string)($object['status'] ?? 'gemeld') !== 'gemeld') {
			return true;
		}

		$today = (new DateTimeImmutable('today'))->getTimestamp();

		foreach (self::MILESTONES as $milestone) {
			if (self::milestoneAlerts(object: $object, milestone: $milestone, today: $today) === true) {
				return false;
			}
		}

		return true;
	}//end overdueSatisfied()

	/**
	 * Whether one WVP milestone is open with a readable Due date that is past
	 * or within the alert window.
	 *
	 * @param array<string, mixed>  $object         The SickLeaveCase.
	 * @param array<string, string> $milestone The milestone's done and due field names.
	 * @param int                   $today     Today, as a timestamp.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/verzuim-wvp/spec.md
	 */
	private static function milestoneAlerts(array $object, array $milestone, int $today): bool {
		if (trim((string)($object[$milestone['done']] ?? '')) !== '') {
			return false;
		}

		$due = strtotime((string)($object[$milestone['due']] ?? ''));

		return $due !== false && (int)floor(($due - $today) / 86400) <= self::ALERT_WINDOW_DAYS;
	}//end milestoneAlerts()

	/**
	 * True on a hersteld (closed) case, or when an open case's
	 * loondoorbetalingPercentage is present and at least 70.
	 *
	 * @param array<string, mixed> $object The SickLeaveCase.
	 *
	 * @return bool
	 */
	private static function continuedWagePaymentSatisfied(array $object): bool {
		if ((string)($object['status'] ?? 'gemeld') !== 'gemeld') {
			return true;
		}

		$percentage = ($object['loondoorbetalingPercentage'] ?? null);
		if ($percentage === null || $percentage === '') {
			return false;
		}

		return (float)$percentage >= 70.0;
	}//end continuedWagePaymentSatisfied()

	/**
	 * The `parameters.milestoneWeeks` map of the nl-wvp-milestone-derivation
	 * corpus rule, or null when the rule/parameters are missing from the
	 * catalogue.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RuleCatalogue::all() is the rule corpus, loaded once per process; every check provider reads its rule parameters from it statically.
	 */
	private static function milestoneWeeks(): array|null {
		foreach (RuleCatalogue::all() as $rule) {
			if ((string)($rule['id'] ?? '') !== 'nl-wvp-milestone-derivation') {
				continue;
			}

			$parameters = ($rule['parameters'] ?? null);
			if (is_array($parameters) === false) {
				return null;
			}

			$weeks = ($parameters['milestoneWeeks'] ?? null);
			return is_array($weeks) === true ? $weeks : null;
		}

		return null;
	}//end milestoneWeeks()

	/**
	 * True when a Payslip is out of scope (no `sickLeaveCaseId` — a normal
	 * payslip), or when its `doorbetaaldLoon` is at least the independently
	 * recomputed 70%/year-1-WML floor: `max(round(sickPayReferenceWage x
	 * statutoryPercentage/100), sickPayYearOne ? sickPayMinimumWageFloor : 0)`
	 * — read from the payslip's own recorded fields and the
	 * nl-loondoorbetaling-floor corpus rule's `parameters` (never a stored
	 * answer echoed back). Passes vacuously when the corpus rule/parameters
	 * are missing (not decidable).
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/sick-pay-calc/spec.md#REQ-SICK-006
	 */
	private static function continuedWagePaymentFloorSatisfied(array $object): bool {
		$sickLeaveCaseId = trim((string)($object['sickLeaveCaseId'] ?? ''));
		if ($sickLeaveCaseId === '') {
			return true;
		}

		$parameters = self::continuedWagePaymentFloorParameters();
		if ($parameters === null) {
			return true;
		}

		$referenceWage = ($object['sickPayReferenceWage'] ?? null);
		$doorbetaald = ($object['doorbetaaldLoon'] ?? null);
		if (is_numeric($referenceWage) === false || is_numeric($doorbetaald) === false) {
			return false;
		}

		$floorCents = (new SickPayFloor())->cents($object, $parameters);

		return self::euroToCents((float)$doorbetaald) >= $floorCents;
	}//end continuedWagePaymentFloorSatisfied()

	/**
	 * The `parameters` of the nl-loondoorbetaling-floor corpus rule, or null
	 * when the rule/parameters are missing from the catalogue.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RuleCatalogue::all() is the rule corpus, loaded once per process; every check provider reads its rule parameters from it statically.
	 */
	private static function continuedWagePaymentFloorParameters(): ?array {
		foreach (RuleCatalogue::all() as $rule) {
			if ((string)($rule['id'] ?? '') !== 'nl-loondoorbetaling-floor') {
				continue;
			}

			$parameters = ($rule['parameters'] ?? null);
			return is_array($parameters) === true ? $parameters : null;
		}

		return null;
	}//end continuedWagePaymentFloorParameters()

	/**
	 * Convert a euro amount to integer cents (round-half-away-from-zero) —
	 * the payslip's number fields are euro-denominated.
	 *
	 * @param float $euro The euro amount.
	 *
	 * @return int
	 */
	private static function euroToCents(float $euro): int {
		return (int)round($euro * 100);
	}//end euroToCents()

	/**
	 * The overdue, percentage and floor closures that tables() replaced; the
	 * parity oracle NlAbsenceTableParityTest runs against, never registered.
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 */
	public static function legacyChecks(): array {
		return [
			'SickLeaveCase' => [
				'nl-wvp-milestone-overdue' => static fn (array $object): bool => self::overdueSatisfied($object),
				'nl-loondoorbetaling-minimum' => static fn (array $object): bool => self::continuedWagePaymentSatisfied($object),
			],
			'Payslip' => [
				'nl-loondoorbetaling-floor' => static fn (array $object): bool => self::continuedWagePaymentFloorSatisfied($object),
			],
		];

	}//end legacyChecks()

}//end class
