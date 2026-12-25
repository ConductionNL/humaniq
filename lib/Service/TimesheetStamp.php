<?php

/**
 * The payroll stamp a paid timesheet carries.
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
 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Builds and compares the stamp that names the run which paid a timesheet.
 *
 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-003
 */
final class TimesheetStamp {

	/**
	 * The stamp a timesheet should carry: this run's when paid, cleared otherwise.
	 *
	 * @param float|null         $credit The overtime credit paid, or null when not paid.
	 * @param array<int, string> $run    Run id and period.
	 *
	 * @return array<string, mixed>
	 */
	public function wanted(?float $credit, array $run): array {
		if ($credit === null) {
			return ['payrollRunId' => null, 'paidInPeriod' => null, 'overtimeCreditHours' => null];
		}

		return ['payrollRunId' => $run[0], 'paidInPeriod' => $run[1], 'overtimeCreditHours' => ($credit > 0.0 ? $credit : null)];
	}//end wanted()

	/**
	 * Whether the timesheet already carries the stamp.
	 *
	 * @param array<string, mixed> $timesheet The Timesheet.
	 * @param array<string, mixed> $stamp     The wanted stamp.
	 *
	 * @return bool
	 */
	public function carriedBy(array $timesheet, array $stamp): bool {
		return ($timesheet['payrollRunId'] ?? null) === $stamp['payrollRunId']
			&& ($timesheet['paidInPeriod'] ?? null) === $stamp['paidInPeriod']
			&& (float)($timesheet['overtimeCreditHours'] ?? null) === (float)$stamp['overtimeCreditHours'];
	}//end carriedBy()

}//end class
