<?php

/**
 * NL Organisational Structure Check Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Executable checks for the two hr-org-core organisational-integrity rules of
 * the labour corpus (lib/Standards/rules/labour.json), mapped onto the
 * OrgUnit / OrgAssignment object types (org-chart-basic):
 * `nl-org-assignment-consistency` — an active OrgAssignment (no endDate, or
 * an endDate not yet in the past) must reference an existing OrgUnit whose
 * `active` is true, and `startDate <= endDate` must hold whenever `endDate`
 * is present; and `nl-org-unit-cycle` — an OrgUnit's `parentUnitId` ancestor
 * chain must be acyclic, including a unit parented to itself.
 *
 * Both predicates are cross-object: they read the `context['related']
 * ['OrgUnit']['byId']` index `RuleAuditService::buildRelatedContext()`
 * populates in its pre-pass (an `{id, parentUnitId, active}` map keyed by id)
 * rather than re-querying the register. This provider does NOT implement
 * SeedsObjects: the seed OrgUnit/OrgAssignment hierarchy — including the one
 * deliberately date-inconsistent assignment that exercises
 * nl-org-assignment-consistency — lives in lib/Settings/register.d/hr-seed.json
 * (ADR-001), the NlPensionFilingChecks precedent for cross-referencing
 * providers.
 *
 * mss-team-scope (round 3) extends this provider — rather than adding a new
 * one, since the new rule is itself an `hr-org-core` org-integrity control
 * consuming the same OrgUnit index this provider already owns — with the
 * shared `nl-mss-manager-consistency` predicate, registered under
 * `Timesheet`/`Expense`/`LeaveRequest`: a record's denormalized
 * `managerUserId` SHOULD equal the `nextcloudUserId` of the manager
 * (`OrgUnit.managerId`) of the record's employee's active OrgAssignment
 * unit. It reads two further `buildRelatedContext()` extensions —
 * `context['related']['OrgAssignment']['byEmployeeId']` (a new index) and
 * the `nextcloudUserId` field added to the existing `Employee` index — plus
 * the `managerId` field added to the existing `OrgUnit` index. Vacuous
 * (passes) whenever any hop of that chain is absent — this rule is
 * `recommended` severity, the deliberate inverse posture of the two
 * `mandatory` predicates above.
 *
 * Converted in part to the table-backed check form
 * (rules-onto-or-decision-tables, next conversion wave):
 * `nl-org-assignment-consistency` is declared as an OpenRegister decision
 * table via the ProvidesTables capability, the date and unit lookups staying
 * here as its derivation; its closure stays as legacyChecks(), the oracle
 * NlOrgTableParityTest compares with, never registered in the engine.
 * `nl-org-unit-cycle` (a walk up the parent chain) and
 * `nl-mss-manager-consistency` (OrgResolutionService's manager-chain
 * resolution) are graph algorithms, not tables, and stay closures.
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
 * @spec openspec/changes/org-chart-basic/specs/org-chart-basic/spec.md#REQ-ORG-005
 * @spec openspec/specs/mss-team-scope/spec.md#REQ-MSS-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use DateTimeImmutable;
use OCA\Humaniq\Service\OrgResolutionService;
use Override;

/**
 * Organisational-structure integrity executable checks (assignment
 * consistency + unit-cycle freedom).
 *
 * @spec openspec/changes/org-chart-basic/specs/org-chart-basic/spec.md#REQ-ORG-005
 * @spec openspec/specs/mss-team-scope/spec.md#REQ-MSS-005
 */
final class NlOrgChecks implements CheckProvider, ProvidesTables {

