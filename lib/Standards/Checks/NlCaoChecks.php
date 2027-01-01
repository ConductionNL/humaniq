<?php

/**
 * NL CAO (collective-labour-agreement) Check Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Executable checks for the two below-CAO-minimum rules the `cao-library` change
 * added to the corpus (lib/Standards/rules/payroll.json /
 * lib/Standards/rules/labour.json), both `CaoRegistry`-backed and
 * placeholder-aware (design.md D4/D5):
 *
 * - `nl-cao-minimumloon-schaal` (EmploymentContract): vacuous when the contract
 *   names no CAO/scale, or `(new CaoCorpus())->minMonthlyWageCents()` returns null
 *   (unknown CAO/scale, or the CAO's payScales figure is unverified/placeholder).
 *   Otherwise the owning employee's `grossMonthlySalary` — resolved via the
 *   `cao.employeesById` audit context (the `payroll.runsById` precedent,
 *   RuleAuditService::audit()) — must be at least the CAO minimum for that scale.
 * - `nl-cao-verlof-minimum` (LeaveBalance): vacuous when the balance is not the
 *   statutory annual leave type, when no CAO resolves for the employee (the
 *   `cao.caoByEmployeeId` audit context), or when `(new CaoCorpus())->minLeaveHours()`
 *   returns null (unverified/placeholder). Otherwise `entitledHours +
 *   bovenwettelijkHours` must be at least the CAO minimum for the balance's
 *   `contractHoursPerWeek`. NOTE: the LeaveBalance schema's `leaveType` enum
 *   (lib/Settings/register.d/hr-leave.json) is `[holiday, sick, unpaid, special,
 *   care, parental]` — there is no literal `vakantie` value on this schema (the
 *   spec.md REQ-CAO-004 prose uses the Dutch term); `holiday` IS the statutory
 *   annual leave type and is what this predicate scopes to.
 *
 * Also implements `SeedsObjects` + `UpsertsObjects` (design.md D7/REQ-CAO-006):
 * projects one read-only `Cao` object per `(new CaoCorpus())->availableCaos()` entry,
 * upserted by the natural `caoId` key (NOT the OpenRegister object id) so
 * re-seeding after a corpus edit converges the display objects instead of
 * silently going stale after the first seed run.
 *
 * Converted to the table-backed check form (rules-onto-or-decision-tables,
 * next conversion wave): the three rules are declared as OpenRegister
 * decision tables via the ProvidesTables capability. Resolving the CAO
 * figures and the employee stays here as the derivation (null where a rule
 * is advisory or undecidable); the shared Dmn\DecisionTableEvaluator
 * decides. The pre-table closures stay as legacyChecks(), the oracle
 * NlCaoTableParityTest compares with, never registered in the engine, until
 * staged retirement (REQ-RULE-009).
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
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-003
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-004
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use OCA\Humaniq\Standards\CaoCorpus;
use Override;

/**
 * Below-CAO-minimum (pay scale + leave) executable checks, plus the CAO
 * reference-object seed.
 */
final class NlCaoChecks implements CheckProvider, ProvidesTables, SeedsObjects, UpsertsObjects {

	use BuildsSatisfiedTables;

	/**
	 * The statutory annual leave type value on the LeaveBalance schema
	 * (`leaveType` enum) that `nl-cao-verlof-minimum` scopes to.
	 *
	 * @var string
	 */
	private const ANNUAL_LEAVE_TYPE = 'holiday';

	/**
	 * {@inheritDoc}
	 *
	 * Empty: the three rules this provider owns are table-declared (see tables()).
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
	 * `nl-cao-minimumloon-schaal`: a salary below the verified scale minimum
	 * fails. `nl-cao-component-onbekend`: a contract naming a component its
	 * agreement does not declare fails. `nl-cao-verlof-minimum`: annual leave
	 * granted below the verified CAO minimum fails. Each derives null where the
	 * rule is out of scope, advisory or undecidable, and then passes.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-003
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-004
	 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-002
	 */
	#[Override]
	public static function tables(): array {
		return [
			'EmploymentContract' => [
				'nl-cao-minimumloon-schaal' => [
					'derive' => static fn (array $object, array $context): ?array => self::scaleInputs($object, $context),
					'table' => self::satisfiedTable(
						[['name' => 'shortfallCents', 'type' => 'number']],
						[['id' => 'salary-below-scale-minimum', 'inputEntries' => ['> 0'], 'outputEntries' => [false]]]
					),
				],
				'nl-cao-component-onbekend' => [
					'derive' => static fn (array $object): array => self::componentInputs($object),
					'table' => self::satisfiedTable(
						[['name' => 'undeclaredComponents', 'type' => 'number']],
						[['id' => 'component-not-declared', 'inputEntries' => ['> 0'], 'outputEntries' => [false]]]
					),
				],
			],
			'LeaveBalance' => [
				'nl-cao-verlof-minimum' => [
					'derive' => static fn (array $object, array $context): ?array => self::leaveInputs($object, $context),
					'table' => self::satisfiedTable(
						[['name' => 'shortfallHours', 'type' => 'number']],
						[['id' => 'leave-below-cao-minimum', 'inputEntries' => ['> 0'], 'outputEntries' => [false]]]
					),
				],
			],
		];

	}//end tables()

