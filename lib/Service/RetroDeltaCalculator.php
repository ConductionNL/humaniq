<?php

/**
 * Retro Delta Calculator
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Recomputes a sealed prior-period payslip with the corrected gross and
 * reports the cents-exact difference, read only (retro-adjustments design.md
 * D1/D2/D5). `RetroAdjustmentService` stores and settles what this returns.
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
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Payroll\CalculationInput;
use OCA\Humaniq\Payroll\CalculationResult;
use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Support\ChecksPeriodCoverage;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\Humaniq\Support\LoadsAllRows;
use OCA\Humaniq\Support\ReadsEmployeeKeys;
use OCA\Humaniq\Support\ResolvesObjectService;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Recomputes a sealed payslip with a corrected gross and diffs it.
 *
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
 */
class RetroDeltaCalculator {

	use ConvertsRowsToArrays;
	use ResolvesObjectService;
	use LoadsAllRows;
	use ChecksPeriodCoverage;
	use ReadsEmployeeKeys;

	/**
	 * Max objects loaded per type.
	 *
	 * @var int
	 */
	private const LIMIT = 10000;

	/**
	 * The delta figures: report key => the Payslip field (the engine result
	 * carries the same name with a `Cents` suffix).
	 *
	 * @var array<string, string>
	 */
	private const DELTA_FIELDS = [
		'gross'                   => 'grossPay',
		'loonheffing'             => 'loonheffing',
		'net'                     => 'nettoPay',
		'werknemersverzekeringen' => 'werknemersverzekeringen',
		'zvw'                     => 'zvw',
		'volksverzekeringen'      => 'volksverzekeringen',
		'vakantiegeldReserved'    => 'vakantiegeldReserved',
	];

	/**
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param SettingsService $settingsService Register slug.
	 * @param EmployerPremiumSettings $premiums The employer's Aof tariff and Whk percentage.
	 * @param PayrollCalculator $calculator The pure gross-to-net calculator (reused, never modified).
	 * @param RetroEngineInputs $engine Builds the tables, the engine input and the Awf tariff.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly EmployerPremiumSettings $premiums,
		private readonly PayrollCalculator $calculator,
		private readonly RetroEngineInputs $engine,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The delta-computation core, shared by `adjustFor()` and
	 * `recomputeAdjustment()` (design.md D1/D2): resolves the sealed original
	 * Payslip and its PayrollRun (READ ONLY -- never written), refuses a
	 * still-draft original (D5), recomputes with the corrected gross against
	 * the ORIGINAL period's tax year (D2), and diffs recomputed - stored into
	 * cents-exact euro deltas.
	 *
	 * @param RetroCorrection $correction The trimmed correction, carrying its corrected gross (euro).
	 *
	 * @return array<string, mixed> {status, message, deltaEuros, engineVersion, originalPayrollRunId, originalPayslipId, administrationId}.
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-002
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-005
	 */
	public function compute(RetroCorrection $correction): array {
		$context = [
			'period' => $correction->originalPeriod,
			'employeeId' => $correction->employeeId,
			'gross' => (float)$correction->correctedGrossMonthlySalary,
		];
		$steps = [$this->withPayslip(...), $this->withRun(...), $this->withTables(...), $this->withEmployee(...), $this->withContract(...)];
		foreach ($steps as $step) {
			$context = $step($context);
			if (isset($context['status']) === true) {
				return $context;
			}
		}

		return $this->deltaOutcome($context);
	}//end compute()

	/**
	 * Step: the sealed original Payslip and its run id.
	 *
	 * @param array<string, mixed> $context The delta context.
	 *
	 * @return array<string, mixed> The context, or a {status, message} refusal.
	 */
	private function withPayslip(array $context): array {
		$payslip = $this->resolveOriginalPayslip($context['period'], $context['employeeId']);
		if ($payslip === null) {
			return ['status' => 'failed', 'message' => 'Geen gesealde loonstrook gevonden voor deze medewerker/periode.'];
		}

		$context['payslip'] = $payslip;
		$context['runId'] = trim((string)($payslip['payrollRunId'] ?? ''));
		return $context;
	}//end withPayslip()

	/**
	 * Step: the original PayrollRun, refused while it is still a draft (D5).
	 *
	 * @param array<string, mixed> $context The delta context.
	 *
	 * @return array<string, mixed> The context, or a {status, message} refusal.
	 */
	private function withRun(array $context): array {
		$run = ($context['runId'] === '' ? null : $this->findRunById($context['runId']));
		if ($run === null) {
			return ['status' => 'failed', 'message' => 'De loonrun van de originele loonstrook kon niet worden gevonden.'];
		}

		if ((string)($run['status'] ?? '') === 'draft') {
			return ['status' => 'refused-original-draft', 'message' => 'De originele loonrun heeft nog status "draft" -- herbereken deze direct via humaniq:payroll:run --recalculate.'];
		}

		$context['run'] = $run;
		return $context;
	}//end withRun()

