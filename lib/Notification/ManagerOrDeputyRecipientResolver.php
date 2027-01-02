<?php

/**
 * Manager Or Deputy Recipient Resolver
 *
 * The recipients of a "request submitted" notification
 * (self-service-approvals-inbox D3): the request's manager, from its stamped
 * managerUserId or else the org chart, and every deputy standing in for that
 * manager today, plus the members of the team's leave approver group stamped on
 * the request as approverUserIds. When nobody resolves, every member of the HR group is
 * notified instead, so the request does not sit unseen. The requester is never
 * a recipient. Nothing is stamped on
 * the request, so a deputy period that ends stops the notifications with it.
 *
 * Declared as `{kind: expression, resolver: <this FQCN>}` on the submitted
 * rules of LeaveRequest, Timesheet, Expense and LeaveTransaction;
 * OpenRegister resolves it from the server container.
 *
 * @category Notification
 * @package  OCA\Humaniq\Notification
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
 * @spec openspec/specs/approvals-inbox/spec.md#REQ-API-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Notification;

use OCA\Humaniq\Kernel\Contracts\ManagerDeputiesInterface;
use OCA\Humaniq\Service\HumaniqRoles;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientResolverInterface;
use OCP\IGroupManager;
use Override;

/**
 * The manager of a submitted request and their active deputies, or HR when there is no manager.
 *
 * @spec openspec/specs/approvals-inbox/spec.md#REQ-API-002
 */
class ManagerOrDeputyRecipientResolver implements RecipientResolverInterface {

	/**
	 * @param ManagerDeputiesInterface $deputies Managers and their deputies.
	 * @param IGroupManager            $groups   Holds the HR group, the fallback when no manager resolves.
	 */
	public function __construct(
		private readonly ManagerDeputiesInterface $deputies,
		private readonly IGroupManager $groups,
	) {

	}//end __construct()

	/**
	 * The uids to notify about this request.
	 *
	 * @param ObjectEntity $object The submitted request.
	 * @param array<string, mixed> $context Trigger extras (unused: the request decides).
	 *
	 * @return array<int, string>
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $context is part of OpenRegister's interface.
	 *
	 * @spec openspec/specs/approvals-inbox/spec.md#REQ-API-002
	 */
	#[Override]
	public function resolve(ObjectEntity $object, array $context): array {
		$request   = ($object->getObject() ?? []);
		$approvers = $this->deputies->approversOf(request: $request, today: gmdate('Y-m-d'));
		$approvers = $this->withGroupApprovers(approvers: $approvers, request: $request);
		if ($approvers !== []) {
			return $approvers;
		}

		return $this->hrMembersExcept(requester: trim((string)($request['userId'] ?? '')));
	}//end resolve()

	/**
	 * The approvers plus the members of the team's approver group stamped on the request.
	 *
	 * The requester is left out and nobody is listed twice.
	 *
	 * @param array<int, string>   $approvers The manager and deputies already resolved.
	 * @param array<string, mixed> $request   The submitted request.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/leave-approver-group-notify/specs/leave-approval-steps/spec.md
	 */
	private function withGroupApprovers(array $approvers, array $request): array {
		$stamped = $request['approverUserIds'] ?? [];
		if (is_array($stamped) === false) {
			return $approvers;
		}

		$requester = trim((string)($request['userId'] ?? ''));
		$uids      = array_map(static fn (mixed $uid): string => trim((string)$uid), $stamped);
		$uids      = array_filter($uids, static fn (string $uid): bool => $uid !== '' && $uid !== $requester);

		return array_values(array_unique(array_merge($approvers, $uids)));
	}//end withGroupApprovers()

	/**
	 * Every member of the HR group except the requester.
	 *
	 * @param string $requester The account that submitted the request, or an empty string.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/approvals-inbox/spec.md#REQ-API-002
	 */
	private function hrMembersExcept(string $requester): array {
		$group = $this->groups->get(HumaniqRoles::HR_GROUP);
		if ($group === null) {
			return [];
		}

		$uids = [];
		foreach ($group->getUsers() as $user) {
			$uid = $user->getUID();
			if ($uid !== $requester && in_array($uid, $uids, true) === false) {
				$uids[] = $uid;
			}
		}

		return $uids;
	}//end hrMembersExcept()

}//end class