	/**
	 * The scale table's input: how far the employee's monthly salary falls
	 * short of the CAO scale's verified minimum, in cents. Null when the
	 * contract names no CAO or scale, the minimum is unknown or unverified, or
	 * the employee or a numeric salary does not resolve.
	 *
	 * @param array<string, mixed> $object       The EmploymentContract.
	 * @param array<string, mixed> $context Evaluation context; reads `cao.employeesById`.
	 *
	 * @return array{shortfallCents: int}|null
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function scaleInputs(array $object, array $context): array|null {
		$minCents = self::scaleMinimumCents(object: $object);
		$salary = self::monthlySalary(object: $object, context: $context);
		if ($minCents === null || is_numeric($salary) === false) {
			return null;
		}

		return ['shortfallCents' => ($minCents - (int)round(((float)$salary) * 100))];

	}//end scaleInputs()

	/**
	 * The CAO minimum monthly wage in cents for the scale the contract names;
	 * null when it names no CAO or scale, or the figure is unknown or unverified.
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return int|null
	 */
	private static function scaleMinimumCents(array $object): int|null {
		$caoId = trim((string)($object['cao'] ?? ''));
		$schaal = trim((string)($object['caoSchaal'] ?? ''));
		if ($caoId === '' || $schaal === '') {
			return null;
		}

		return (new CaoCorpus())->minMonthlyWageCents($caoId, $schaal);
	}//end scaleMinimumCents()

	/**
	 * The gross monthly salary of the record's employee, as the context holds it.
	 *
	 * @param array<string, mixed> $object       The record with an employeeId.
	 * @param array<string, mixed> $context The check context.
	 *
	 * @return mixed
	 */
	private static function monthlySalary(array $object, array $context): mixed {
		$employee = ($context['cao']['employeesById'][trim((string)($object['employeeId'] ?? ''))] ?? null);

		return (is_array($employee) === true ? ($employee['grossMonthlySalary'] ?? null) : null);
	}//end monthlySalary()

	/**
	 * The component table's input: how many of the components the contract
	 * names its agreement does not declare (zero when it names none).
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return array{undeclaredComponents: int}
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function componentInputs(array $object): array {
		$named = array_filter(array_map('strval', (array)($object['caoComponents'] ?? [])), static fn (string $key): bool => trim($key) !== '');
		if ($named === []) {
			return ['undeclaredComponents' => 0];
		}

		return ['undeclaredComponents' => count(array_diff($named, array_keys((new CaoCorpus())->declaredComponents(trim((string)($object['cao'] ?? ''))))))];

	}//end componentInputs()

	/**
	 * The leave table's input: how many hours the granted annual leave
	 * (entitled plus bovenwettelijk) falls short of the CAO minimum for the
	 * contract hours. Null for another leave type, an employee without a CAO,
	 * non-numeric contract hours, or an unknown or unverified minimum.
	 *
	 * @param array<string, mixed> $object       The LeaveBalance.
	 * @param array<string, mixed> $context Evaluation context; reads `cao.caoByEmployeeId`.
	 *
	 * @return array{shortfallHours: float}|null
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function leaveInputs(array $object, array $context): array|null {
		$caoId = trim((string)($context['cao']['caoByEmployeeId'][trim((string)($object['employeeId'] ?? ''))] ?? ''));
		$hours = ($object['contractHoursPerWeek'] ?? null);
		if ((string)($object['leaveType'] ?? '') !== self::ANNUAL_LEAVE_TYPE || $caoId === '' || is_numeric($hours) === false) {
			return null;
		}

		$minHours = (new CaoCorpus())->minLeaveHours($caoId, (float)$hours);
		if ($minHours === null) {
			return null;
		}

		return ['shortfallHours' => ((float)$minHours - ((float)($object['entitledHours'] ?? 0) + (float)($object['bovenwettelijkHours'] ?? 0)))];

	}//end leaveInputs()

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
	 * One `Cao` object per `(new CaoCorpus())->availableCaos()` entry, keyed on the
	 * natural `caoId` field (design.md D7). Values are read straight from
	 * `(new CaoCorpus())->get()` on every call — no local caching of the projection
	 * — so re-seeding after a corpus edit converges the objects (REQ-CAO-006).
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 *
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-006
	 */
	#[Override]
	public static function seedObjects(): array {
		$rows = [];
		foreach ((new CaoCorpus())->availableCaos() as $caoId => $summary) {
			$cao = (new CaoCorpus())->get($caoId);
			if ($cao === null) {
				continue;
			}

			$rows[] = [
				'caoId' => $caoId,
				'name' => $summary['name'],
				'sector' => $summary['sector'],
				'version' => $summary['version'],
				'effectiveDate' => $summary['effectiveDate'],
				'payScales' => self::leafValue($cao['payScales'] ?? null),
				'payScalesVerified' => self::leafVerified($cao['payScales'] ?? null),
				'allowances' => self::leafValue($cao['allowances'] ?? null),
				'leaveEntitlement' => self::leafValue($cao['leaveEntitlement'] ?? null),
				'leaveEntitlementVerified' => self::leafVerified($cao['leaveEntitlement'] ?? null),
				'workingTime' => self::leafValue($cao['workingTime'] ?? null),
				'source' => self::sourcesSummary((array)($cao['basedOn'] ?? [])),
			];
		}

		return ['Cao' => $rows];
	}//end seedObjects()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-006
	 */
	#[Override]
	public static function upsertKeys(): array {
		return ['Cao' => 'caoId'];
	}//end upsertKeys()

