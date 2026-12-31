<?php

/**
 * Retro Adjustment Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Computes and settles terugwerkende kracht (TWK) corrections for a SEALED
 * prior-period payslip (design.md D1): the original, already-approved/posted/
 * paid Payslip and its PayrollRun are READ ONLY, never passed to
 * `saveObject()`/`deleteObject()`. `adjustFor()` resolves the stored original
 * Payslip for (originalPeriod, employeeId), recomputes an alternative result
 * with the corrected gross salary using the pure `PayrollCalculator` against
 * `TaxTables::load('nl-{originalYear}')` -- the ORIGINAL period's tax year,
 * never the current year (design.md D2, the same-tax-year MVP boundary) --
 * and stores only the cents-exact DIFFERENCE (recomputed - stored) on a new
 * `PayrollAdjustment` object, upserted idempotently keyed on `(originalPeriod,
 * employeeId, correctionRef)` (design.md D3).
 *
 * Adjustments apply only to originals whose PayrollRun is NOT `draft`
 * (design.md D5) -- a still-draft original is recomputed directly via the
 * existing `humaniq:payroll:run --recalculate` engine path; there is nothing for
 * this service to correct.
 *
 * The computed delta settles into the CURRENT open period, never the
 * historical one (design.md D4): `settlementPeriod` defaults to the most
 * recent open draft PayrollRun's period when not given explicitly, and only
 * once `--apply` flips `status: draft -> applied` does
 * `PayrollRunService.generate()` fold the delta into that period's payslip.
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
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-002
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-003
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Payroll\PayPeriod;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Support\ResolvesObjectService;
use OCA\Humaniq\Support\LoadsAllRows;

/**
 * Computes + settles TWK delta corrections against sealed payslips.
 *
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
 */
class RetroAdjustmentService {

	use ConvertsRowsToArrays;
	use ResolvesObjectService;
	use LoadsAllRows;

	/**
	 * Max objects loaded per type.
	 *
	 * @var int
	 */
	private const LIMIT = 10000;

	/**
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param SettingsService $settingsService Register slug.
	 * @param RetroDeltaCalculator $delta Recomputes a sealed payslip with the corrected gross and diffs it.
	 * @param RetroSettlementRuns $runs Finds the period and run an adjustment settles into.
	 * @param RetroEngineInputs $engine Builds the delta columns of the stored adjustment.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly RetroDeltaCalculator $delta,
		private readonly RetroSettlementRuns $runs,
		private readonly RetroEngineInputs $engine,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Compute (and, with `$apply`, settle) a TWK correction -- the occ
	 * `humaniq:payroll:adjust` entry point (design.md D3/D4/D5).
	 *
	 * @param RetroCorrection $correction The period, employee and reference, and the corrected gross (reused from an existing adjustment when null).
	 * @param array{correctionType?: string|null, settlementPeriod?: string|null, apply?: bool} $settlement How to settle it:
	 *     correctionType, a free-text correction classification; settlementPeriod, the period to settle into (null or
	 *     absent to auto-resolve the open draft run's period); apply, whether to flip `status: draft -> applied` and
	 *     stamp `settlementPayrollRunId` (false when absent).
	 *
	 * @return array<string, mixed> Outcome: {adjustmentId, originalPeriod, employeeId, correctionRef, status, message, idempotent, delta, engineVersion, settlementPeriod, settlementLine}.
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-002
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-003
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-005
	 */
	public function adjustFor(RetroCorrection $correction, array $settlement = []): array {
		$correction = $correction->trimmed();

		$refusal = $this->correctionRefusal(correction: $correction);
		if ($refusal !== null) {
			return $this->outcome('', $correction, 'failed', $refusal);
		}

		// Probe-before-create idempotency (design.md D3): the SAME
		// (originalPeriod, employeeId, correctionRef) always resolves to the
		// SAME PayrollAdjustment.
		$existing = $this->findAdjustment(correction: $correction);
		$correction = $correction->withGross($this->grossToUse(correction: $correction, existing: $existing));
		$gross = $correction->correctedGrossMonthlySalary;
		if (($gross ?? 0.0) <= 0.0) {
			return $this->outcome($this->idOf($existing ?? []), $correction, 'corrected-gross-required', 'Een gecorrigeerd bruto maandsalaris (--gross) is verplicht bij de eerste berekening.');
		}

		$delta = $this->delta->compute($correction);
		if ($delta['status'] !== 'ok') {
			return $this->outcome($this->idOf($existing ?? []), $correction, $delta['status'], $delta['message']);
		}

		$resolvedSettlementPeriod = $this->runs->settlementPeriod($settlement['settlementPeriod'] ?? null);
		if ($resolvedSettlementPeriod === null) {
			return $this->outcome($this->idOf($existing ?? []), $correction, 'settlement-period-required', 'Kon geen concept-loonrun vinden om de correctie in te verwerken -- geef --settlement-period expliciet op.');
		}

		return $this->settleComputed(
			correction: $correction,
			input: ['existing' => $existing, 'delta' => $delta, 'settlementPeriod' => $resolvedSettlementPeriod, 'correctionType' => ($settlement['correctionType'] ?? null), 'apply' => (bool)($settlement['apply'] ?? false)]
		);
	}//end adjustFor()

