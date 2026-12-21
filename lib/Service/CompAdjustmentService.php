<?php

/**
 * Comp Adjustment Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The imperative effective-dating write for compensation review cycles
 * (comp-cycles design.md D5): lifecycle guards are read-only per
 * OpenRegister's contract, so `CompEffectiveDateGuard` alone cannot stamp the
 * employee's new salary — this service owns that write.
 *
 * For an approved CompAdjustment whose `effectiveDate` has arrived it:
 *
 * 1. Refuses non-approved or not-yet-due adjustments (the same predicate
 *    `CompEffectiveDateGuard` enforces — belt and braces, since a service
 *    write should never rely solely on a guard it does not control the
 *    invocation of).
 * 2. Validates `proposedSalary` sits within the target SalaryBand's
 *    `[minSalary, maxSalary]` (vacuous when `targetBandId` is null, the
 *    `comp-adjustment-within-band` rule).
 * 3. Writes `grossMonthlySalary` onto the **Employee** — verified: the
 *    payroll engine reads `Employee.grossMonthlySalary`, and
 *    `EmploymentContract` carries only `hourlyWage` (no monthly-salary
 *    field), so the Employee record is the only target that flows into pay.
 *    `Employee.grossMonthlySalary` is stored as a plain euro-denominated
 *    float (verified against lib/Settings/register.d/hr-objects.json and its
 *    seed data, e.g. `3800.00` — NOT integer cents), while CompAdjustment's
 *    own `currentSalary`/`proposedSalary` are integer cents (this change's
 *    convention). The write therefore converts cents -> euros with the same
 *    `cents / 100` idiom `PayrollRunService::euros()` and
 *    `NlCaoChecks::minimumloonSchaalSatisfied()` already use for this exact
 *    boundary — never a bare cents value dropped onto a euro field.
 * 4. Stamps `appliedAt` and drives the `effectuate` transition
 *    (approved -> effective) via the ordinary object write that carries the
 *    transition (the NoSelfApprovalGuard/PayrollRunService idiom) — no
 *    separate "transition" API exists in this codebase.
 *
 * Idempotent per adjustment: an already-`effective` adjustment is a no-op.
 * Never edits any other status and never touches a PayrollRun.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-007
 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\CompAdjustmentServiceInterface;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Support\ResolvesObjectService;
use OCA\Humaniq\Support\SavesWithoutRbac;
use OCA\Humaniq\Support\LoadsAllRows;

/**
 * Effectuates approved, due CompAdjustments: within-band validation, the
 * cents-to-euros Employee.grossMonthlySalary write, and driving the
 * effectuate transition.
 *
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
 */
class CompAdjustmentService implements CompAdjustmentServiceInterface {

	use ConvertsRowsToArrays;
	use ResolvesObjectService;
	use SavesWithoutRbac;
	use LoadsAllRows;

	/**
	 * Max objects loaded per type.
	 *
	 * @var int
	 */
	private const LIMIT = 10000;

	/**
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param SettingsService $settingsService Register slug source.
	 * @param LoggerInterface $logger Logger.
	 * @param CompBandValidator $bandValidator The within-band predicate over a resolved SalaryBand.
	 * @param CompContractChange $contractChange The hourly wage and step a change writes onto its contract.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly CompBandValidator $bandValidator,
		private readonly CompContractChange $contractChange = new CompContractChange(),
	) {

	}//end __construct()

	/**
	 * Effectuate one CompAdjustment by id — the guarded endpoint's entry
	 * point (design.md D6). The controller has already RBAC-resolved the
	 * adjustment; this re-fetches it unscoped and applies the same
	 * approved+due+within-band predicate before writing.
	 *
	 * @param string $adjustmentId The CompAdjustment id.
	 * @param string|null $asOf ISO date to evaluate "due" against, or null for today.
	 *
	 * @return array<string, mixed> Outcome: {adjustmentId, status, message, employeeId, newGrossMonthlySalary}.
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
	 */
	public function effectuateOne(string $adjustmentId, ?string $asOf = null): array {
		$adjustmentId = trim($adjustmentId);
		if ($adjustmentId === '') {
			return $this->outcome('', 'failed', 'Geen adjustmentId opgegeven.');
		}

		$adjustment = $this->findById('CompAdjustment', $adjustmentId);
		if ($adjustment === null) {
			return $this->outcome($adjustmentId, 'failed', 'Aanpassing niet gevonden.');
		}

		return $this->effectuate($adjustment, $asOf, false);
	}//end effectuateOne()