	/**
	 * The `nl-cao-minimumloon-schaal` predicate (spec.md REQ-CAO-003): vacuous
	 * pass when `cao`/`caoSchaal` is absent or `CaoRegistry::minMaandloonCents`
	 * resolves null (unknown CAO/scale, or unverified/placeholder); also
	 * vacuous when the owning employee cannot be resolved or carries no
	 * numeric `grossMonthlySalary` (nothing decidable — mirrors the
	 * `NlEngineChecks` "unresolvable sibling -> vacuous" precedent). Otherwise
	 * requires round(grossMonthlySalary x 100) >= minMaandloonCents.
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 * @param array<string, mixed> $context Evaluation context; reads `cao.employeesById`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-003
	 */
	private static function minimumloonSchaalSatisfied(array $object, array $context): bool {
		$minCents = self::scaleMinimumCents(object: $object);
		if ($minCents === null) {
			// No CAO/scale named, an unknown one, or an unverified figure -- advisory.
			return true;
		}

		$salaryCents = self::monthlySalaryCents(object: $object, context: $context);

		// An unresolvable employee or a non-numeric salary leaves nothing decidable.
		return $salaryCents === null || $salaryCents >= $minCents;
	}//end minimumloonSchaalSatisfied()

	/**
	 * The gross monthly salary in cents of the contract's employee; null when
	 * the employee does not resolve or carries no numeric salary.
	 *
	 * @param array<string, mixed> $object       The EmploymentContract.
	 * @param array<string, mixed> $context Evaluation context; reads `cao.employeesById`.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-003
	 */
	private static function monthlySalaryCents(array $object, array $context): int|null {
		$salary = self::monthlySalary(object: $object, context: $context);
		if (is_numeric($salary) === false) {
			return null;
		}

		return (int)round(((float)$salary) * 100);
	}//end monthlySalaryCents()

	/**
	 * The `nl-cao-component-onbekend` predicate: every component the contract
	 * names is declared in its agreement's allowances, confirmed or not.
	 * Vacuous when the contract names none.
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-002
	 */
	private static function componentsKnown(array $object): bool {
		$named = array_filter(array_map('strval', (array)($object['caoComponents'] ?? [])), static fn (string $key): bool => trim($key) !== '');
		if ($named === []) {
			return true;
		}

		$declared = (new CaoCorpus())->declaredComponents(trim((string)($object['cao'] ?? '')));
		return array_diff($named, array_keys($declared)) === [];
	}//end componentsKnown()