	use BuildsSatisfiedTables;

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/changes/org-chart-basic/specs/org-chart-basic/spec.md#REQ-ORG-005
	 * @spec openspec/specs/mss-team-scope/spec.md#REQ-MSS-005
	 */
	#[Override]
	public static function checks(): array {
		return [
			'OrgUnit' => [
				// Administration-integrity control — the parentUnitId chain
				// must never re-enter a unit already walked.
				'nl-org-unit-cycle' => static fn (array $object, array $context): bool => self::unitCycleFree($object, $context),
			],
			// mss-team-scope: one shared manager-consistency predicate,
			// registered under the three approval-carrying schemas. A
			// `recommended`-severity data-quality lamp, deliberately the
			// inverse posture of the two `mandatory` predicates above:
			// fail-open (vacuous pass) on absent org data, fail-closed only
			// on a provable mismatch.
			'Timesheet' => [
				'nl-mss-manager-consistency' => static fn (array $object, array $context): bool => self::managerConsistent($object, $context),
			],
			'Expense' => [
				'nl-mss-manager-consistency' => static fn (array $object, array $context): bool => self::managerConsistent($object, $context),
			],
			'LeaveRequest' => [
				'nl-mss-manager-consistency' => static fn (array $object, array $context): bool => self::managerConsistent($object, $context),
			],
		];

	}//end checks()

	/**
	 * {@inheritDoc}
	 *
	 * `nl-org-assignment-consistency`: a placement ending before it starts
	 * fails; a placement still active today fails unless it resolves to an
	 * active unit. An ended, coherently dated placement passes.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	#[Override]
	public static function tables(): array {
		return [
			'OrgAssignment' => [
				'nl-org-assignment-consistency' => self::nlOrgAssignmentConsistencyRule(),
			],
		];

	}//end tables()

	/**
	 * The nl-org-assignment-consistency rule: its input derivation and decision table.
	 *
	 * @return array<string, mixed>
	 */
	private static function nlOrgAssignmentConsistencyRule(): array {
		return [
			'derive' => static fn (array $object, array $context): array => self::placementInputs(object: $object, context: $context),
			'table' => self::satisfiedTable(
				[['name' => 'endsBeforeStart', 'type' => 'boolean'], ['name' => 'active', 'type' => 'boolean'], ['name' => 'inActiveUnit', 'type' => 'boolean']],
				[
					['id' => 'ends-before-start', 'inputEntries' => ['true', '-', '-'], 'outputEntries' => [false]],
					['id' => 'active-outside-an-active-unit', 'inputEntries' => ['false', 'true', 'false'], 'outputEntries' => [false]],
				]
			),
		];

	}//end nlOrgAssignmentConsistencyRule()

	/**
	 * The placement table's inputs: whether the end date (when given) lies
	 * before the start, whether the placement is still active today, and
	 * whether it resolves to an active unit.
	 *
	 * @param array<string, mixed> $object The OrgAssignment.
	 * @param array<string, mixed> $context Evaluation context; reads `related.OrgUnit.byId`.
	 *
	 * @return array{endsBeforeStart: bool, active: bool, inActiveUnit: bool}
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function placementInputs(array $object, array $context): array {
		$endDate = trim((string)($object['endDate'] ?? ''));

		return [
			'endsBeforeStart' => ($endDate !== '' && self::endsBeforeStart(startDate: trim((string)($object['startDate'] ?? '')), endDate: $endDate) === true),
			'active' => self::isCurrentlyActive($endDate),
			'inActiveUnit' => self::placedInActiveUnit(object: $object, context: $context),
		];

	}//end placementInputs()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec exclude deliberately empty SeedsObjects contract stub — the seed OrgUnit/OrgAssignment hierarchy lives in hr-seed.json (ADR-001, see the class header)
	 */
	#[Override]
	public static function seedSpec(): array {
		return [];
	}//end seedSpec()

	/**
	 * True when the assignment's dates are coherent (no endDate, or endDate
	 * on/after startDate) AND, while the assignment is itself active (no
	 * endDate, or endDate not yet in the past), its `orgUnitId` resolves in
	 * the context's OrgUnit index to a unit with `active: true`. Fail-closed
	 * on a dangling or missing `orgUnitId` while active. A coherently-dated,
	 * already-ended placement is never checked against the unit's current
	 * `active` flag — historical placements may point at retired units.
	 *
	 * @param array<string, mixed> $object The OrgAssignment.
	 * @param array<string, mixed> $context Evaluation context (carries `related`).
	 *
	 * @return bool
	 */
	private static function assignmentConsistent(array $object, array $context): bool {
		$startDate = trim((string)($object['startDate'] ?? ''));
		$endDate = trim((string)($object['endDate'] ?? ''));

		if ($endDate !== '' && self::endsBeforeStart(startDate: $startDate, endDate: $endDate) === true) {
			return false;
		}

		if (self::isCurrentlyActive($endDate) === false) {
			// A coherently-dated, already-ended placement — historical
			// placements may point at a retired unit.
			return true;
		}

		return self::placedInActiveUnit(object: $object, context: $context);
	}//end assignmentConsistent()

