<?php

/**
 * PensionMessageService
 *
 * The figures a pension delivery reports for one PensionFiling: the fund's
 * scheme for the filing's administration and period, and per payslip of the
 * approved run the pensionable wage, the part-time factor, the pension base
 * and the contributions, or why an employee cannot be reported
 * (filings-pension-upa-message D2).
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/filings-pension-upa-message/specs/pension-upa-message/spec.md#REQ-PUM-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Payroll\Pension\PensionBase;

/**
 * Reads a filing's scheme, run, payslips and contracts and computes the lines.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) PensionBase is pure and static by design, the LoonaangifteMessageBuilder precedent.
 *
 * @spec openspec/changes/filings-pension-upa-message/specs/pension-upa-message/spec.md#REQ-PUM-001
 */
class PensionMessageService {

	/**
	 * The run states a delivery is made from, as PayrollRunApprovedGuard allows.
	 *
	 * @var list<string>
	 */
	private const FILED_RUN_STATES = ['approved', 'posted', 'paid'];

	/**
	 * The service.
	 *
	 * @param RecordStoreInterface $gateway           Register reads.
	 * @param float                $fullTimeHoursWeek The hours per week of a full-time employee.
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
		private readonly float $fullTimeHoursWeek=AbsenceRateService::DEFAULT_FULL_TIME_HOURS_PER_WEEK,
	) {
	}//end __construct()

	/**
	 * The scheme, the delivery format, one line per employee in the scheme
	 * (a PensionParticipation in the fund during the period) and the findings
	 * of a pension filing. Any finding means no delivery can be made yet.
	 *
	 * @param array<string, mixed> $filing The PensionFiling.
	 *
	 * @return array{scheme: array<string, mixed>|null, messageFormat: string, lines: list<array<string, mixed>>, findings: list<array{kind: string, severity: string, employeeId: string, problem: string}>}
	 *
	 * @spec openspec/changes/filings-pension-upa-message/specs/pension-upa-message/spec.md#REQ-PUM-001
	 * @spec openspec/changes/filings-pension-upa-message/specs/pension-upa-message/spec.md#REQ-PUM-002
	 */
	public function lines(array $filing): array {
		$period = self::periodDates(period: (string)($filing['period'] ?? ''));
		if ($period === null) {
			$finding = self::finding(kind: 'period', problem: 'De pensioenaangifte heeft geen geldige periode (JJJJ-MM).');
			return ['scheme' => null, 'messageFormat' => '', 'lines' => [], 'findings' => [$finding]];
		}

		$found = $this->schemeAndRun(filing: $filing, period: $period);
		if ($found['findings'] !== []) {
			return ['scheme' => null, 'messageFormat' => '', 'lines' => [], 'findings' => $found['findings']];
		}

		return $this->linesFor($found);
	}//end lines()

	/**
	 * The filing's scheme and approved run, with a finding for each that is missing.
	 *
	 * @param array<string, mixed>       $filing The PensionFiling, with a valid period.
	 * @param array{0: string, 1: string} $period The first and last day of the period.
	 *
	 * @return array{fund: string, period: array{0: string, 1: string}, scheme: array<string, mixed>|null, run: array<string, mixed>|null, findings: list<array{kind: string, severity: string, employeeId: string, problem: string}>}
	 */
	private function schemeAndRun(array $filing, array $period): array {
		$fund = (string)($filing['fund'] ?? '');
		$scheme = $this->schemeFor(of: ['administrationId' => (string)($filing['administrationId'] ?? ''), 'fund' => $fund], period: $period);
		$run = $this->approvedRun(runId: trim((string)($filing['payrollRunId'] ?? '')));
		$findings = [];
		if ($scheme === null) {
			$findings[] = self::finding(kind: 'no-scheme', problem: 'Er is geen pensioenregeling voor fonds ' . $fund . ' die geldt in ' . (string)$filing['period'] . '.');
		}

		if ($run === null) {
			$findings[] = self::finding(kind: 'run-not-approved', problem: 'De pensioenaangifte verwijst niet naar een goedgekeurde, geboekte of betaalde loonrun.');
		}

		return ['fund' => $fund, 'period' => $period, 'scheme' => $scheme, 'run' => $run, 'findings' => $findings];
	}//end schemeAndRun()