	/**
	 * Batch-effectuate every due, approved CompAdjustment in a
	 * CompReviewCycle — the `occ humaniq:comp:effectuate --cycle` entry point
	 * (design.md D5).
	 *
	 * @param string $cycleId The CompReviewCycle id.
	 * @param string|null $asOf ISO date to evaluate "due" against, or null for today.
	 * @param bool $dryRun When true, evaluates and reports without writing anything.
	 *
	 * @return array<int, array<string, mixed>> One outcome per CompAdjustment in the cycle.
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
	 */
	public function effectuateCycle(string $cycleId, ?string $asOf = null, bool $dryRun = false): array {
		$cycleId = trim($cycleId);
		if ($cycleId === '') {
			return [];
		}

		$outcomes = [];
		foreach ($this->loadAll('CompAdjustment') as $adjustment) {
			if ((string)($adjustment['cycleId'] ?? '') !== $cycleId) {
				continue;
			}

			$outcomes[] = $this->effectuate($adjustment, $asOf, $dryRun);
		}

		return $outcomes;
	}//end effectuateCycle()

	/**
	 * The shared effectuation core: approved+due+within-band predicate, then
	 * (unless dry-run) the Employee write + appliedAt stamp + effectuate
	 * transition. Idempotent: an already-effective adjustment is a no-op.
	 *
	 * @param array<string, mixed> $adjustment The CompAdjustment.
	 * @param string|null $asOf ISO date to evaluate "due" against, or null for today.
	 * @param bool $dryRun When true, evaluates without writing.
	 *
	 * @return array<string, mixed> Outcome.
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-007
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-004
	 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-002
	 */
	private function effectuate(array $adjustment, string|null $asOf, bool $dryRun): array {
		$adjustmentId = self::adjustmentId($adjustment);
		$refusal = ($this->statusRefusal(adjustment: $adjustment) ?? $this->dueRefusal(adjustment: $adjustment, asOf: $asOf) ?? $this->salaryRefusal(adjustment: $adjustment));
		if ($refusal !== null) {
			return $refusal;
		}

		// salaryRefusal() refused a non-numeric proposed salary above.
		$proposedSalaryCents = (int)$adjustment['proposedSalary'];

		[$employee, $employeeRefusal] = $this->employeeFor(adjustment: $adjustment);
		if ($employee === null) {
			return $employeeRefusal;
		}

		$employeeId = trim((string)($adjustment['employeeId'] ?? ''));

		// Employee.grossMonthlySalary stores euros (seeded as 3800.00), not
		// cents: the PayrollRunService::euros() conversion, rounded to 2 decimals.
		$employee['grossMonthlySalary'] = round(($proposedSalaryCents / 100), 2);

		$contractChange = $this->contractChange($adjustment);
		if ($contractChange === false) {
			return $this->outcome($adjustmentId, 'refused-contract-unresolvable', 'Het gekoppelde contract kon niet worden geladen; het uurloon of de trede kan niet worden bijgewerkt.');
		}

		if ($dryRun === true) {
			return $this->effectuated(
				outcome: $this->outcome($adjustmentId, 'would-apply', 'Zou grossMonthlySalary bijwerken naar ' . $employee['grossMonthlySalary'] . ' en de aanpassing effectief maken (dry-run: niets geschreven).'),
				employee: ['id' => $employeeId, 'grossMonthlySalary' => $employee['grossMonthlySalary']],
				contractChange: $contractChange
			);
		}

		$writeFailure = $this->writeFailure(adjustment: $adjustment, write: ['adjustmentId' => $adjustmentId, 'employee' => $employee, 'employeeId' => $employeeId, 'contractChange' => $contractChange]);
		if ($writeFailure !== null) {
			return $writeFailure;
		}

		return $this->effectuated(
			outcome: $this->outcome($adjustmentId, 'applied', 'Brutomaandsalaris bijgewerkt naar ' . $employee['grossMonthlySalary'] . '; aanpassing is nu effectief.'),
			employee: ['id' => $employeeId, 'grossMonthlySalary' => $employee['grossMonthlySalary']],
			contractChange: $contractChange
		);
	}//end effectuate()

