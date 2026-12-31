<?php

/**
 * Payroll Mutation Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The per-run payroll diff an accountant reviews before flipping a run from
 * `draft` to `approved` (design.md D1-D3): resolves two PayrollRuns
 * (`fromRunId`/`toRunId`, or auto-resolves the prior period when only
 * `toRunId` is given — D4), loads each run's `payrollRunId`-scoped Payslips
 * (the `RuleAuditService::auditPayrollRunScope` idiom), keys both sets by
 * `employeeId`, and classifies every employee entered/left/changed/unchanged
 * by set membership + headline-component equality. For shared employees it
 * computes exact per-component deltas on the four headline figures
 * (grossPay, nettoPay, loonheffing, employer cost =
 * werknemersverzekeringen + zvw) and rolls them into run-level totals
 * (grossDelta/netDelta/loonheffingDelta/employerCostDelta/
 * totalWageCostDelta + the four counts).
 *
 * Verified against HEAD 2026-07-14: Payslip's money fields
 * (grossPay/nettoPay/loonheffing/werknemersverzekeringen/zvw) are
 * euro-denominated `number`s with 2-decimal precision — `PayrollRunService`
 * writes them via its `euros()` helper (cents -> round(cents/100, 2)), NOT
 * literal integer-cents integers. To honour design.md D1's "integer cents,
 * no float accumulation, no rounding" contract against the REAL storage
 * format, every component is converted to integer cents at read time
 * (`round($euros * 100)`) before any classification or arithmetic, and
 * converted back to euros only at the boundary (persisted report fields /
 * occ table output) — the same cents<->euros boundary PayrollRunService
 * already draws, applied in reverse.
 *
 * This service is PURE and read-only over the register: it never
 * constructs `PayrollCalculator`, never reads a tax table, and never writes
 * a PayrollRun or Payslip — it only reads persisted payslips and subtracts,
 * so it cannot drift from the engine (design.md D3). The only write this
 * service ever performs is the idempotent upsert of ONE
 * `PayrollMutationReport`, keyed (fromRunId, toRunId) (design.md D7).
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
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-001
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-002
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-003
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-005
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-006
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\PayrollMutationServiceInterface;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Support\ResolvesObjectService;
use OCA\Humaniq\Support\LoadsAllRows;

/**
 * Pure run-to-run payroll diff service — reads persisted Payslips only.
 */
class PayrollMutationService implements PayrollMutationServiceInterface {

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
	 * @param SettingsService $settingsService Register slug source.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Compute the run-to-run diff (design.md D1-D5). Resolves `toRunId`
	 * (required), auto-resolves `fromRunId` when null (D4), refuses a
	 * cross-administration pair (D4), and takes the first-run path when no
	 * prior run exists (D5). Never persists — call `persist()` with the
	 * result to upsert the `PayrollMutationReport` (D7).
	 *
	 * @param string $toRunId The PayrollRun being reviewed.
	 * @param string|null $fromRunId The baseline PayrollRun, or null to auto-resolve the prior period.
	 *
	 * @return array<string, mixed> Outcome: {status, message, report} — `report` is the full diff payload (see buildReport()), null on failure/refusal.
	 *
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-001
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-006
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-007
	 */
	#[Override]
	public function diff(string $toRunId, ?string $fromRunId = null): array {
		$toRunId = trim($toRunId);
		if ($toRunId === '') {
			return $this->outcome('failed', 'toRunId is verplicht.');
		}

		$runsById = $this->runsById();
		$toRun = ($runsById[$toRunId] ?? null);
		if ($toRun === null) {
			return $this->outcome('failed', 'Loonrun "' . $toRunId . '" niet gevonden.');
		}

		return $this->diffFrom(to: ['run' => $toRun, 'id' => $toRunId, 'runsById' => $runsById], fromRunId: trim((string)$fromRunId));
	}//end diff()

	/**
	 * Diff the target run against the given earlier run, or, when none is
	 * given, against the closest earlier period of the same administration (D4).
	 *
	 * @param array<string, mixed> $to        {run, id, runsById}.
	 * @param string               $fromRunId The earlier run, '' to resolve it.
	 *
	 * @return array<string, mixed>
	 */
	private function diffFrom(array $to, string $fromRunId): array {
		if ($fromRunId === '') {
			// None found => first-run path (D5).
			$fromRun = $this->resolvePriorRun($to['run'], $to['runsById']);
			return $this->diffResolvedRuns($fromRun, ($fromRun === null ? null : $this->idOf($fromRun)), $to['run'], $to['id']);
		}

		$fromRun = ($to['runsById'][$fromRunId] ?? null);
		if ($fromRun === null) {
			return $this->outcome('failed', 'Loonrun "' . $fromRunId . '" niet gevonden.');
		}

		return $this->diffResolvedRuns($fromRun, $fromRunId, $to['run'], $to['id']);
	}//end diffFrom()

