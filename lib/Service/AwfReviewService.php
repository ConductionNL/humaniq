<?php

/**
 * Awf Review Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reviews the low unemployment premium (Awf) afterwards, the way the
 * Belastingdienst prescribes it (Handboek Loonheffingen 2026, maart 2026,
 * paragraaf 7.2.2 and 7.2.3; filings-premium-differentiation D2/D3):
 * - an employment that ends at most two months after it began is charged
 *   the high rate over every period it was charged low;
 * - after a calendar year, an employee on an average of 30 contracted hours
 *   a week or less who was paid more than 30 percent above the contracted
 *   hours is charged the high rate over the whole year.
 * The BBL and young part-timer exceptions are never reviewed.
 *
 * Each reviewed payslip is recomputed by the engine from its own stored
 * input with the high rate, and the difference in employer insurance
 * charges is written as one applied `PayrollAdjustment` (correction type
 * `awf-herziening`) settling in the run that is being calculated. Net pay
 * does not change: the Awf is an employer charge. A payslip is reviewed at
 * most once.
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
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateTimeImmutable;
use OCA\Humaniq\Payroll\AwfHoursReview;
use OCA\Humaniq\Payroll\AwfTariffResolver;
use OCA\Humaniq\Payroll\CalculationInput;
use OCA\Humaniq\Payroll\CalculationResult;
use OCA\Humaniq\Payroll\PackRepository;
use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Payroll\TaxTables;
use Psr\Log\LoggerInterface;

/**
 * The early-end and extra-hours review of the low Awf premium.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) The pure Awf helpers, TaxTables::load and CalculationInput::fromDecoded are static by design, the PayrollRunService precedent.
 *
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
 */
class AwfReviewService {

	/**
	 * The correction type of every review adjustment.
	 */
	public const CORRECTION_TYPE = 'awf-herziening';

	/**
	 * @param RecordStoreInterface $gateway    The register plumbing.
	 * @param PayrollCalculator    $calculator The engine that recomputes a payslip.
	 * @param LoggerInterface      $logger     The logger.
	 * @param PackRepository       $packs      The jurisdiction-pack resolver.
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
		private readonly PayrollCalculator $calculator,
		private readonly LoggerInterface $logger,
		private readonly PackRepository $packs=new PackRepository(),
	) {

	}//end __construct()

	/**
	 * Review every employee before the run of a period is calculated:
	 * early ends always, the extra-hours review of the previous year in the
	 * first period of a year.
	 *
	 * @param string $period The period being calculated (`YYYY-MM`).
	 * @param string $runId  The run being calculated.
	 *
	 * @return array{earlyEnd: int, extraHours: int, skipped: array<int, array<string, string>>}
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public function review(string $period, string $runId): array {
		$run         = new AwfReviewRun();
		$run->period = $period;
		$run->runId  = $runId;
		$sealed      = $this->sealedRunIds();
		$run->done   = $this->reviewedPayslipIds();
		$slipsByEmployee = $this->payslipsByEmployee();
		$reviewYear      = (substr($period, 5, 2) === '01' ? (string)((int)substr($period, 0, 4) - 1) : null);

		foreach ($this->contractsByEmployee() as $employeeId => $contracts) {
			$slips = array_values(
				array_filter(
					($slipsByEmployee[$employeeId] ?? []),
					static fn (array $slip): bool => isset($sealed[(string)($slip['payrollRunId'] ?? '')]) === true
						&& isset($run->done[(string)($slip['id'] ?? '')]) === false
				)
			);

			$targets = ['earlyEnd' => $this->earlyEndSlips(contracts: $contracts, slips: $slips)];
			if ($reviewYear !== null) {
				$targets['extraHours'] = $this->extraHoursSlips(contracts: $contracts, slips: ($slipsByEmployee[$employeeId] ?? []), reviewable: $slips, year: $reviewYear);
			}

			$this->settleTargets(run: $run, targets: $targets);
		}//end foreach

		return $run->outcome;

	}//end review()

	/**
	 * Settle every target payslip not yet reviewed, counting it under its kind
	 * or recording why it was skipped.
	 *
	 * @param AwfReviewRun                                       $run     The run being reviewed.
	 * @param array<string, array<int, array<string, mixed>>> $targets The target payslips per review kind.
	 *
	 * @return void
	 */
	private function settleTargets(AwfReviewRun $run, array $targets): void {
		foreach ($targets as $kind => $toReview) {
			foreach ($toReview as $slip) {
				if (isset($run->done[(string)$slip['id']]) === true) {
					continue;
				}

				$skip = $this->settle(run: $run, target: new AwfReviewTarget(kind: $kind, slip: $slip));
				if ($skip !== null) {
					$run->outcome['skipped'][] = ['payslipId' => (string)$slip['id'], 'reason' => $skip];
					continue;
				}

				$run->done[(string)$slip['id']] = true;
				$run->outcome[$kind]++;
			}
		}
	}//end settleTargets()