	/**
	 * One line per participating payslip of the run, or the finding that keeps it out.
	 *
	 * @param array<string, mixed> $found The fund, period, scheme and run (both present).
	 *
	 * @return array{scheme: array<string, mixed>, messageFormat: string, lines: list<array<string, mixed>>, findings: list<array<string, mixed>>}
	 */
	private function linesFor(array $found): array {
		$outcome = ['scheme' => $found['scheme'], 'messageFormat' => (string)($found['scheme']['messageFormat'] ?? ''), 'lines' => [], 'findings' => []];
		foreach ($this->participatingSlips($found) as $slip) {
			$line = $this->line(slip: $slip, filing: ['scheme' => $found['scheme'], 'period' => $found['period']]);
			if (isset($line['finding']) === true) {
				$outcome['findings'][] = $line['finding'];
				continue;
			}

			$outcome['lines'][] = $line;
		}

		return $outcome;
	}//end linesFor()

	/**
	 * The run's payslips of employees who participate in the fund during the period.
	 *
	 * @param array<string, mixed> $found The fund, period and run.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function participatingSlips(array $found): array {
		$participants = $this->participants(fund: $found['fund'], period: $found['period']);
		$slips = [];
		foreach ($this->gateway->findFiltered('Payslip', ['payrollRunId' => (string)($found['run']['id'] ?? '')]) as $slip) {
			if (isset($participants[(string)($slip['employeeId'] ?? '')]) === true) {
				$slips[] = $slip;
			}
		}

		return $slips;
	}//end participatingSlips()

	/**
	 * One employee's line, or the finding that keeps it out.
	 *
	 * @param array<string, mixed>                                                      $slip   The payslip.
	 * @param array{scheme: array<string, mixed>, period: array{0: string, 1: string}} $filing The scheme and the first and last day of the period.
	 *
	 * @return array<string, mixed>
	 */
	private function line(array $slip, array $filing): array {
		['scheme' => $scheme, 'period' => $period] = $filing;
		$employeeId = (string)($slip['employeeId'] ?? '');
		$employee = ($this->gateway->findObjectData($employeeId, 'Employee') ?? []);
		$contract = $this->contractOf(employeeId: $employeeId, period: $period);
		$finding = self::contractFinding(contract: $contract, name: self::displayName(employee: $employee, employeeId: $employeeId), employeeId: $employeeId);
		if ($finding !== null) {
			return ['finding' => $finding];
		}

		$hours = $contract['hoursPerWeek'];
		$figures = PensionBase::figuresOf(
			earnings: ['wage' => (float)($slip['grossPay'] ?? 0), 'hoursPerWeek' => (float)$hours, 'fullTimeHoursWeek' => $this->fullTimeHoursWeek],
			scheme: $scheme
		);

		return array_merge(
			[
				'employeeId' => $employeeId,
				'employeeNumber' => (string)($employee['employeeNumber'] ?? ''),
				'startDate' => (string)($contract['startDate'] ?? ''),
				'endDate' => (string)($contract['endDate'] ?? ''),
			],
			$figures
		);
	}//end line()

	/**
	 * The employee's full name, or the employee id when no name is stored.
	 *
	 * @param array<string, mixed> $employee   The employee object data.
	 * @param string               $employeeId The employee id.
	 *
	 * @return string
	 */
	private static function displayName(array $employee, string $employeeId): string {
		$name = trim((string)($employee['firstName'] ?? '') . ' ' . (string)($employee['lastName'] ?? ''));

		return ($name === '') ? $employeeId : $name;
	}//end displayName()

	/**
	 * The finding when the period's contract gives no part-time factor: no
	 * contract at all, or one without positive hours per week.
	 *
	 * @param array<string, mixed> $contract   The contract in the period, or [] when none.
	 * @param string               $name       The employee's display name.
	 * @param string               $employeeId The employee id.
	 *
	 * @return array<string, mixed>|null The finding, or null when the contract has a part-time factor.
	 */
	private static function contractFinding(array $contract, string $name, string $employeeId): ?array {
		if ($contract === []) {
			return self::forEmployee(finding: self::finding(kind: 'no-contract', problem: $name . ' heeft geen arbeidsovereenkomst in deze periode, dus de deeltijdfactor ontbreekt.'), employeeId: $employeeId);
		}

		$hours = ($contract['hoursPerWeek'] ?? null);
		if (is_numeric($hours) === false || (float)$hours <= 0.0) {
			return self::forEmployee(finding: self::finding(kind: 'no-part-time-factor', problem: $name . ' heeft een arbeidsovereenkomst zonder uren per week, dus de deeltijdfactor ontbreekt.'), employeeId: $employeeId);
		}

		return null;
	}//end contractFinding()