	/**
	 * Diff two already-resolved runs (design.md D4/D5).
	 *
	 * Extracted from {@see self::diff()} so the two ways of arriving at a
	 * baseline run — explicit id or auto-resolved prior period — share one
	 * tail instead of being joined by an else branch. `$fromRun` is null on
	 * the first-run path (D5), which `buildReport()` handles.
	 *
	 * @param array<string, mixed>|null $fromRun The baseline run, or null on the first-run path.
	 * @param string|null $fromRunId The baseline run id, or null on the first-run path.
	 * @param array<string, mixed> $toRun The run being reviewed.
	 * @param string $toRunId The reviewed run's id.
	 *
	 * @return array<string, mixed> Outcome: {status, message, report}.
	 *
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-006
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-007
	 */
	private function diffResolvedRuns(?array $fromRun, ?string $fromRunId, array $toRun, string $toRunId): array {
		if ($fromRun !== null
			&& (string)($fromRun['administrationId'] ?? '') !== (string)($toRun['administrationId'] ?? '')
		) {
			// D4 — a cross-administration comparison is meaningless; refuse
			// rather than silently diff.
			return $this->outcome('failed', 'Loonrun "' . $fromRunId . '" en "' . $toRunId . '" horen bij verschillende administraties — vergelijking geweigerd.');
		}

		$report = $this->buildReport($fromRun, $toRun);

		return $this->outcome('ok', 'Mutatierapport berekend.', $report);
	}//end diffResolvedRuns()

	/**
	 * Persist a diff() report as an idempotent `PayrollMutationReport`,
	 * probed by (fromRunId, toRunId) and upserted in place (design.md D7).
	 *
	 * @param array<string, mixed> $report The `report` payload from `diff()`'s outcome.
	 *
	 * @return array<string, mixed> Outcome: {status, message, reportId}.
	 *
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-005
	 */
	#[Override]
	public function persist(array $report): array {
		$fromRunId = ($report['fromRunId'] ?? null);
		$toRunId = (string)($report['toRunId'] ?? '');

		$existing = $this->findExistingReport($fromRunId === null ? null : (string)$fromRunId, $toRunId);

		try {
			$saved = $this->saveReport(report: $report, existing: $existing);
		} catch (\Throwable $e) {
			$this->logger->error('PayrollMutationService: kon PayrollMutationReport niet opslaan: ' . $e->getMessage());
			return ['status' => 'failed', 'message' => 'Opslaan van het mutatierapport is mislukt: ' . $e->getMessage(), 'reportId' => null];
		}

		return ['status' => 'ok', 'message' => 'Mutatierapport opgeslagen.', 'reportId' => $this->idOf($saved)];
	}//end persist()

	/**
	 * Save a diff() report stamped with its generation time, updating the existing report in place.
	 *
	 * @param array<string, mixed> $report The `report` payload from `diff()`'s outcome.
	 * @param array<string, mixed>|null $existing The report already stored for the run pair, or null.
	 *
	 * @return array<string, mixed> The saved report.
	 *
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-005
	 */
	private function saveReport(array $report, ?array $existing): array {
		return $this->toArray(
			$this->objectService()->saveObject(
				object: array_merge($report, ['generatedAt' => gmdate('Y-m-d\TH:i:s\Z')]),
				options: $this->reportSaveOptions(existing: $existing),
				_rbac: false,
				_multitenancy: false
			)
		);
	}//end saveReport()