	/**
	 * The employee an adjustment names, or the refusal when it names none or the employee does not load.
	 *
	 * @param array<string, mixed> $adjustment The adjustment.
	 *
	 * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null} The employee and null, or null and the refusal.
	 */
	private function employeeFor(array $adjustment): array {
		$adjustmentId = self::adjustmentId($adjustment);
		$employeeId = trim((string)($adjustment['employeeId'] ?? ''));
		if ($employeeId === '') {
			return [null, $this->outcome($adjustmentId, 'refused-employee-unresolvable', 'Aanpassing verwijst niet naar een medewerker.')];
		}

		$employee = $this->findById('Employee', $employeeId);
		if ($employee === null) {
			return [null, $this->outcome($adjustmentId, 'refused-employee-unresolvable', 'De gekoppelde medewerker kon niet worden geladen.')];
		}

		return [$employee, null];
	}//end employeeFor()

	/**
	 * The outcome carrying the employee, the new salary and the contract change.
	 *
	 * @param array<string, mixed> $outcome        The outcome so far.
	 * @param array<string, mixed> $employee       The employee `id` and new `grossMonthlySalary`.
	 * @param mixed                $contractChange The contract change to describe.
	 *
	 * @return array<string, mixed>
	 */
	private function effectuated(array $outcome, array $employee, mixed $contractChange): array {
		$outcome['employeeId'] = $employee['id'];
		$outcome['newGrossMonthlySalary'] = $employee['grossMonthlySalary'];

		return $this->contractChange->describe($outcome, $contractChange);
	}//end effectuated()

	/**
	 * The refusal when the proposed salary is not a number or falls outside
	 * the salary band, or null.
	 *
	 * @param array<string, mixed> $adjustment The adjustment.
	 *
	 * @return array<string, mixed>|null
	 */
	private function salaryRefusal(array $adjustment): ?array {
		$adjustmentId = self::adjustmentId($adjustment);
		if (is_numeric(($adjustment['proposedSalary'] ?? null)) === false) {
			return $this->outcome($adjustmentId, 'refused-not-due', 'Aanpassing heeft geen geldig voorgesteld salaris.');
		}

		$bandCheck = $this->withinBand($adjustment, (int)$adjustment['proposedSalary']);
		if ($bandCheck !== null) {
			return $this->outcome($adjustmentId, $bandCheck['status'], $bandCheck['message']);
		}

		return null;
	}//end salaryRefusal()

	/**
	 * Write the new salary, the contract change and the effective status, in
	 * that order; the failure outcome of the first write that fails, or null.
	 *
	 * @param array<string, mixed> $adjustment The adjustment.
	 * @param array<string, mixed> $write      The adjustment id, the employee with its new salary, its id and the contract change.
	 *
	 * @return array<string, mixed>|null
	 */
	private function writeFailure(array $adjustment, array $write): ?array {
		$salaryError = $this->writeSalary(employee: $write['employee'], employeeId: $write['employeeId']);
		if ($salaryError !== null) {
			return $this->outcome($write['adjustmentId'], 'failed', 'Bijwerken van het brutomaandsalaris is mislukt: ' . $salaryError);
		}

		$contractError = $this->writeContractChange(contractChange: $write['contractChange']);
		if ($contractError !== null) {
			return $this->outcome($write['adjustmentId'], 'failed', 'Salaris is bijgewerkt, maar het uurloon of de trede op het contract niet: ' . $contractError);
		}

		$effectiveError = $this->markEffective(adjustment: $adjustment);
		if ($effectiveError === null) {
			return null;
		}

		return $this->outcome($write['adjustmentId'], 'failed', 'Salaris is bijgewerkt, maar de aanpassing kon niet effectief worden gemaakt: ' . $effectiveError);
	}//end writeFailure()

	/**
	 * The adjustment's object id.
	 *
	 * @param array<string, mixed> $adjustment The CompAdjustment.
	 *
	 * @return string
	 */
	private static function adjustmentId(array $adjustment): string {
		return (string)($adjustment['id'] ?? $adjustment['@self']['id'] ?? '');
	}//end adjustmentId()

	/**
	 * The refusal for an adjustment whose status does not allow effectuating:
	 * already effective (the idempotent no-op) or not approved.
	 *
	 * @param array<string, mixed> $adjustment The CompAdjustment.
	 *
	 * @return array<string, mixed>|null The outcome, or null when it is approved.
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
	 */
	private function statusRefusal(array $adjustment): ?array {
		$status = (string)($adjustment['status'] ?? '');
		if ($status === 'effective') {
			return $this->outcome(self::adjustmentId($adjustment), 'already-effective', 'Aanpassing is al geëffectueerd; niets te doen (idempotent).');
		}

		if ($status !== 'approved') {
			return $this->outcome(
				self::adjustmentId($adjustment),
				'refused-not-approved',
				'Aanpassing heeft status "' . ($status !== '' ? $status : 'onbekend') . '" — alleen goedgekeurde aanpassingen kunnen worden geëffectueerd.'
			);
		}

		return null;
	}//end statusRefusal()