	/**
	 * The year-to-date figures the signal rule reads, for the payslip of
	 * the period being calculated.
	 *
	 * @param array{employeeId: string, contracts: array<int, array<string, mixed>>, period: string} $employee The employee, their contracts and the period being calculated.
	 * @param array{hours: float, low?: bool}                                                         $current  The hours paid in this period, and whether it is charged the low rate (true when absent).
	 *
	 * @return array{paid: float, contract: float, averageHoursPerWeek: int, overrunPercent: int}
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public function yearToDate(array $employee, array $current): array {
		$period = (string)$employee['period'];
		$year   = substr($period, 0, 4);
		$slips  = [['period' => $period, 'hours' => (float)$current['hours'], 'low' => (bool)($current['low'] ?? true)]];
		foreach ($this->payslipsByEmployee()[(string)$employee['employeeId']] ?? [] as $slip) {
			$slipPeriod = (string)($slip['period'] ?? '');
			if (substr($slipPeriod, 0, 4) === $year && $slipPeriod < $period) {
				$slips[] = AwfHoursReview::hoursRow($slip);
			}
		}

		return AwfHoursReview::figures(contracts: $employee['contracts'], slips: $slips, lastPeriod: $period);

	}//end yearToDate()

	/**
	 * Whether year-to-date figures already pass the review line.
	 *
	 * @param array<string, mixed> $figures The figures.
	 *
	 * @return bool
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public static function signals(array $figures): bool {
		return AwfHoursReview::exceeds($figures);

	}//end signals()

	/**
	 * The reviewable payslips inside a contract that ends early.
	 *
	 * @param array<int, array<string, mixed>> $contracts The employee's contracts.
	 * @param array<int, array<string, mixed>> $slips     The sealed, not yet reviewed payslips.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function earlyEndSlips(array $contracts, array $slips): array {
		$out = [];
		foreach ($contracts as $contract) {
			if (AwfTariffResolver::endsEarly($contract, $contracts) === false) {
				continue;
			}

			array_push($out, ...self::slipsIn(contract: $contract, slips: $slips));
		}

		return $out;

	}//end earlyEndSlips()

	/**
	 * The reviewable payslips whose period the contract covers.
	 *
	 * @param array<string, mixed>             $contract The contract.
	 * @param array<int, array<string, mixed>> $slips    The sealed, not yet reviewed payslips.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	private static function slipsIn(array $contract, array $slips): array {
		$out = [];
		foreach ($slips as $slip) {
			if (AwfHoursReview::reviewable($slip) === true && AwfHoursReview::coversPeriod($contract, (string)($slip['period'] ?? '')) === true) {
				$out[] = $slip;
			}
		}

		return $out;

	}//end slipsIn()

	/**
	 * The reviewable payslips of a year in which the paid hours ran more
	 * than 30 percent above the contract.
	 *
	 * @param array<int, array<string, mixed>> $contracts  The employee's contracts.
	 * @param array<int, array<string, mixed>> $slips      Every payslip of the employee.
	 * @param array<int, array<string, mixed>> $reviewable The sealed, not yet reviewed payslips.
	 * @param string                           $year       The year reviewed.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function extraHoursSlips(array $contracts, array $slips, array $reviewable, string $year): array {
		$inYear = static fn (array $slip): bool => substr((string)($slip['period'] ?? ''), 0, 4) === $year;
		$targets = array_values(array_filter($reviewable, fn (array $slip): bool => $inYear($slip) === true && AwfHoursReview::reviewable($slip) === true));
		if ($targets === []) {
			return [];
		}

		$rows    = array_map(fn (array $slip): array => AwfHoursReview::hoursRow($slip), array_values(array_filter($slips, $inYear)));
		$figures = AwfHoursReview::figures(contracts: $contracts, slips: $rows, lastPeriod: $year . '-12');

		return (AwfHoursReview::exceeds($figures) === true ? $targets : []);

	}//end extraHoursSlips()

	/**
	 * Recompute one payslip at the high rate and write the applied
	 * adjustment. Returns the reason when it cannot be done.
	 *
	 * @param AwfReviewRun    $run    The run being reviewed.
	 * @param AwfReviewTarget $target The payslip and its review kind.
	 *
	 * @return string|null
	 */
	private function settle(AwfReviewRun $run, AwfReviewTarget $target): ?string {
		$snapshot = self::snapshotOf(slip: $target->slip);
		if ($snapshot === null) {
			return 'no-engine-snapshot';
		}

		$recomputed = $this->recomputedAtHighRate(slip: $target->slip, snapshot: $snapshot);
		if ($recomputed === null) {
			return 'tables-missing';
		}

		[$tables, $result] = $recomputed;
		$delta = round(($result->werknemersverzekeringenCents - (int)round(((float)($target->slip['werknemersverzekeringen'] ?? 0.0)) * 100)) / 100, 2);
		$this->gateway->save(self::adjustmentOf(target: $target, delta: $delta) + self::settlementOf(run: $run, engineVersion: $tables->documentId()), 'PayrollAdjustment');

		return null;

	}//end settle()

