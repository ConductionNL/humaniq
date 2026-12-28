<?php

/**
 * Analytics Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Backs the Dashboard's three `endpointSource` trend widgets' metrics
 * (`absence-rate` / `payroll-cost` / `approval-lead-time`,
 * humaniq-dashboard-steering-indicators): every method here is called ONLY
 * after `AnalyticsController` has resolved and authorized the caller's
 * active administration (REQ-DSI-005) — this class trusts the
 * `$administrationId` it is given and never resolves one of its own. The
 * Obligations list is a DIFFERENT job (a cross-schema merge, not a
 * time-bucketed metric) and lives in {@see ObligationsService} — the
 * `AbsenceProgression`/`AssetDialectMapper` split precedent, applied here
 * because one class doing both tripped phpmd's class-complexity threshold.
 *
 * THE TWO REFUSALS THIS CLASS CARRIES FORWARD
 * --------------------------------------------
 * 1. **A period bucket with no underlying data returns `null`, never `0`**
 *    (REQ-DSI-004/006/007) — the `AbsenceRateService::percentage` precedent,
 *    applied to every trend this class computes, not only the one it wraps.
 *    A `€0` payroll-cost bucket or a `0`-day lead time both read as "a
 *    measurement that ran and found nothing to report", which is not the
 *    same claim as "no PayrollRun/approval exists for this period" — so an
 *    empty bucket is tracked as absent, not summed to zero.
 * 2. **Approval lead time is a median + p90, never a mean** (REQ-DSI-007,
 *    orchestrator-revised 2026-08-19). The durations are already an array
 *    in PHP by the time this class touches them, so a percentile is a sort
 *    and an index — the "no MEDIAN aggregation metric" constraint that
 *    justifies a mean only binds OpenRegister's own `dataSource` aggregation
 *    path, which this `endpointSource`-bound metric does not use.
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
 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use InvalidArgumentException;
use OCA\Humaniq\Kernel\Contracts\AnalyticsServiceInterface;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Support\KeepsReadableRows;
use OCA\Humaniq\Support\ResolvesObjectServiceWithReload;

/**
 * Server-side aggregation for the Dashboard's guarded trend endpoint.
 *
 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
 */
class AnalyticsService implements AnalyticsServiceInterface {

	use KeepsReadableRows;
	use ResolvesObjectServiceWithReload;

	/**
	 * Trend metric identifiers `GET /api/analytics/trends?metric=` accepts.
	 *
	 * @var array<int, string>
	 */
	public const ALLOWED_TREND_METRICS = [
		'absence-rate',
		'payroll-cost',
		'approval-lead-time',
		'billable-ratio',
		'headcount',
		'absence-frequency',
	];

	/**
	 * The schemas each metric reads (department-figures: loaded once, then
	 * restricted per period to a unit's people).
	 *
	 * @var array<string, array<int, string>>
	 */
	private const METRIC_SCHEMAS = [
		'absence-rate' => ['SickLeaveCase', 'EmploymentContract'],
		'absence-frequency' => ['SickLeaveCase', 'EmploymentContract'],
		'payroll-cost' => ['PayrollRun'],
		'approval-lead-time' => self::APPROVAL_LEAD_TIME_SCHEMAS,
		'billable-ratio' => ['Timesheet'],
		'headcount' => ['Employee'],
	];

	/**
	 * `PayrollRun.status` values whose totals are finalised and therefore
	 * countable (REQ-DSI-006) — `draft` is deliberately excluded.
	 *
	 * @var array<int, string>
	 */
	private const PAYROLL_FINALISED_STATUSES = ['approved', 'posted', 'paid'];

	/**
	 * Schemas whose `(submittedAt, approvedAt)` pair feeds the pooled
	 * approval-lead-time population (REQ-DSI-007).
	 *
	 * @var array<int, string>
	 */
	private const APPROVAL_LEAD_TIME_SCHEMAS = ['Timesheet', 'Expense', 'LeaveRequest'];

	/**
	 * Max objects loaded per schema — the `RuleAuditService::loadAll()` /
	 * `AdministrationService::loadAll()` `findAll(['limit' => N])`-then-
	 * filter-in-PHP convention.
	 *
	 * @var int
	 */
	private const LOAD_LIMIT = 10000;