	/**
	 * Step: the tax tables of the ORIGINAL period's year (D2).
	 *
	 * @param array<string, mixed> $context The delta context.
	 *
	 * @return array<string, mixed> The context, or a {status, message} refusal.
	 */
	private function withTables(array $context): array {
		$tableId = 'nl-' . substr($context['period'], 0, 4);
		try {
			$context['tables'] = $this->engine->taxTables($tableId);
		} catch (\Throwable $e) {
			return [
				'status' => 'historical-tables-missing',
				'message' => 'historical-tables-missing: herrekenen van ' . $context['period'] . ' vereist ' . $tableId . '.json -- same-tax-year MVP, multi-jaar is een vervolgwijziging (retro-multi-year-tables).',
			];
		}

		return $context;
	}//end withTables()

	/**
	 * Step: the Employee and its NL tax table colour.
	 *
	 * @param array<string, mixed> $context The delta context.
	 *
	 * @return array<string, mixed> The context, or a {status, message} refusal.
	 */
	private function withEmployee(array $context): array {
		$employee = $this->findEmployeeById($context['employeeId']);
		if ($employee === null) {
			return ['status' => 'failed', 'message' => 'Medewerker niet gevonden.'];
		}

		$context['taxTableColor'] = trim((string)($employee['taxTableColor'] ?? ''));
		if (in_array($context['taxTableColor'], ['wit', 'groen'], true) === false) {
			return ['status' => 'failed', 'message' => 'Medewerker heeft geen geldige NL tabelkleur (wit/groen).'];
		}

		$context['employee'] = $employee;
		return $context;
	}//end withEmployee()

	/**
	 * Step: the contract that covers the original period.
	 *
	 * @param array<string, mixed> $context The delta context.
	 *
	 * @return array<string, mixed> The context, or a {status, message} refusal.
	 */
	private function withContract(array $context): array {
		$context['contract'] = $this->coveringContract($context['employee'], $context['period']);
		if ($context['contract'] === null) {
			return ['status' => 'failed', 'message' => 'Geen contract gevonden dat de originele periode dekt.'];
		}

		return $context;
	}//end withContract()

	/**
	 * Recompute with the corrected gross and report the delta.
	 *
	 * @param array<string, mixed> $context The complete delta context.
	 *
	 * @return array<string, mixed> The ok outcome.
	 */
	private function deltaOutcome(array $context): array {
		$result = $this->calculator->calculate($this->calculationInput($context), $context['tables']);
		return [
			'status' => 'ok',
			'message' => '',
			'deltaEuros' => $this->deltaEuros(payslip: $context['payslip'], result: $result),
			'engineVersion' => $context['tables']->documentId(),
			'originalPayrollRunId' => $context['runId'],
			'originalPayslipId' => $this->idOf($context['payslip']),
			'administrationId' => (string)($context['run']['administrationId'] ?? ''),
		];
	}//end deltaOutcome()

	/**
	 * The engine input for the recomputation of the original period.
	 *
	 * @param array<string, mixed> $context The complete delta context.
	 *
	 * @return CalculationInput
	 */
	private function calculationInput(array $context): CalculationInput {
		$employee = $context['employee'];
		return $this->engine->calculationInput([
			'grossMonthlySalaryCents' => (int)round($context['gross'] * 100),
			'taxTableColor' => $context['taxTableColor'],
			'loonheffingskortingToegepast' => (($employee['loonheffingskortingToegepast'] ?? true) === true),
			'dateOfBirth' => (($employee['dateOfBirth'] ?? null) !== null ? (string)$employee['dateOfBirth'] : null),
			'period' => $context['period'],
			'awfTariff' => $this->awfTariffFor($context['contract'], $employee, $context['payslip'], $context['period']),
			'aofTariff' => $this->premiums->getPayrollAofTariff(),
			'whkPercentage' => $this->premiums->getPayrollWhkPercentage($context['tables']->werknemersverzekeringen()['whkDefault']),
		]);
	}//end calculationInput()

	/**
	 * Recomputed minus stored, per figure, in cents-exact euros.
	 *
	 * @param array<string, mixed> $payslip The stored original Payslip.
	 * @param CalculationResult    $result  The recomputation.
	 *
	 * @return array<string, float>
	 */
	private function deltaEuros(array $payslip, CalculationResult $result): array {
		$deltaEuros = [];
		foreach (self::DELTA_FIELDS as $key => $field) {
			$recomputed = (int)$result->{$field . 'Cents'};
			$deltaEuros[$key] = $this->euros($recomputed - $this->centsOf($payslip, $field));
		}

		return $deltaEuros;
	}//end deltaEuros()