	/**
	 * Whether a placement ends before it starts; an unreadable date never does.
	 *
	 * @param string $startDate The first day.
	 * @param string $endDate The last day.
	 *
	 * @return bool
	 */
	private static function endsBeforeStart(string $startDate, string $endDate): bool {
		$start = strtotime($startDate);
		$end = strtotime($endDate);

		return $start !== false && $end !== false && $end < $start;
	}//end endsBeforeStart()

	/**
	 * Whether a placement names a known, active unit.
	 *
	 * @param array<string, mixed> $object The placement.
	 * @param array<string, mixed> $context The evaluation context.
	 *
	 * @return bool
	 */
	private static function placedInActiveUnit(array $object, array $context): bool {
		$orgUnitId = trim((string)($object['orgUnitId'] ?? ''));
		if ($orgUnitId === '') {
			return false;
		}

		$unit = (self::relatedOrgUnitsById($context)[$orgUnitId] ?? null);

		return is_array($unit) === true && ($unit['active'] ?? false) === true;
	}//end placedInActiveUnit()

	/**
	 * True when the placement is current — no `endDate`, or an `endDate` on
	 * or after today (the audit run date).
	 *
	 * @param string $endDate The (already-trimmed) `endDate` value, or ''.
	 *
	 * @return bool
	 */
	private static function isCurrentlyActive(string $endDate): bool {
		if ($endDate === '') {
			return true;
		}

		$end = strtotime($endDate);
		if ($end === false) {
			return true;
		}

		$today = (new DateTimeImmutable('today'))->getTimestamp();
		return $end >= $today;
	}//end isCurrentlyActive()

	/**
	 * True when this OrgUnit's `parentUnitId` ancestor chain never re-enters
	 * a unit already visited (a visited-set parent walk, no depth-limit
	 * heuristic) — including a unit parented to itself. A dangling parent
	 * (not present in the context's OrgUnit index) simply ends the walk
	 * without a violation: a missing node, not a cycle.
	 *
	 * @param array<string, mixed> $object The OrgUnit.
	 * @param array<string, mixed> $context Evaluation context (carries `related`).
	 *
	 * @return bool
	 */
	private static function unitCycleFree(array $object, array $context): bool {
		$ownId = trim((string)($object['id'] ?? $object['@self']['id'] ?? ''));
		$parentId = trim((string)($object['parentUnitId'] ?? ''));
		if ($parentId === '') {
			return true;
		}

		$visited = [];
		if ($ownId !== '') {
			$visited[$ownId] = true;
		}

		return self::parentChainEnds(current: $parentId, visited: $visited, byId: self::relatedOrgUnitsById($context));
	}//end unitCycleFree()

	/**
	 * Walk up the parent chain from a unit: false when it returns to a unit
	 * already visited (a cycle), true when it reaches the top or a dangling
	 * parent.
	 *
	 * @param string                              $current The unit to start from.
	 * @param array<string, bool>                 $visited The units seen so far.
	 * @param array<string, array<string, mixed>> $byId    The OrgUnits by id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/mss-team-scope/spec.md#REQ-MSS-005
	 */
	private static function parentChainEnds(string $current, array $visited, array $byId): bool {
		while ($current !== '') {
			if (isset($visited[$current]) === true) {
				return false;
			}

			$visited[$current] = true;

			$unit = ($byId[$current] ?? null);
			if (is_array($unit) === false) {
				// Dangling parent — a missing-node problem, not a cycle.
				return true;
			}

			$current = trim((string)($unit['parentUnitId'] ?? ''));
		}

		return true;
	}//end parentChainEnds()