	/**
	 * The save options for a mutation report: update the existing one in place, else create.
	 *
	 * @param array<string, mixed>|null $existing The report already stored for the run pair, or null.
	 *
	 * @return ObjectSaveOptions The options.
	 *
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-005
	 */
	private function reportSaveOptions(?array $existing): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $this->register(), schema: 'PayrollMutationReport'),
			uuid: $existing === null ? null : $this->idOf($existing)
		);
	}//end reportSaveOptions()

	/**
	 * Build the full diff payload for one (from, to) run pair. `$fromRun`
	 * null is the first-run path (design.md D5): every `to` employee is
	 * `entered` with `before = 0`, and the run-level deltas equal the `to`
	 * run's own totals.
	 *
	 * @param array<string, mixed>|null $fromRun The baseline PayrollRun, or null (first run).
	 * @param array<string, mixed> $toRun The reviewed PayrollRun.
	 *
	 * @return array<string, mixed> {fromRunId, toRunId, fromPeriod, toPeriod, administrationId, enteredCount, leftCount, changedCount, unchangedCount, grossDelta, netDelta, loonheffingDelta, employerCostDelta, totalWageCostDelta, lines}.
	 *
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-001
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-002
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-003
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-007
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PayrollMutationTally::summarise is the named constructor of a pure calculator over the two runs' cents; it holds no state between calls.
	 */
	private function buildReport(?array $fromRun, array $toRun): array {
		$toRunId = $this->idOf($toRun);
		$fromRunId = ($fromRun === null ? null : $this->idOf($fromRun));

		$fromByEmployee = ($fromRun === null ? [] : $this->payslipCentsByEmployee($fromRunId));
		$toByEmployee = $this->payslipCentsByEmployee($toRunId);

		$report = [
			'fromRunId' => $fromRunId,
			'toRunId' => $toRunId,
			'fromPeriod' => ($fromRun === null ? null : (string)($fromRun['period'] ?? '')),
			'toPeriod' => (string)($toRun['period'] ?? ''),
			'administrationId' => (string)($toRun['administrationId'] ?? ''),
		] + PayrollMutationTally::summarise($fromByEmployee, $toByEmployee);

		return $this->withCauses(report: $report, runIds: [(string)($fromRunId ?? ''), $toRunId]);
	}//end buildReport()

	/**
	 * Add, to each changed employee's line, the payslip lines that differ
	 * between the two runs (payroll-mutation-lineage D5). An employee whose
	 * payslips have no lines gets `causes: null`: the causes are unknown.
	 *
	 * @param array<string, mixed> $report The report with its `lines`.
	 * @param array<int, string>   $runIds The baseline run ('' for none), then the reviewed run.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-24-payroll-mutation-lineage/tasks.md#task-2.5
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PayslipLineCauses::between is a pure, stateless comparison of two payslips' lines.
	 */
	private function withCauses(array $report, array $runIds): array {
		$changed = array_filter((array)($report['lines'] ?? []), static fn (array $line): bool => ($line['classification'] ?? '') === 'changed');
		if ($changed === []) {
			return $report;
		}

		$fromSlips   = $this->payslipIdsByEmployee($runIds[0]);
		$toSlips     = $this->payslipIdsByEmployee($runIds[1]);
		$linesBySlip = $this->payslipLinesBySlip();
		foreach (array_keys($changed) as $index) {
			$employeeId = (string)$report['lines'][$index]['employeeId'];
			$report['lines'][$index]['causes'] = PayslipLineCauses::between(
				fromLines: ($linesBySlip[($fromSlips[$employeeId] ?? '')] ?? []),
				toLines: ($linesBySlip[($toSlips[$employeeId] ?? '')] ?? [])
			);
		}

		return $report;
	}//end withCauses()

	/**
	 * Every PayslipLine of the register, grouped by payslip id.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 *
	 * @spec openspec/changes/archive/2026-11-24-payroll-mutation-lineage/tasks.md#task-2.5
	 */
	private function payslipLinesBySlip(): array {
		$linesBySlip = [];
		foreach ($this->loadAll('PayslipLine') as $line) {
			$linesBySlip[(string)($line['payslipId'] ?? '')][] = $line;
		}

		return $linesBySlip;
	}//end payslipLinesBySlip()

	/**
	 * This run's payslip ids, keyed by employeeId.
	 *
	 * @param string $runId The PayrollRun id.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/archive/2026-11-24-payroll-mutation-lineage/design.md
	 */
	private function payslipIdsByEmployee(string $runId): array {
		$out = [];
		if ($runId === '') {
			return $out;
		}

		foreach ($this->loadAll('Payslip') as $payslip) {
			$employeeId = (string)($payslip['employeeId'] ?? '');
			if ((string)($payslip['payrollRunId'] ?? '') === $runId && $employeeId !== '') {
				$out[$employeeId] = $this->idOf($payslip);
			}
		}

		return $out;
	}//end payslipIdsByEmployee()

	/**
	 * D4 — the PayrollRun of the SAME administration whose `period` is the
	 * closest one strictly before `$toRun`'s period (string compare on the
	 * seeded YYYY-MM convention), or null when none exists (the first-run
	 * path, D5).
	 *
	 * @param array<string, mixed> $toRun The reviewed PayrollRun.
	 * @param array<string, array<string, mixed>> $runsById All PayrollRuns, by id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-006
	 */
	private function resolvePriorRun(array $toRun, array $runsById): ?array {
		$periods = self::earlierPeriods($this->otherRunsOfAdministration($toRun, $runsById), (string)($toRun['period'] ?? ''));
		if ($periods === []) {
			return null;
		}

		// Latest period first; the sort is stable, so on a tie the run met
		// first wins.
		arsort($periods);

		return $runsById[array_key_first($periods)];
	}//end resolvePriorRun()

	/**
	 * The other PayrollRuns of `$toRun`'s administration, by id.
	 *
	 * @param array<string, mixed> $toRun The reviewed PayrollRun.
	 * @param array<string, array<string, mixed>> $runsById All PayrollRuns, by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function otherRunsOfAdministration(array $toRun, array $runsById): array {
		$administrationId = (string)($toRun['administrationId'] ?? '');
		$toRunId = $this->idOf($toRun);

		$runs = [];
		foreach ($runsById as $candidateId => $candidate) {
			if ($candidateId === $toRunId || (string)($candidate['administrationId'] ?? '') !== $administrationId) {
				continue;
			}

			$runs[$candidateId] = $candidate;
		}

		return $runs;
	}//end otherRunsOfAdministration()

	/**
	 * The periods of the runs whose period is set and strictly before
	 * `$toPeriod` (string compare on the seeded YYYY-MM convention), by id.
	 *
	 * @param array<string, array<string, mixed>> $runs Candidate PayrollRuns, by id.
	 * @param string $toPeriod The reviewed run's period.
	 *
	 * @return array<string, string>
	 */
	private static function earlierPeriods(array $runs, string $toPeriod): array {
		$periods = [];
		foreach ($runs as $candidateId => $candidate) {
			$period = (string)($candidate['period'] ?? '');
			if ($period !== '' && $period < $toPeriod) {
				$periods[$candidateId] = $period;
			}
		}

		return $periods;
	}//end earlierPeriods()

	/**
	 * This run's payslips (`payrollRunId === $runId`), keyed by employeeId,
	 * each component pre-converted to integer cents (see the class docblock
	 * on the euros<->cents boundary). Employer cost is
	 * `werknemersverzekeringen + zvw`, already summed in cents.
	 *
	 * @param string $runId The PayrollRun id.
	 *
	 * @return array<string, array<string, int>>
	 *
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-002
	 */
	private function payslipCentsByEmployee(string $runId): array {
		$out = [];
		if ($runId === '') {
			return $out;
		}

		foreach ($this->loadAll('Payslip') as $payslip) {
			if ((string)($payslip['payrollRunId'] ?? '') !== $runId) {
				continue;
			}

			$employeeId = (string)($payslip['employeeId'] ?? '');
			if ($employeeId === '') {
				continue;
			}

			$werknemersverzekeringenCents = $this->cents($payslip['werknemersverzekeringen'] ?? 0);
			$zvwCents = $this->cents($payslip['zvw'] ?? 0);

			$out[$employeeId] = [
				'grossPay' => $this->cents($payslip['grossPay'] ?? 0),
				'nettoPay' => $this->cents($payslip['nettoPay'] ?? 0),
				'loonheffing' => $this->cents($payslip['loonheffing'] ?? 0),
				'employerCost' => ($werknemersverzekeringenCents + $zvwCents),
			];
		}

		return $out;
	}//end payslipCentsByEmployee()

	/**
	 * The `PayrollMutationReport` with the same (fromRunId, toRunId), or
	 * null — the idempotency probe (design.md D7).
	 *
	 * @param string|null $fromRunId The baseline PayrollRun id, or null (first-run reports key on (null, toRunId)).
	 * @param string $toRunId The reviewed PayrollRun id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-005
	 */
	private function findExistingReport(string|null $fromRunId, string $toRunId): array|null {
		foreach ($this->loadAll('PayrollMutationReport') as $candidate) {
			$candidateFrom = self::blankToNull($candidate['fromRunId'] ?? null);

			if ($candidateFrom === $fromRunId && (string)($candidate['toRunId'] ?? '') === $toRunId) {
				return $candidate;
			}
		}

		return null;
	}//end findExistingReport()

	/**
	 * A run id as a string, null when it is null or empty.
	 *
	 * @param mixed $value The raw run id.
	 *
	 * @return string|null
	 */
	private static function blankToNull(mixed $value): ?string {
		return ($value === null || $value === '') ? null : (string)$value;
	}//end blankToNull()

	/**
	 * All PayrollRuns, keyed by id — the `RuleAuditService::buildPayrollContext`
	 * `runsById` idiom (design.md Context).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function runsById(): array {
		$out = [];
		foreach ($this->loadAll('PayrollRun') as $run) {
			$id = $this->idOf($run);
			if ($id !== '') {
				$out[$id] = $run;
			}
		}

		return $out;
	}//end runsById()

	/**
	 * Build the base outcome array.
	 *
	 * @param string $status Outcome status (ok/failed).
	 * @param string $message Human-readable outcome message.
	 * @param array<string, mixed>|null $report The diff payload, when successful.
	 *
	 * @return array<string, mixed>
	 */
	private function outcome(string $status, string $message, ?array $report = null): array {
		return ['status' => $status, 'message' => $message, 'report' => $report];
	}//end outcome()

	/**
	 * Convert a euro-denominated field value to integer cents
	 * (`round($euros * 100)`) — the read-time boundary (class docblock).
	 *
	 * @param mixed $euros The raw field value.
	 *
	 * @return int
	 */
	private function cents(mixed $euros): int {
		return (int)round(((float)$euros) * 100);
	}//end cents()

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
}//end class