	/**
	 * The stored, sealed engine Payslip for (originalPeriod, employeeId) --
	 * READ ONLY (design.md D1). Only engine-produced payslips (non-null
	 * `payrollRunId`) are resolved -- hand-entered payslips carry no
	 * traceable run to check for sealing.
	 *
	 * @param string $originalPeriod Wage period, `YYYY-MM`.
	 * @param string $employeeId The Employee id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function resolveOriginalPayslip(string $originalPeriod, string $employeeId): array|null {
		foreach ($this->loadAll('Payslip') as $payslip) {
			if ((string)($payslip['period'] ?? '') !== $originalPeriod) {
				continue;
			}

			if ((string)($payslip['employeeId'] ?? '') !== $employeeId) {
				continue;
			}

			if (trim((string)($payslip['payrollRunId'] ?? '')) === '') {
				continue;
			}

			return $payslip;
		}

		return null;
	}//end resolveOriginalPayslip()

	/**
	 * The PayrollRun by id, unscoped (design.md D5's draft-status probe).
	 *
	 * @param string $runId The PayrollRun id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findRunById(string $runId): ?array {
		foreach ($this->loadAll('PayrollRun') as $run) {
			if ($this->idOf($run) === $runId) {
				return $run;
			}
		}

		return null;
	}//end findRunById()

	/**
	 * The Employee by id.
	 *
	 * @param string $employeeId The Employee id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findEmployeeById(string $employeeId): ?array {
		foreach ($this->loadAll('Employee') as $employee) {
			if ($this->idOf($employee) === $employeeId) {
				return $employee;
			}
		}

		return null;
	}//end findEmployeeById()

	/**
	 * The employee's contract covering the original period (the
	 * PayrollRunService id/slug/employeeNumber resolution precedent).
	 *
	 * @param array<string, mixed> $employee The Employee.
	 * @param string $originalPeriod Wage period, `YYYY-MM`.
	 *
	 * @return array<string, mixed>|null
	 */
	private function coveringContract(array $employee, string $originalPeriod): ?array {
		$keys = $this->employeeKeys($employee);

		foreach ($this->loadAll('EmploymentContract') as $contract) {
			$key = trim((string)($contract['employeeId'] ?? ''));
			if (in_array($key, $keys, true) === false) {
				continue;
			}

			if ($this->coversPeriod((string)($contract['startDate'] ?? ''), (string)($contract['endDate'] ?? ''), $originalPeriod) === true) {
				return $contract;
			}
		}

		return null;
	}//end coveringContract()

	/**
	 * The Awf tariff of the corrected period: what the run charged when the
	 * original payslip says so, otherwise the shared resolution (contract,
	 * BBL, young part-timer with the payslip's paid hours) the run uses
	 * (filings-premium-differentiation D1).
	 *
	 * @param array<string, mixed> $contract       The covering EmploymentContract.
	 * @param array<string, mixed> $employee       The Employee.
	 * @param array<string, mixed> $payslip        The sealed original payslip.
	 * @param string               $originalPeriod The corrected period.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-101
	 */
	private function awfTariffFor(array $contract, array $employee, array $payslip, string $originalPeriod): string {
		$stamped = (string)($payslip['awfTariff'] ?? '');
		if (in_array($stamped, ['low', 'high'], true) === true) {
			return $stamped;
		}

		$paidHours = (is_numeric($payslip['hoursWorked'] ?? null) === true ? ((float)$payslip['hoursWorked'] + (float)($payslip['overtimeHours'] ?? 0.0)) : null);
		$dateOfBirth = (($employee['dateOfBirth'] ?? null) !== null ? (string)$employee['dateOfBirth'] : null);
		return $this->engine->awfTariff($contract, ['dateOfBirth' => $dateOfBirth, 'period' => $originalPeriod, 'paidHours' => $paidHours]);
	}//end awfTariffFor()

	/**
	 * Cents of a stored euro figure.
	 *
	 * @param array<string, mixed> $row The stored row.
	 * @param string               $key The figure's field.
	 *
	 * @return int
	 */
	private function centsOf(array $row, string $key): int {
		$value = ($row[$key] ?? null);
		return is_numeric($value) === true ? (int)round(((float)$value) * 100) : 0;
	}//end centsOf()

	/**
	 * Euros of a cents figure.
	 *
	 * @param int $cents The cents.
	 *
	 * @return float
	 */
	private function euros(int $cents): float {
		return round(($cents / 100), 2);
	}//end euros()

	/**
	 * The id of a stored row.
	 *
	 * @param array<string, mixed> $row The stored row.
	 *
	 * @return string
	 */
	private function idOf(array $row): string {
		return (string)($row['id'] ?? $row['@self']['id'] ?? '');
	}//end idOf()

	/**
	 * The register slug.
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) Called from LoadsAllRows::loadAll().
	 *
	 * @return string
	 */
	private function register(): string {
		return $this->settingsService->getRegisterSlug();
	}//end register()

}//end class