	/**
	 * The refusal for an adjustment that is not due on `$asOf` (today when
	 * null, blank or unparseable): no valid effective date, or one still in
	 * the future.
	 *
	 * @param array<string, mixed> $adjustment The CompAdjustment.
	 * @param string|null $asOf ISO date to evaluate "due" against.
	 *
	 * @return array<string, mixed>|null The outcome, or null when it is due.
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
	 */
	private function dueRefusal(array $adjustment, ?string $asOf): ?array {
		$effectiveDate = trim((string)($adjustment['effectiveDate'] ?? ''));
		$dueTimestamp = strtotime($effectiveDate);
		if ($dueTimestamp === false) {
			return $this->outcome(self::adjustmentId($adjustment), 'refused-not-due', 'Aanpassing heeft geen (geldige) ingangsdatum; effectueren is geweigerd.');
		}

		if ($dueTimestamp > self::asOfTimestamp($asOf)) {
			return $this->outcome(
				self::adjustmentId($adjustment),
				'refused-not-due',
				'Ingangsdatum (' . $effectiveDate . ') ligt nog in de toekomst; effectueren kan pas op of na deze datum.'
			);
		}

		return null;
	}//end dueRefusal()

	/**
	 * The moment "due" is judged against: `$asOf`, or today when it is null,
	 * blank or unparseable.
	 *
	 * @param string|null $asOf ISO date, or null.
	 *
	 * @return int
	 */
	private static function asOfTimestamp(?string $asOf): int {
		$asOfTimestamp = strtotime(trim((string)$asOf));
		if ($asOfTimestamp === false) {
			return (int)strtotime('today');
		}

		return $asOfTimestamp;
	}//end asOfTimestamp()

	/**
	 * Save the changed EmploymentContract, when the adjustment changes one.
	 *
	 * @param array<string, mixed>|null $contractChange The contract change, or null for none.
	 *
	 * @return string|null The error message, or null on success or when there is nothing to write.
	 */
	private function writeContractChange(?array $contractChange): ?string {
		if ($contractChange === null) {
			return null;
		}

		$error = $this->save(object: $contractChange['contract'], where: ['schema' => 'EmploymentContract', 'uuid' => (string)$contractChange['contractId']]);
		if ($error !== null) {
			$this->logger->error('CompAdjustmentService: kon contract ' . (string)$contractChange['contractId'] . ' niet bijwerken: ' . $error);
		}

		return $error;
	}//end writeContractChange()

	/**
	 * Stamp appliedAt and move the adjustment to `effective`.
	 *
	 * @param array<string, mixed> $adjustment The CompAdjustment.
	 *
	 * @return string|null The error message, or null on success.
	 */
	private function markEffective(array $adjustment): ?string {
		$adjustmentId = self::adjustmentId($adjustment);
		$adjustmentUpdate = $adjustment;
		$adjustmentUpdate['appliedAt'] = gmdate('Y-m-d\TH:i:s\Z');
		$adjustmentUpdate['status'] = 'effective';
		unset($adjustmentUpdate['@self']);

		$error = $this->save(object: $adjustmentUpdate, where: ['schema' => 'CompAdjustment', 'uuid' => $adjustmentId]);
		if ($error !== null) {
			$this->logger->error('CompAdjustmentService: kon aanpassing ' . $adjustmentId . ' niet effectief maken na het bijwerken van het salaris: ' . $error);
		}

		return $error;
	}//end markEffective()