	/**
	 * The `nl-cao-verlof-minimum` predicate (spec.md REQ-CAO-004): vacuous
	 * pass when `leaveType` is not the statutory annual type (`holiday` on
	 * this schema -- see class docblock), when no CAO resolves for the
	 * employee, when `contractHoursPerWeek` is absent, or when
	 * `CaoRegistry::minLeaveHours` resolves null (unverified/placeholder).
	 * Otherwise requires entitledHours + bovenwettelijkHours >=
	 * minLeaveHours(cao, contractHoursPerWeek).
	 *
	 * @param array<string, mixed> $object The LeaveBalance.
	 * @param array<string, mixed> $context Evaluation context; reads `cao.caoByEmployeeId`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-004
	 */
	private static function verlofMinimumSatisfied(array $object, array $context): bool {
		if ((string)($object['leaveType'] ?? '') !== self::ANNUAL_LEAVE_TYPE) {
			// Not the statutory annual leave type -- out of scope.
			return true;
		}

		$employeeId = trim((string)($object['employeeId'] ?? ''));
		$caoId = trim((string)($context['cao']['caoByEmployeeId'][$employeeId] ?? ''));
		if ($caoId === '') {
			// No CAO resolves for this employee's active contract -- out of scope.
			return true;
		}

		$contractHoursPerWeek = self::numericContractHours(object: $object);
		if ($contractHoursPerWeek === null) {
			// Not decidable from this object alone (matches the sibling
			// nl-verlof-wettelijk-minimum vacuous-pass discipline).
			return true;
		}

		$minHours = (new CaoCorpus())->minLeaveHours($caoId, $contractHoursPerWeek);
		if ($minHours === null) {
			// Unknown CAO, or the leave figure is unverified/placeholder -- advisory.
			return true;
		}

		$granted = ((float)($object['entitledHours'] ?? 0) + (float)($object['bovenwettelijkHours'] ?? 0));
		return $granted >= $minHours;
	}//end verlofMinimumSatisfied()

	/**
	 * The contract hours per week when the object carries a numeric figure.
	 *
	 * @param array<string, mixed> $object The LeaveBalance.
	 *
	 * @return float|null The hours, or null when absent, empty or not numeric.
	 */
	private static function numericContractHours(array $object): ?float {
		$hours = ($object['contractHoursPerWeek'] ?? null);
		if ($hours === null || $hours === '' || is_numeric($hours) === false) {
			return null;
		}

		return (float)$hours;
	}//end numericContractHours()

	/**
	 * The `value` of a `{value, source, verified}` leaf, or an empty array
	 * when the leaf is absent/malformed.
	 *
	 * @param mixed $leaf The candidate leaf.
	 *
	 * @return array<string, mixed>
	 */
	private static function leafValue(mixed $leaf): array {
		if (is_array($leaf) === false || is_array($leaf['value'] ?? null) === false) {
			return [];
		}

		return $leaf['value'];
	}//end leafValue()

	/**
	 * Whether a `{value, source, verified}` leaf is hard-verified (i.e.
	 * `verified === true` and not `placeholder: true`) -- surfaced on the
	 * seeded `Cao` object so the reference page can show maintainers which
	 * figures still need confirming against the CAO-tekst.
	 *
	 * @param mixed $leaf The candidate leaf.
	 *
	 * @return bool
	 */
	private static function leafVerified(mixed $leaf): bool {
		if (is_array($leaf) === false) {
			return false;
		}

		return ($leaf['verified'] ?? false) === true && ($leaf['placeholder'] ?? false) !== true;
	}//end leafVerified()

	/**
	 * A human-readable one-line summary of a CAO's `basedOn` citations.
	 *
	 * @param array<int, array<string, mixed>> $basedOn The CAO's `basedOn` list.
	 *
	 * @return string
	 */
	private static function sourcesSummary(array $basedOn): string {
		$docs = [];
		foreach ($basedOn as $entry) {
			if (is_array($entry) === true && trim((string)($entry['doc'] ?? '')) !== '') {
				$docs[] = (string)$entry['doc'];
			}
		}

		return implode('; ', $docs);
	}//end sourcesSummary()

	/**
	 * What the engine ran for these three rules before tables(): the scale,
	 * component and leave closures. NlCaoTableParityTest checks that the
	 * tables agree with them; they are not registered.
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-003
	 */
	public static function legacyChecks(): array {
		return [
			'EmploymentContract' => [
				'nl-cao-minimumloon-schaal' => static fn (array $object, array $context): bool => self::minimumloonSchaalSatisfied($object, $context),
				'nl-cao-component-onbekend' => static fn (array $object): bool => self::componentsKnown($object),
			],
			'LeaveBalance' => [
				'nl-cao-verlof-minimum' => static fn (array $object, array $context): bool => self::verlofMinimumSatisfied($object, $context),
			],
		];

	}//end legacyChecks()

}//end class