	/**
	 * @param ContainerInterface $container DI container for the ObjectService resolve.
	 * @param SettingsService $settingsService The register-slug source.
	 * @param LoggerInterface $logger Logger.
	 * @param AnalyticsCalculators $calculators The absence rate, percentile, per-unit series, month windows and employee timeline.
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly AnalyticsCalculators $calculators,
	) {

	}//end __construct()

	/**
	 * Time-series data for the Dashboard's three `endpointSource` trend
	 * charts.
	 *
	 * @param string $metric One of ALLOWED_TREND_METRICS.
	 * @param string $period One of TrendPeriods::PERIOD_MONTHS' keys.
	 * @param string $administrationId The caller's ALREADY-AUTHORIZED active administration (REQ-DSI-005) — never resolved here.
	 * @param array{id: string, minimumMembers: int}|null $unit department-figures: restrict to the people placed in this unit and its children, and withhold a period with fewer people than minimumMembers (0 for none); null or an empty id for the whole administration.
	 *
	 * @return array{metric: string, period: string, series: array<int, array<string, mixed>>}
	 *
	 * @throws InvalidArgumentException When metric or period is not recognised.
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-004
	 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-006
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-007
	 */
	#[Override]
	public function getTrends(
		string $metric,
		string $period,
		string $administrationId,
		array|null $unit=null,
	): array {
		$this->assertTrendMetric(metric: $metric);
		$periodKeys = $this->calculators->periods->keys($period);
		$rows = $this->rowsForMetric(metric: $metric, administrationId: $administrationId);

		$whole = ($unit === null || $unit['id'] === '');
		$series = $whole === true
			? $this->seriesFor($metric, $periodKeys, $rows, null)
			: $this->unitSeries(unit: $unit, metric: $metric, administrationId: $administrationId, periodKeys: $periodKeys, rows: $rows);

		return ['metric' => $metric, 'period' => $period, 'series' => $series];
	}//end getTrends()

	/**
	 * Refuse a metric the trend charts do not offer.
	 *
	 * @param string $metric The requested metric.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the metric is not one of ALLOWED_TREND_METRICS.
	 */
	private function assertTrendMetric(string $metric): void {
		if (in_array($metric, self::ALLOWED_TREND_METRICS, true) === false) {
			throw new InvalidArgumentException('Unsupported metric');
		}
	}//end assertTrendMetric()

	/**
	 * The trend series of one organisational unit, withholding thin periods.
	 *
	 * @param array{id: string, minimumMembers: int} $unit             The unit and its minimum member count.
	 * @param string                                 $metric           One of ALLOWED_TREND_METRICS.
	 * @param string                                 $administrationId The authorised administration.
	 * @param array<int, string>                     $periodKeys       The period buckets, oldest first.
	 * @param array<string, array<int, array<string, mixed>>> $rows    The rows per schema of the administration.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function unitSeries(array $unit, string $metric, string $administrationId, array $periodKeys, array $rows): array {
		return $this->calculators->unitTrends->series(
			unit: ['id' => $unit['id'], 'minimumMembers' => $unit['minimumMembers'], 'metric' => $metric],
			sources: new UnitTrendSources(
				periodKeys: $periodKeys,
				rows: $rows,
				load: fn (string $schema): array => $this->loadFiltered($schema, $administrationId),
				seriesFor: fn (array $keys, array $unitRows, array $shares): array => $this->seriesFor($metric, $keys, $unitRows, $shares)
			)
		);
	}//end unitSeries()

	/**
	 * The rows of every schema a trend metric reads, per schema.
	 *
	 * @param string $metric           One of ALLOWED_TREND_METRICS.
	 * @param string $administrationId The authorised administration.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 *
	 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
	 */
	private function rowsForMetric(string $metric, string $administrationId): array {
		$rows = [];
		foreach (self::METRIC_SCHEMAS[$metric] as $schema) {
			$rows[$schema] = $this->loadFiltered($schema, $administrationId);
		}

		return $rows;
	}//end rowsForMetric()

	/**
	 * The rows of a schema in the caller's (already authorised)
	 * administration.
	 *
	 * @param string $schema           The schema name.
	 * @param string $administrationId The authorised administration.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
	 */
	public function rowsFor(string $schema, string $administrationId): array {
		return $this->loadFiltered($schema, $administrationId);
	}//end rowsFor()