	/**
	 * Settle a computed correction against its settlement period.
	 *
	 * @param RetroCorrection      $correction The trimmed correction.
	 * @param array<string, mixed> $input      The stored adjustment `existing` (null when new), the computed `delta`, the resolved `settlementPeriod`, the asked `correctionType` and `apply`.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private function settleComputed(RetroCorrection $correction, array $input): array {
		return $this->settle(
			correction: $correction,
			computed: [
				'existing' => $input['existing'],
				'delta' => $input['delta'],
				'settlementPeriod' => $input['settlementPeriod'],
				'settlementLine' => ($input['delta']['deltaEuros']['net'] < 0.0) ? 'terugvordering' : 'nabetaling',
				'correctionType' => $input['correctionType'] ?? ($input['existing']['correctionType'] ?? null),
				'apply' => $input['apply'],
			]
		);
	}//end settleComputed()

	/**
	 * Why a correction cannot be computed, or null when it can.
	 *
	 * @param RetroCorrection $correction The trimmed correction.
	 *
	 * @return string|null The refusal message.
	 */
	private function correctionRefusal(RetroCorrection $correction): ?string {
		if (self::isMonth(period: $correction->originalPeriod) === false) {
			return 'Ongeldige originele periode "' . $correction->originalPeriod . '" (verwacht JJJJ-MM).';
		}

		if ($correction->employeeId === '' || $correction->correctionRef === '') {
			return 'employeeId en correctionRef zijn verplicht.';
		}

		return null;
	}//end correctionRefusal()

	/**
	 * The corrected gross to compute on: the requested one, else the one the
	 * existing adjustment stored.
	 *
	 * @param RetroCorrection $correction The correction.
	 * @param array<string, mixed>|null $existing The PayrollAdjustment of the same key, or null.
	 *
	 * @return float|null
	 */
	private function grossToUse(RetroCorrection $correction, array|null $existing): float|null {
		$gross = $correction->correctedGrossMonthlySalary;
		if ($gross === null && $existing !== null && is_numeric($existing['correctedGrossMonthlySalary'] ?? null) === true) {
			$gross = (float)$existing['correctedGrossMonthlySalary'];
		}

		return $gross;
	}//end grossToUse()

	/**
	 * Store a computed correction, applied or as a draft, and report it.
	 *
	 * @param RetroCorrection $correction The trimmed correction with the gross it was computed on.
	 * @param array{existing: array<string, mixed>|null, delta: array<string, mixed>, settlementPeriod: string, settlementLine: string, correctionType: string|null, apply: bool} $computed The computed correction.
	 *
	 * @return array<string, mixed> Outcome (see adjustFor()).
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-005
	 */
	private function settle(RetroCorrection $correction, array $computed): array {
		$existing = $computed['existing'];
		$payload = $this->payload(correction: $correction, computed: $computed);
		if ($computed['apply'] === true) {
			$payload['status'] = 'applied';
			$payload['settlementPayrollRunId'] = $this->runs->runIdForPeriod($computed['settlementPeriod'], (string)($computed['delta']['administrationId'] ?? ''));
		}

		try {
			$saved = $this->toArray(
				$this->objectService()->saveObject(
					object: $payload,
					options: new ObjectSaveOptions(
						target: new ObjectFindTarget(register: $this->register(), schema: 'PayrollAdjustment'),
						uuid: $existing !== null ? ($this->idOf($existing) === '' ? null : $this->idOf($existing)) : null
					),
					_rbac: false,
					_multitenancy: false
				)
			);
		} catch (\Throwable $e) {
			$this->logger->error('RetroAdjustmentService: kon PayrollAdjustment niet opslaan: ' . $e->getMessage());
			return $this->outcome($this->idOf($existing ?? []), $correction, 'failed', 'Opslaan van de correctie is mislukt: ' . $e->getMessage());
		}

		return $this->settledOutcome(correction: $correction, computed: $computed, saved: $saved);
	}//end settle()