	/**
	 * The decoded engine snapshot of a payslip; null when it has none.
	 *
	 * @param array<string, mixed> $slip The payslip.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function snapshotOf(array $slip): ?array {
		$snapshot = ($slip['engineInputSnapshot'] ?? null);
		if (is_string($snapshot) === true) {
			$snapshot = json_decode($snapshot, true);
		}

		if (is_array($snapshot) === false || $snapshot === []) {
			return null;
		}

		return $snapshot;
	}//end snapshotOf()

	/**
	 * The payslip's period tables and its result at the high AWF rate; null,
	 * logged, when it cannot be recomputed.
	 *
	 * @param array<string, mixed> $slip     The payslip.
	 * @param array<string, mixed> $snapshot Its engine snapshot.
	 *
	 * @return array{TaxTables, CalculationResult}|null
	 */
	private function recomputedAtHighRate(array $slip, array $snapshot): ?array {
		try {
			$tables = TaxTables::load($this->packs->resolve((string)($snapshot['jurisdiction'] ?? 'NL'), (string)($slip['period'] ?? ''))->tablesId());
			$result = $this->calculator->calculate(CalculationInput::fromDecoded(array_merge($snapshot, ['awfTariff' => 'high'])), $tables);
		} catch (\Throwable $e) {
			$this->logger->warning('AwfReviewService: payslip ' . (string)$slip['id'] . ' could not be recomputed: ' . $e->getMessage());
			return null;
		}

		return [$tables, $result];
	}//end recomputedAtHighRate()

