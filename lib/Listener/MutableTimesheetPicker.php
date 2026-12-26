<?php

/**
 * Mutable Timesheet Picker
 *
 * Picks the Timesheet of an employee and period that still accepts hours.
 *
 * @category Service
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
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

/**
 * Picks the Timesheet of an employee and period that still accepts hours.
 *
 * @spec openspec/specs/time-entry-capture/spec.md
 */
final class MutableTimesheetPicker {

	/**
	 * The id of the first candidate Timesheet still in a mutable state, or null when there is none.
	 *
	 * @param array<int, array<string, mixed>> $candidates The Timesheets of the employee and period.
	 * @param array<int, string>               $mutable    The states that still accept hours.
	 *
	 * @return string|null
	 *
	 * @throws HoursWriteRefusedException When every candidate is already submitted or approved.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md
	 */
	public static function idOf(array $candidates, array $mutable): ?string {
		foreach ($candidates as $candidate) {
			$status = strtolower(trim((string)($candidate['status'] ?? '')));
			if (in_array($status, $mutable, true) === true) {
				return (string)($candidate['id'] ?? $candidate['@self']['id'] ?? '');
			}
		}

		if (count($candidates) > 0) {
			throw new HoursWriteRefusedException(
				'De urenstaat voor deze periode is al ingediend of goedgekeurd. '
				. 'Laat de urenstaat heropenen voordat u uren voor deze periode boekt.'
			);
		}

		return null;

	}//end idOf()

}//end class