	/**
	 * Write the new salary onto the employee as humaniq's own apply step: the
	 * approved adjustment is the salary approval (its approve transition needs
	 * the salary rule's approver role), so the guarded-field check lets it
	 * through. The marker is the app's shared instance, taken from the
	 * container like the ObjectService.
	 *
	 * @param array<string, mixed> $employee   The employee carrying its new salary.
	 * @param string               $employeeId The employee id.
	 *
	 * @return string|null The error message, or null when written.
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-004
	 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-002
	 */
	private function writeSalary(array $employee, string $employeeId): ?string {
		unset($employee['@self']);

		try {
			$this->container->get(InternalWriteMarker::class)->runInternal(
				fn () => $this->objectService()->saveObject(
					object: $employee,
					options: new ObjectSaveOptions(
						target: new ObjectFindTarget(register: $this->register(), schema: 'Employee'),
						uuid: $employeeId
					),
					_rbac: false,
					_multitenancy: false
				)
			);
		} catch (\Throwable $e) {
			$this->logger->error('CompAdjustmentService: kon grossMonthlySalary niet bijwerken voor ' . $employeeId . ': ' . $e->getMessage());
			return $e->getMessage();
		}

		return null;
	}//end writeSalary()

	/**
	 * The contract write a step or hourly adjustment carries: the contract
	 * with `hourlyWage` from `proposedHourlyWage`, and `salaryStep` from
	 * `toStep` with `stepDate` one year on. Null when the adjustment carries
	 * neither; false when it does but the contract cannot be loaded.
	 *
	 * @param array<string, mixed> $adjustment The CompAdjustment.
	 *
	 * @return array{contractId: string, contract: array<string, mixed>, hourlyWage: float|null, salaryStep: int|null}|false|null
	 *
	 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-003
	 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-004
	 */
	private function contractChange(array $adjustment): array|false|null {
		if ($this->contractChange->touchesContract($adjustment) === false) {
			return null;
		}

		$contractId = trim((string)($adjustment['contractId'] ?? ''));
		$contract = $this->findById('EmploymentContract', $contractId);
		if ($contract === null) {
			return false;
		}

		return [
			'contractId' => $contractId,
			'contract' => $this->contractChange->apply($adjustment, $contract),
			'hourlyWage' => $this->contractChange->hourlyWage($adjustment),
			'salaryStep' => $this->contractChange->toStep($adjustment),
		];
	}//end contractChange()

	/**
	 * The comp-adjustment-within-band predicate, evaluated inline (belt and
	 * braces alongside the corpus CheckProvider, design.md D7): vacuous when
	 * `targetBandId` is null; otherwise the target band is resolved here and
	 * the decision over it is `CompBandValidator::evaluate()`, which refuses
	 * when the band cannot be loaded, carries no numeric `[minSalary,
	 * maxSalary]`, or does not contain the proposed salary.
	 *
	 * @param array<string, mixed> $adjustment The CompAdjustment.
	 * @param int $proposedSalaryCents The proposed salary, in integer cents.
	 *
	 * @return array{status: string, message: string}|null Null when within band (or vacuous); an outcome fragment otherwise.
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-007
	 */
	private function withinBand(array $adjustment, int $proposedSalaryCents): ?array {
		$targetBandId = trim((string)($adjustment['targetBandId'] ?? ''));
		if ($targetBandId === '') {
			// No band targeted -- vacuous (the payScalesVerified advisory-until-confirmed precedent).
			return null;
		}

		// The band is RESOLVED here, because this class owns every OpenRegister
		// lookup; the DECISION over it lives in CompBandValidator.
		return $this->bandValidator->evaluate($this->findById('SalaryBand', $targetBandId), $proposedSalaryCents);
	}//end withinBand()

	/**
	 * Find one object by id, or null when it cannot be loaded/does not exist.
	 *
	 * @param string $schema The schema name.
	 * @param string $id The object id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findById(string $schema, string $id): ?array {
		try {
			$row = $this->objectService()->find(id: $id, options: new ObjectFindOptions(register: $this->register(), schema: $schema));
		} catch (\Throwable $e) {
			$this->logger->info('CompAdjustmentService: kon ' . $schema . ' ' . $id . ' niet laden: ' . $e->getMessage());
			return null;
		}

		if ($row === null) {
			return null;
		}

		return $this->toArray($row);
	}//end findById()

	/**
	 * Build the base outcome array.
	 *
	 * @param string $adjustmentId The CompAdjustment id ('' when unknown).
	 * @param string $status Outcome status.
	 * @param string $message Human-readable outcome message.
	 *
	 * @return array<string, mixed>
	 */
	private function outcome(string $adjustmentId, string $status, string $message): array {
		return [
			'adjustmentId' => ($adjustmentId === '' ? null : $adjustmentId),
			'status' => $status,
			'message' => $message,
		];

	}//end outcome()

	/**
	 * @return string The configured humaniq register slug.
	 */
	private function register(): string {
		return $this->settingsService->getRegisterSlug();
	}//end register()
}//end class
