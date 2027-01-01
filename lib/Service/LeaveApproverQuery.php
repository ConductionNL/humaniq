<?php

/**
 * Humaniq LeaveApproverQuery
 *
 * Which employee's leave approvers are asked for, on which day, over which org lookups.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/leave-approver-group-per-team/specs/leave-approval-steps/spec.md#requirement-a-team-shall-name-the-group-whose-members-approve-its-leave-requests-req-las-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * The input of LeaveApproverGroups::approversOf.
 *
 * @spec openspec/changes/leave-approver-group-per-team/specs/leave-approval-steps/spec.md#requirement-a-team-shall-name-the-group-whose-members-approve-its-leave-requests-req-las-010
 */
final class LeaveApproverQuery {

	/**
	 * Constructor.
	 *
	 * @param string $employeeId The employee.
	 * @param string $onDate     The day, YYYY-MM-DD.
	 * @param array{assignments: array<string, array<int, array<string, mixed>>>, units: array<string, array<string, mixed>>, employees: array<string, array<string, mixed>>, complete?: bool} $indexes The org lookups.
	 */
	public function __construct(
		public readonly string $employeeId,
		public readonly string $onDate,
		public readonly array $indexes,
	) {
	}//end __construct()
}//end class