	/**
	 * The adjustment's reference to the payslip and its deltas: only the
	 * employee insurance charges change.
	 *
	 * @param AwfReviewTarget $target The payslip and its review kind.
	 * @param float           $delta  The change in employee insurance charges.
	 *
	 * @return array<string, mixed>
	 */
	private static function adjustmentOf(AwfReviewTarget $target, float $delta): array {
		$slip = $target->slip;

		return [
			'employeeId' => (string)($slip['employeeId'] ?? ''),
			'originalPayrollRunId' => (string)($slip['payrollRunId'] ?? ''),
			'originalPayslipId' => (string)$slip['id'],
			'originalPeriod' => (string)($slip['period'] ?? ''),
			'correctionType' => self::CORRECTION_TYPE,
			'correctionRef' => self::CORRECTION_TYPE . '-' . ($target->kind === 'earlyEnd' ? 'early-end' : 'extra-hours') . '-' . (string)$slip['id'],
			'deltaGross' => 0.0,
			'deltaLoonheffing' => 0.0,
			'deltaNet' => 0.0,
			'deltaWerknemersverzekeringen' => $delta,
			'deltaZvw' => 0.0,
			'deltaVolksverzekeringen' => 0.0,
			'deltaVakantiegeldReserved' => 0.0,
		];
	}//end adjustmentOf()

	/**
	 * Where and when the adjustment is settled.
	 *
	 * @param AwfReviewRun $run           The run being reviewed.
	 * @param string       $engineVersion The tables the payslip was recomputed with.
	 *
	 * @return array<string, mixed>
	 */
	private static function settlementOf(AwfReviewRun $run, string $engineVersion): array {
		return [
			'engineVersion' => $engineVersion,
			'settlementPeriod' => $run->period,
			'settlementPayrollRunId' => $run->runId,
			'status' => 'applied',
			'calculatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
		];
	}//end settlementOf()

	/**
	 * Every employee's contracts, keyed by the employee's object id (a
	 * contract may name the employee by id, slug or employee number).
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function contractsByEmployee(): array {
		$idByKey = $this->employeeIdsByKey();

		$out = [];
		foreach ($this->gateway->loadAll('EmploymentContract') as $contract) {
			$employeeId = ($idByKey[trim((string)($contract['employeeId'] ?? ''))] ?? '');
			if ($employeeId !== '') {
				$out[$employeeId][] = $contract;
			}
		}

		return $out;

	}//end contractsByEmployee()

	/**
	 * Every employee's object id, keyed by each way a contract may name the
	 * employee: id, slug and employee number.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	private function employeeIdsByKey(): array {
		$idByKey = [];
		foreach ($this->gateway->loadAll('Employee') as $employee) {
			$id = (string)($employee['id'] ?? '');
			foreach ([$id, (string)($employee['@self']['slug'] ?? ''), trim((string)($employee['employeeNumber'] ?? ''))] as $key) {
				if ($key !== '') {
					$idByKey[$key] = $id;
				}
			}
		}

		return $idByKey;

	}//end employeeIdsByKey()

	/**
	 * Every payslip, keyed by employee id.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function payslipsByEmployee(): array {
		$out = [];
		foreach ($this->gateway->loadAll('Payslip') as $slip) {
			$employeeId = (string)($slip['employeeId'] ?? '');
			if ($employeeId !== '') {
				$out[$employeeId][] = $slip;
			}
		}

		return $out;

	}//end payslipsByEmployee()

	/**
	 * The ids of every run that is no longer a draft.
	 *
	 * @return array<string, bool>
	 */
	private function sealedRunIds(): array {
		$out = [];
		foreach ($this->gateway->loadAll('PayrollRun') as $run) {
			if (in_array((string)($run['status'] ?? ''), ['approved', 'posted', 'paid'], true) === true) {
				$out[(string)($run['id'] ?? '')] = true;
			}
		}

		return $out;

	}//end sealedRunIds()

	/**
	 * The payslips a review adjustment already settles.
	 *
	 * @return array<string, bool>
	 */
	private function reviewedPayslipIds(): array {
		$out = [];
		foreach ($this->gateway->loadAll('PayrollAdjustment') as $adjustment) {
			if ((string)($adjustment['correctionType'] ?? '') === self::CORRECTION_TYPE) {
				$out[(string)($adjustment['originalPayslipId'] ?? '')] = true;
			}
		}

		return $out;

	}//end reviewedPayslipIds()
}//end class
