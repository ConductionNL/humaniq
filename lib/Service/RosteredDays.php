<?php

/**
 * Humaniq RosteredDays
 *
 * Reads roster assignments into RosteredDay value objects for the cross-checks.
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
 * @spec openspec/specs/rostering/spec.md#REQ-ROST-C05
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Turns a RosterAssignment row into the rostered day it describes.
 *
 * @spec openspec/specs/rostering/spec.md#REQ-ROST-C05
 */
final class RosteredDays {

	/**
	 * The rostered day of an assignment, or null when it names no employee or date.
	 *
	 * @param array<string, mixed> $assignment The RosterAssignment.
	 *
	 * @return RosteredDay|null
	 *
	 * @spec openspec/specs/rostering/spec.md#REQ-ROST-C05
	 */
	public function read(array $assignment): ?RosteredDay {
		$day = new RosteredDay();
		$day->employeeId = trim((string)($assignment['employeeId'] ?? ''));
		$day->date = substr(trim((string)($assignment['date'] ?? '')), 0, 10);
		if ($day->employeeId === '' || $day->date === '') {
			return null;
		}

		$day->assignmentId = trim((string)($assignment['id'] ?? ($assignment['@self']['id'] ?? '')));

		return $day;
	}//end read()
}//end class