	/**
	 * The `related.OrgUnit.byId` index from the context, or an empty array
	 * when the pre-pass has not populated it (e.g. the schema is not yet
	 * imported).
	 *
	 * @param array<string, mixed> $context Evaluation context.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function relatedOrgUnitsById(array $context): array {
		$byId = ($context['related']['OrgUnit']['byId'] ?? []);
		return is_array($byId) === true ? $byId : [];
	}//end relatedOrgUnitsById()

	/**
	 * True (satisfied/vacuous) unless the record carries a non-empty
	 * `managerUserId`, at least one of the employee's active OrgAssignments
	 * fully resolves a manager `nextcloudUserId` through the OrgUnit and
	 * Employee indexes, and NONE of the resolved manager ids equals
	 * `managerUserId` (mss-team-scope). Vacuous — passes — whenever any hop
	 * of the chain is absent: no stamp, no `employeeId`, no active
	 * assignment, an unresolvable/unmanaged unit, an unresolvable manager
	 * Employee, or a manager without a `nextcloudUserId`. Multiple
	 * concurrent active placements: matching ANY resolved manager passes
	 * (any-match), mirroring how a person may legitimately be placed in more
	 * than one unit.
	 *
	 * The chain walk itself lives in {@see OrgResolutionService} —
	 * hours-process-redesign Decision 5 moved it there so this audit and the
	 * server-side stamp (TimesheetProcessStampListener) share one code path
	 * and cannot disagree. This predicate keeps only its audit posture: the
	 * vacuous-pass wrapping and the any-match verdict.
	 *
	 * @param array<string, mixed> $object The Timesheet/Expense/LeaveRequest record.
	 * @param array<string, mixed> $context Evaluation context (carries `related`).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	private static function managerConsistent(array $object, array $context): bool {
		$managerUserId = trim((string)($object['managerUserId'] ?? ''));
		if ($managerUserId === '') {
			// Optional field, not stamped — vacuous pass.
			return true;
		}

		$employeeId = trim((string)($object['employeeId'] ?? ''));
		if ($employeeId === '') {
			return true;
		}

		// The service is pure/stateless; direct construction keeps this
		// provider's static, container-free contract.
		$resolver = new OrgResolutionService();
		$resolvedManagerNextcloudUserIds = $resolver->resolveManagerUserIds(employeeId: $employeeId, onDate: (new DateTimeImmutable('today'))->format('Y-m-d'), indexes: ['assignments' => self::relatedOrgAssignmentsByEmployeeId($context), 'units' => self::relatedOrgUnitsById($context), 'employees' => self::relatedEmployeesById($context)]
		);

		if (count($resolvedManagerNextcloudUserIds) === 0) {
			// No active placement's chain fully resolved — vacuous pass.
			return true;
		}

		// Fail-closed ONLY on a provable mismatch: at least one chain fully
		// resolved, and none of them equals the stamped managerUserId.
		return in_array($managerUserId, $resolvedManagerNextcloudUserIds, true);
	}//end managerConsistent()

	/**
	 * The `related.OrgAssignment.byEmployeeId` index from the context (lists
	 * of `{orgUnitId, endDate}`), or an empty array when the pre-pass has not
	 * populated it.
	 *
	 * @param array<string, mixed> $context Evaluation context.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private static function relatedOrgAssignmentsByEmployeeId(array $context): array {
		$byEmployeeId = ($context['related']['OrgAssignment']['byEmployeeId'] ?? []);
		return is_array($byEmployeeId) === true ? $byEmployeeId : [];
	}//end relatedOrgAssignmentsByEmployeeId()

	/**
	 * The `related.Employee.byId` index from the context, or an empty array
	 * when the pre-pass has not populated it.
	 *
	 * @param array<string, mixed> $context Evaluation context.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function relatedEmployeesById(array $context): array {
		$byId = ($context['related']['Employee']['byId'] ?? []);
		return is_array($byId) === true ? $byId : [];
	}//end relatedEmployeesById()

	/**
	 * The placement closure the engine ran before tables() declared the rule;
	 * NlOrgTableParityTest holds the table to it. Not registered.
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 */
	public static function legacyChecks(): array {
		return [
			'OrgAssignment' => [
				'nl-org-assignment-consistency' => static fn (array $object, array $context): bool => self::assignmentConsistent($object, $context),
			],
		];

	}//end legacyChecks()

}//end class
