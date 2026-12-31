<?php

/**
 * NL Arbeidstijdenwet Roster Check Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Executable checks for the SAME three Dutch working-time-law rules
 * `NlAttendanceChecks` already enforces over `AttendanceRecord`
 * (framework `nl-arbeidstijdenwet`, lib/Standards/rules/labour.json):
 * `nl-atw-dagelijkse-rust` (ATW art. 5:3 lid 2 — at least 11 hours unbroken
 * rest between consecutive working days), `nl-atw-max-werkdag` (ATW art. 5:7
 * lid 1 — at most 12 hours per dienst), and `nl-atw-pauze` (ATW art. 5:4
 * lid 1 — statutory break tiers), mapped this time onto the `RosterAssignment`
 * object type (rostering MVP).
 *
 * No new rule is added to the corpus and no threshold is re-declared: every
 * predicate here projects `plannedStart`/`plannedEnd`/`plannedBreakMinutes`
 * into the same clock shape `NlAttendanceChecks` reads from
 * `clockIn`/`clockOut`/`breakMinutes`, and reuses
 * `NlAttendanceChecks::MIN_REST_HOURS`/`::MAX_SHIFT_HOURS` plus the corpus
 * `nl-atw-pauze` `parameters.breakTiers` (read via `RuleCatalogue`, never
 * hard-coded) — a change to either updates both call sites at once (design
 * D4, Risks).
 *
 * The daily-rest predicate reads `$context['rostering']['plannedClockByEmployeeDate']`,
 * the per-employee date-indexed sibling index `RuleAuditService::buildRosterContext()`
 * builds from every `gepubliceerd`-roster `RosterAssignment` (the
 * `buildAttendanceContext()` precedent), so `occ humaniq:rules:audit` never
 * raises a mandatory violation for a work-in-progress concept roster (design
 * D4's scope discipline) — those are checked on demand via
 * `RosterCheckService` instead.
 *
 * Vacuous-pass discipline (the NlAttendanceChecks precedent): an assignment
 * with a null `plannedEnd` passes `nl-atw-max-werkdag` and `nl-atw-pauze`
 * (shift length not decidable); an assignment whose previous working day has
 * no sibling assignment, or whose sibling's `plannedEnd` is null, passes
 * `nl-atw-dagelijkse-rust`.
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
 * @spec openspec/specs/rostering/spec.md#REQ-ROST-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use Override;

/**
 * Dutch Arbeidstijdenwet (working time) executable checks over RosterAssignment,
 * reusing NlAttendanceChecks' constants and the corpus nl-atw-pauze breakTiers.
 */
final class NlRosterChecks implements CheckProvider {

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WorkingTimeRules holds the working-time arithmetic as pure functions, shared with NlAttendanceChecks, whose breakTiers() reads the memoised rule corpus; check providers are static by contract.
	 */
	#[Override]
	public static function checks(): array {
		return [
			'RosterAssignment' => [
				// ATW art. 5:3 lid 2 — >= 11h unbroken rest between consecutive planned working days.
				'nl-atw-dagelijkse-rust' => static fn (array $object, array $context): bool => (new WorkingTimeRules())->dailyRestSatisfied(self::plannedClock($object), ($context['rostering']['plannedClockByEmployeeDate'] ?? null)),
				// ATW art. 5:7 lid 1 — <= 12h per dienst, from the projected planned-clock fields.
				'nl-atw-max-werkdag' => static fn (array $object, array $context): bool => (new WorkingTimeRules())->maxShiftSatisfied(self::plannedClock($object)),
				// ATW art. 5:4 lid 1 — statutory break tiers, read from rule parameters.
				'nl-atw-pauze' => static fn (array $object, array $context): bool => (new WorkingTimeRules())->pauzeSatisfied(self::plannedClock($object), NlAttendanceChecks::breakTiers()),
			],
		];

	}//end checks()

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
	 * A RosterAssignment's planned fields in the clock shape the working-time
	 * rules read.
	 *
	 * @param array<string, mixed> $object The RosterAssignment.
	 *
	 * @return array<string, mixed>
	 */
	private static function plannedClock(array $object): array {
		return [
			'employeeId' => ($object['employeeId'] ?? null),
			'date' => ($object['date'] ?? null),
			'clockIn' => ($object['plannedStart'] ?? null),
			'clockOut' => ($object['plannedEnd'] ?? null),
			'breakMinutes' => ($object['plannedBreakMinutes'] ?? 0),
		];
	}//end plannedClock()
}//end class