	/**
	 * The outcome of a stored correction, with its delta and settlement details.
	 *
	 * @param RetroCorrection $correction The trimmed correction.
	 * @param array{existing: array<string, mixed>|null, delta: array<string, mixed>, settlementPeriod: string, settlementLine: string, correctionType: string|null, apply: bool} $computed The computed correction.
	 * @param array<string, mixed> $saved The stored PayrollAdjustment.
	 *
	 * @return array<string, mixed> Outcome (see adjustFor()).
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-005
	 */
	private function settledOutcome(RetroCorrection $correction, array $computed, array $saved): array {
		$apply = $computed['apply'];
		$outcome = $this->outcome($this->idOf($saved), $correction, ($apply === true ? 'applied' : 'computed'), ($apply === true ? 'Correctie berekend en toegepast.' : 'Correctie berekend.'));
		$outcome['idempotent'] = ($computed['existing'] !== null);
		$outcome['delta'] = $computed['delta']['deltaEuros'];
		$outcome['engineVersion'] = $computed['delta']['engineVersion'];
		$outcome['settlementPeriod'] = $computed['settlementPeriod'];
		$outcome['settlementLine'] = $computed['settlementLine'];

		return $outcome;
	}//end settledOutcome()

	/**
	 * The PayrollAdjustment object of a computed correction, as a draft.
	 *
	 * @param RetroCorrection $correction The trimmed correction with the gross it was computed on.
	 * @param array{existing: array<string, mixed>|null, delta: array<string, mixed>, settlementPeriod: string, settlementLine: string, correctionType: string|null, apply: bool} $computed The computed correction.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-002
	 */
	private function payload(RetroCorrection $correction, array $computed): array {
		$existing = $computed['existing'];
		$delta = $computed['delta'];
		$deltaEuros = $delta['deltaEuros'];

		return [
			'employeeId' => $correction->employeeId,
			'originalPayrollRunId' => $delta['originalPayrollRunId'],
			'originalPayslipId' => $delta['originalPayslipId'],
			'originalPeriod' => $correction->originalPeriod,
			'correctionType' => $computed['correctionType'],
			'correctedGrossMonthlySalary' => $correction->correctedGrossMonthlySalary,
			'correctionRef' => $correction->correctionRef,
			...$this->engine->deltaColumns($deltaEuros),
			'engineVersion' => $delta['engineVersion'],
			'settlementPeriod' => $computed['settlementPeriod'],
			'settlementLine' => $computed['settlementLine'],
			'status' => ($existing['status'] ?? 'draft'),
			'settlementPayrollRunId' => ($existing['settlementPayrollRunId'] ?? null),
			'calculatedAt' => gmdate('Y-m-d\TH:i:s\Z'),
		];
	}//end payload()