	/**
	 * The fund's scheme for the administration that applies in the period;
	 * the latest started one when several do.
	 *
	 * @param array{administrationId: string, fund: string} $of     The administration and the fund.
	 * @param array{0: string, 1: string}                   $period The first and last day of the period.
	 *
	 * @return array<string, mixed>|null
	 */
	private function schemeFor(array $of, array $period): array|null {
		$found = null;
		foreach ($this->gateway->findFiltered('PensionScheme', $of) as $scheme) {
			if (self::covers(span: [(string)($scheme['validFrom'] ?? ''), (string)($scheme['validUntil'] ?? '')], period: $period) === false) {
				continue;
			}

			if ($found === null || (string)($scheme['validFrom'] ?? '') > (string)($found['validFrom'] ?? '')) {
				$found = $scheme;
			}
		}

		return $found;
	}//end schemeFor()

	/**
	 * The employees with a PensionParticipation in the fund during the
	 * period: the employees in the scheme, the only ones the delivery reports.
	 *
	 * @param string                      $fund   The filing's fund.
	 * @param array{0: string, 1: string} $period The first and last day of the period.
	 *
	 * @return array<string, true> The employee ids, as keys.
	 *
	 * @spec openspec/changes/filings-pension-upa-message/specs/pension-upa-message/spec.md#REQ-PUM-001
	 */
	private function participants(string $fund, array $period): array {
		$participants = [];
		foreach ($this->gateway->findFiltered('PensionParticipation', ['fund' => $fund]) as $participation) {
			$span = [substr((string)($participation['startDate'] ?? ''), 0, 10), substr((string)($participation['endDate'] ?? ''), 0, 10)];
			if (self::covers(span: $span, period: $period) === true) {
				$participants[(string)($participation['employeeId'] ?? '')] = true;
			}
		}

		return $participants;
	}//end participants()

	/**
	 * The run the filing names, when it is approved, posted or paid.
	 *
	 * @param string $runId The PayrollRun id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function approvedRun(string $runId): ?array {
		if ($runId === '') {
			return null;
		}

		$run = $this->gateway->findObjectData($runId, 'PayrollRun');
		if ($run === null || in_array((string)($run['status'] ?? ''), self::FILED_RUN_STATES, true) === false) {
			return null;
		}

		$run['id'] = (string)($run['id'] ?? $runId);
		return $run;
	}//end approvedRun()

	/**
	 * The contract covering the period, the latest started when several do.
	 *
	 * @param string                      $employeeId The employee.
	 * @param array{0: string, 1: string} $period     The first and last day of the period.
	 *
	 * @return array<string, mixed>
	 */
	private function contractOf(string $employeeId, array $period): array {
		$covering = [];
		foreach ($this->gateway->findFiltered('EmploymentContract', ['employeeId' => $employeeId]) as $contract) {
			$start = (string)($contract['startDate'] ?? '');
			if (self::covers(span: [$start, (string)($contract['endDate'] ?? '')], period: $period) === true) {
				$covering[$start . '|' . (string)($contract['id'] ?? '')] = $contract;
			}
		}

		krsort($covering);
		return (array_values($covering)[0] ?? []);
	}//end contractOf()

	/**
	 * Whether a dated span overlaps the period; an empty end is open.
	 *
	 * @param array{0: string, 1: string} $span   The first day, Y-m-d, and the last day, Y-m-d, or ''.
	 * @param array{0: string, 1: string} $period The first and last day of the period.
	 *
	 * @return bool
	 */
	private static function covers(array $span, array $period): bool {
		[$from, $until] = $span;

		return $from !== '' && $from <= $period[1] && ($until === '' || $until >= $period[0]);
	}//end covers()

	/**
	 * The first and last day of a `YYYY-MM` period, or null when it is not one.
	 *
	 * @param string $period The period.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private static function periodDates(string $period): ?array {
		if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period) !== 1) {
			return null;
		}

		$first = $period . '-01';
		return [$first, date('Y-m-t', (int)strtotime($first))];
	}//end periodDates()

	/**
	 * A blocking finding about the filing.
	 *
	 * @param string $kind    What is missing.
	 * @param string $problem The sentence the filing shows.
	 *
	 * @return array{kind: string, severity: string, employeeId: string, problem: string}
	 */
	private static function finding(string $kind, string $problem): array {
		return ['kind' => $kind, 'severity' => 'blocking', 'employeeId' => '', 'problem' => $problem];
	}//end finding()

	/**
	 * A finding about one employee.
	 *
	 * @param array{kind: string, severity: string, employeeId: string, problem: string} $finding    The finding.
	 * @param string                                                                     $employeeId The employee.
	 *
	 * @return array{kind: string, severity: string, employeeId: string, problem: string}
	 */
	private static function forEmployee(array $finding, string $employeeId): array {
		$finding['employeeId'] = $employeeId;

		return $finding;
	}//end forEmployee()
}//end class