	/**
	 * One metric's series over rows already loaded. With `$shares` the rows
	 * are one unit's people for one period ({@see UnitTrends}).
	 *
	 * @param string                                          $metric     The metric.
	 * @param array<int, string>                              $periodKeys `YYYY-MM` buckets.
	 * @param array<string, array<int, array<string, mixed>>> $rows       Rows per schema.
	 * @param array<string, float>|null                       $shares     A unit's people, or null for the administration.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
	 */
	private function seriesFor(string $metric, array $periodKeys, array $rows, ?array $shares): array {
		return match ($metric) {
			'absence-rate' => $this->absenceRateSeries($periodKeys, $rows['SickLeaveCase'], $rows['EmploymentContract']),
			'absence-frequency' => $this->calculators->unitTrends->frequencySeries($periodKeys, $rows['SickLeaveCase'], $rows['EmploymentContract'], $shares),
			'payroll-cost' => $this->payrollCostSeries($periodKeys, $rows['PayrollRun']),
			'approval-lead-time' => $this->approvalLeadTimeSeries($periodKeys, $rows),
			'billable-ratio' => $this->billableRatioSeries($periodKeys, $rows['Timesheet']),
			default => $this->headcountSeries($periodKeys, $rows['Employee']),
		};
	}//end seriesFor()

	/**
	 * Absence-rate series (REQ-DSI-004): `AbsenceRateService::absenceRate()`
	 * called once per bucketed period, carrying its `percentage` through
	 * unmodified — `null` stays `null`.
	 *
	 * @param array<int, string> $periodKeys `YYYY-MM` buckets, oldest first.
	 * @param array<int, array<string, mixed>> $cases SickLeaveCase rows of the administration (or of a unit's people).
	 * @param array<int, array<string, mixed>> $contracts EmploymentContract rows, likewise.
	 *
	 * @return array<int, array{date: string, value: float|null}>
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md
	 */
	private function absenceRateSeries(array $periodKeys, array $cases, array $contracts): array {

		$series = [];
		foreach ($periodKeys as $period) {
			$result = $this->calculators->absenceRate->absenceRate($cases, $contracts, $this->calculators->periods->absencePeriod($period));
			$series[] = ['date' => $period, 'value' => $result['percentage']];
		}

		return $series;
	}//end absenceRateSeries()

	/**
	 * Payroll-cost series (REQ-DSI-006): `totalGross + totalEmployerCharges`
	 * summed per period over finalised (`approved`/`posted`/`paid`) runs —
	 * `draft` runs are excluded. A period with no finalised run at all
	 * returns `null`, not `0` — the same "no measurement ran" refusal the
	 * absence-rate metric already carries, applied here so an unbilled
	 * period does not read as a good (zero-cost) one.
	 *
	 * @param array<int, string> $periodKeys `YYYY-MM` buckets, oldest first.
	 * @param array<int, array<string, mixed>> $runs PayrollRun rows of the administration.
	 *
	 * @return array<int, array{date: string, value: float|null}>
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md
	 */
	private function payrollCostSeries(array $periodKeys, array $runs): array {
		$sums = self::finalisedSums(sums: array_fill_keys($periodKeys, null), runs: $runs);

		$series = [];
		foreach ($periodKeys as $period) {
			$series[] = ['date' => $period, 'value' => $sums[$period] === null ? null : round($sums[$period], 2)];
		}

		return $series;
	}//end payrollCostSeries()

	/**
	 * Add the gross plus employer charges of every finalised run to its
	 * period's sum; runs outside the buckets are ignored.
	 *
	 * @param array<string, float|null>        $sums The sums per `YYYY-MM` bucket.
	 * @param array<int, array<string, mixed>> $runs PayrollRun rows of the administration.
	 *
	 * @return array<string, float|null>
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md
	 */
	private static function finalisedSums(array $sums, array $runs): array {
		foreach ($runs as $run) {
			$period = (string)($run['period'] ?? '');
			if (array_key_exists($period, $sums) === false || self::isFinalised(run: $run) === false) {
				continue;
			}

			$amount = ((float)($run['totalGross'] ?? 0) + (float)($run['totalEmployerCharges'] ?? 0));
			$sums[$period] = (($sums[$period] ?? 0.0) + $amount);
		}

		return $sums;
	}//end finalisedSums()

	/**
	 * Whether a payroll run is finalised (approved, posted or paid).
	 *
	 * @param array<string, mixed> $run The PayrollRun.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md
	 */
	private static function isFinalised(array $run): bool {
		return in_array((string)($run['status'] ?? ''), self::PAYROLL_FINALISED_STATUSES, true) === true;
	}//end isFinalised()

