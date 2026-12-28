<?php

/**
 * Humaniq TimeEntrySlot
 *
 * The place a TimeEntry write belongs in: its employee, its month and the
 * timesheet it is stored under.
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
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
 * @spec openspec/changes/time-entry-follows-employee-and-month/specs/time-entry-capture/spec.md#Requirement:-A-time-entry-SHALL-follow-its-employee-and-month-to-the-right-timesheet-(REQ-TEC-020)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

/**
 * The employee, the month and the stored parent timesheet of one write.
 *
 * @spec openspec/changes/time-entry-follows-employee-and-month/specs/time-entry-capture/spec.md#Requirement:-A-time-entry-SHALL-follow-its-employee-and-month-to-the-right-timesheet-(REQ-TEC-020)
 */
final class TimeEntrySlot {

	/**
	 * Constructor.
	 *
	 * @param string $employeeId     The employee the write resolves to.
	 * @param string $period         The month the write books into, `YYYY-MM`.
	 * @param string $storedParentId The stored parent timesheet, or ''.
	 */
	public function __construct(
		public readonly string $employeeId,
		public readonly string $period,
		public readonly string $storedParentId = '',
	) {

	}//end __construct()

}//end class