	/**
	 * Recompute one existing PayrollAdjustment in place -- the guarded
	 * endpoint's "Herrekenen" entry point (design.md D8). Refuses when the
	 * adjustment is already `applied` (design.md D5/REQ-RETRO-007) -- the
	 * controller has already RBAC-resolved the adjustment; this re-fetches it
	 * unscoped, applies the applied-guard, and delegates to `adjustFor()`
	 * with its own stored fields (so the SAME object is updated, never
	 * duplicated).
	 *
	 * @param string $adjustmentId The PayrollAdjustment id.
	 *
	 * @return array<string, mixed> Outcome (see adjustFor()).
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-007
	 */
	public function recomputeAdjustment(string $adjustmentId): array {
		$adjustment = $this->findAdjustmentById($adjustmentId);
		if ($adjustment === null) {
			return $this->outcome($adjustmentId, new RetroCorrection('', '', ''), 'failed', 'Correctie niet gevonden.');
		}

		$correctedGross = ($adjustment['correctedGrossMonthlySalary'] ?? null);
		$correction = new RetroCorrection(
			originalPeriod: (string)($adjustment['originalPeriod'] ?? ''),
			employeeId: (string)($adjustment['employeeId'] ?? ''),
			correctionRef: (string)($adjustment['correctionRef'] ?? ''),
			correctedGrossMonthlySalary: (is_numeric($correctedGross) === true ? (float)$correctedGross : null)
		);
		if ((string)($adjustment['status'] ?? '') === 'applied') {
			return $this->outcome($adjustmentId, $correction, 'refused-applied', 'Correctie is al toegepast -- herrekenen is niet meer mogelijk.');
		}

		return $this->adjustFor($correction, ['correctionType' => (($adjustment['correctionType'] ?? null) !== null ? (string)$adjustment['correctionType'] : null), 'settlementPeriod' => (string)($adjustment['settlementPeriod'] ?? ''), 'apply' => false]);

	}//end recomputeAdjustment()

	/**
	 * The existing PayrollAdjustment for (originalPeriod, employeeId,
	 * correctionRef), or null -- the idempotency probe (design.md D3).
	 *
	 * @param RetroCorrection $correction The period, employee and reference.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findAdjustment(RetroCorrection $correction): array|null {
		foreach ($this->loadAll('PayrollAdjustment') as $adjustment) {
			if ((string)($adjustment['originalPeriod'] ?? '') === $correction->originalPeriod
				&& (string)($adjustment['employeeId'] ?? '') === $correction->employeeId
				&& (string)($adjustment['correctionRef'] ?? '') === $correction->correctionRef
			) {
				return $adjustment;
			}
		}

		return null;
	}//end findAdjustment()

	/**
	 * The PayrollAdjustment by id, unscoped -- `recomputeAdjustment()`'s
	 * entry resolve (the `PayrollRunService::recalculateRun()` precedent).
	 *
	 * @param string $adjustmentId The PayrollAdjustment id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findAdjustmentById(string $adjustmentId): ?array {
		foreach ($this->loadAll('PayrollAdjustment') as $adjustment) {
			if ($this->idOf($adjustment) === $adjustmentId) {
				return $adjustment;
			}
		}

		return null;
	}//end findAdjustmentById()

	/**
	 * Build the base outcome array.
	 *
	 * @param string $adjustmentId The PayrollAdjustment id ('' when unknown).
	 * @param RetroCorrection $correction The period, employee and reference.
	 * @param string $status Outcome status.
	 * @param string $message Human-readable outcome message.
	 *
	 * @return array<string, mixed>
	 */
	private function outcome(string $adjustmentId, RetroCorrection $correction, string $status, string $message): array {
		return [
			'adjustmentId' => ($adjustmentId === '' ? null : $adjustmentId),
			'originalPeriod' => $correction->originalPeriod,
			'employeeId' => $correction->employeeId,
			'correctionRef' => $correction->correctionRef,
			'status' => $status,
			'message' => $message,
			'idempotent' => false,
			'delta' => null,
			'engineVersion' => null,
			'settlementPeriod' => null,
			'settlementLine' => null,
		];

	}//end outcome()

	/**
	 * The object id of a row, falling back to `@self.id`.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private function idOf(array $row): string {
		return (string)($row['id'] ?? $row['@self']['id'] ?? '');
	}//end idOf()

	/**
	 * @return string The configured humaniq register slug.
	 */
	private function register(): string {
		return $this->settingsService->getRegisterSlug();
	}//end register()
	/**
	 * Whether a period id is a month. Read through PayPeriod; this path
	 * still converts by month, so four-weekly and weekly ids wait for the
	 * run's conversions to move to the period's share of the year.
	 *
	 * @param string $period The period id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-001
	 */
	private static function isMonth(string $period): bool {
		try {
			return PayPeriod::parse(id: $period)->tijdvak === PayPeriod::TIJDVAK_MAAND;
		} catch (\InvalidArgumentException) {
			return false;
		}
	}//end isMonth()

}//end class