	/**
	 * Billable-ratio series (REQ-DSI-002): billable hours as a percentage of
	 * ALL registered hours, per `Timesheet.period` bucket.
	 *
	 * Server-side and register-scoped on purpose. The first cut of this
	 * widget bound to a raw-GraphQL `dataSource` — `{ Timesheet(filter:
	 * {billable: true}, groupBy: …) }` — which resolves a type by NAME
	 * across every register on the instance. Measured live: the sibling
	 * Headcount widget's `Employee` root field resolved to schema 5050 in
	 * an unrelated register (the GraphQL type is literally named
	 * `Employee5050Connection`), not humaniq's Employee (1080), so
	 * `startDate` came back "not a declared property" while
	 * `employeeNumber` returned three rows from a register this app does
	 * not own. A query that answers 200 with somebody else's data is worse
	 * than one that fails. `loadFiltered()` scopes by register AND by the
	 * caller's authorized administration, which the raw-GraphQL form also
	 * could not do (`useDataSource` passes `graphql.query` through without
	 * resolving `@workspace.*` tokens).
	 *
	 * A bucket with no registered hours at all yields `null`, never `0.0`:
	 * "nobody logged any hours" is an absent measurement, and a 0% billable
	 * ratio is a catastrophic reading — the two must not look alike.
	 *
	 * @param array<int, string> $periodKeys `YYYY-MM` buckets, oldest first.
	 * @param array<int, array<string, mixed>> $timesheets Timesheet rows of the administration (or of a unit's people).
	 *
	 * @return array<int, array{date: string, value: float|null}>
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-002
	 */
	private function billableRatioSeries(array $periodKeys, array $timesheets): array {
		$hours = self::hoursPerPeriod(periodKeys: $periodKeys, timesheets: $timesheets);

		return array_map(
			static fn (string $period): array => ['date' => $period, 'value' => self::percentOf(part: $hours['billable'][$period], total: $hours['total'][$period])],
			$periodKeys
		);
	}//end billableRatioSeries()

	/**
	 * The billable and the total hours per period bucket; rows outside the buckets are ignored.
	 *
	 * @param array<int, string>               $periodKeys `YYYY-MM` buckets.
	 * @param array<int, array<string, mixed>> $timesheets Timesheet rows.
	 *
	 * @return array{billable: array<string, float>, total: array<string, float>}
	 */
	private static function hoursPerPeriod(array $periodKeys, array $timesheets): array {
		$billable = array_fill_keys($periodKeys, 0.0);
		$total    = $billable;
		foreach ($timesheets as $row) {
			$period = (string)($row['period'] ?? '');
			if (array_key_exists($period, $total) === true) {
				$hours = (float)($row['hours'] ?? 0);
				$total[$period] += $hours;
				$billable[$period] += (($row['billable'] ?? false) === true ? $hours : 0.0);
			}
		}

		return ['billable' => $billable, 'total' => $total];
	}//end hoursPerPeriod()

	/**
	 * The part as a percentage of the total, to one decimal; null when there
	 * is no total.
	 *
	 * @param float $part  The part.
	 * @param float $total The total.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-002
	 */
	private static function percentOf(float $part, float $total): float|null {
		if ($total <= 0.0) {
			return null;
		}

		return round((($part / $total) * 100), 1);
	}//end percentOf()

	/**
	 * Headcount-and-turnover series (REQ-DSI-003): active headcount at each
	 * period's END, plus the starters and leavers within that period.
	 *
	 * Register-scoped and administration-scoped for the same reason
	 * `billableRatioSeries()` is — see that method's docblock for the
	 * measured cross-register resolution defect this replaces.
	 *
	 * An `Employee` with no parseable `startDate` cannot be placed on the
	 * timeline at all, so it is excluded from every bucket rather than
	 * assumed to have started at some convenient moment — the same refusal
	 * `AbsenceRateService` makes for an absence with no covering contract.
	 * The count is logged rather than silently dropped, because an
	 * administration where many employees lack a start date produces a
	 * headcount line that is real-looking and wrong.
	 *
	 * @param array<int, string> $periodKeys `YYYY-MM` buckets, oldest first.
	 * @param array<int, array<string, mixed>> $employees Employee rows of the administration (or of a unit's people).
	 *
	 * @return array<int, array{date: string, headcount: int, starters: int, leavers: int}>
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-003
	 */
	private function headcountSeries(array $periodKeys, array $employees): array {
		$timeline = $this->calculators->timeline->place($employees);

		if ($timeline['excluded'] > 0) {
			$this->logger->warning(
				'AnalyticsService: ' . $timeline['excluded'] . ' employee(s) excluded from the headcount series — no parseable startDate'
			);
		}

		$series = [];
		foreach ($periodKeys as $period) {
			[$start, $end] = $this->calculators->periods->bounds($period);
			$series[] = (['date' => $period] + $this->calculators->timeline->countOver($timeline['placed'], $start, $end));
		}

		return $series;
	}//end headcountSeries()

	/**
	 * Approval-lead-time series (REQ-DSI-007): `Timesheet`/`Expense`/
	 * `LeaveRequest` records pooled into ONE population per bucket (keyed
	 * by `approvedAt`'s period), each bucket reduced to a median (p50) and
	 * a p90 — never a mean. Records with a null `submittedAt` or
	 * `approvedAt` are excluded entirely, never treated as a zero-day lead
	 * time. An empty bucket yields `{median: null, p90: null}`.
	 *
	 * @param array<int, string> $periodKeys `YYYY-MM` buckets, oldest first.
	 * @param array<string, array<int, array<string, mixed>>> $rows Timesheet/Expense/LeaveRequest rows per schema.
	 *
	 * @return array<int, array{date: string, median: float|null, p90: float|null}>
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md
	 */
	private function approvalLeadTimeSeries(array $periodKeys, array $rows): array {
		$durationsByPeriod = array_fill_keys($periodKeys, []);

		foreach (self::APPROVAL_LEAD_TIME_SCHEMAS as $schema) {
			foreach (($rows[$schema] ?? []) as $record) {
				$this->collectApprovalDuration($record, $durationsByPeriod);
			}
		}

		$series = [];
		foreach ($periodKeys as $period) {
			$durations = $durationsByPeriod[$period];
			sort($durations);
			$series[] = [
				'date' => $period,
				'median' => $this->calculators->percentile->value($durations, 50.0),
				'p90' => $this->calculators->percentile->value($durations, 90.0),
			];
		}

		return $series;
	}//end approvalLeadTimeSeries()

	/**
	 * Add one record's approval-lead-time duration (in days) to its
	 * `approvedAt` period's bucket, when both dates are present and the
	 * period is one of the requested buckets. Mutates `$durationsByPeriod`
	 * in place — the per-record half of `approvalLeadTimeSeries()`'s loop,
	 * split out so that loop stays a single pass with no nested branching.
	 *
	 * @param array<string, mixed> $record A Timesheet/Expense/LeaveRequest row.
	 * @param array<string, array<int, float>> $durationsByPeriod Bucket => duration list, keyed by the REQUESTED periods only.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md
	 */
	private function collectApprovalDuration(array $record, array &$durationsByPeriod): void {
		$approvedAt = $this->calculators->periods->parseDate($record['approvedAt'] ?? null);
		$submittedAt = $this->calculators->periods->parseDate($record['submittedAt'] ?? null);
		if ($approvedAt === null || $submittedAt === null) {
			return;
		}

		$period = $approvedAt->format('Y-m');
		if (array_key_exists($period, $durationsByPeriod) === false) {
			return;
		}

		$durationsByPeriod[$period][] = (float)$approvedAt->diff($submittedAt)->days;
	}//end collectApprovalDuration()

	/**
	 * Load all objects of a schema, filtered to those denormalized-scoped
	 * to `$administrationId` — a row with a null/blank/mismatched
	 * `administrationId` is excluded, the same implicit page-scoping rule
	 * REQ-MULTI-004 already applies everywhere else.
	 *
	 * @param string $schema The schema name.
	 * @param string $administrationId The caller's active administration.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md
	 */
	private function loadFiltered(string $schema, string $administrationId): array {
		return AdministrationRows::scopedTo($this->loadAll($schema), $administrationId);
	}//end loadFiltered()

	/**
	 * Load all objects of a schema (capped), as plain arrays — the
	 * `RuleAuditService::loadAll()` precedent.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md
	 */
	private function loadAll(string $schema): array {
		try {
			// Read past the per-field strip (compliance-roles-and-field-access
			// D6): a team leader is authorised for the unit's figures by
			// AnalyticsAccess and is shown aggregates only, which the payslip
			// amounts they may not read individually still have to feed. Rows
			// are unaffected: no humaniq schema declares object-level
			// authorization.
			$rows = $this->objectService()
				->setRegister($this->settingsService->getRegisterSlug())
				->setSchema($schema)
				->findAll(['limit' => self::LOAD_LIMIT], false);
		} catch (\Throwable $e) {
			$this->logger->warning('AnalyticsService: could not load ' . $schema . ': ' . $e->getMessage());
			return [];
		}

		return $this->normaliseRows($rows);
	}//end loadAll()
}//end class
