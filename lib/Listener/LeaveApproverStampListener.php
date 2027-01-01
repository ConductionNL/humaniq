<?php

/**
 * Humaniq Leave Approver Stamp Listener
 *
 * Before a leave request is saved, stamps `approverUserIds` with the members of the
 * approver group of the employee's team. Nothing is taken from the incoming request, so a
 * client cannot name its own approvers. Fails closed: when the approvers cannot be
 * resolved the request carries none.
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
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

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\LeaveApproverGroups;
use OCA\Humaniq\Service\LeaveApproverQuery;
use OCA\Humaniq\Service\OrgLookups;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stamps the approvers of a leave request's team group on every save.
 *
 * @template-implements IEventListener<Event>
 *
 * @listener-placement inline correctness — the read and update rules of a leave request admit the
 *   group's members on this stamp, so a deferred stamp would leave the request without its approvers;
 *   bounded to one employee's placements and one group's members.
 *
 * @spec openspec/changes/leave-approver-group-per-team/specs/leave-approval-steps/spec.md#requirement-a-team-shall-name-the-group-whose-members-approve-its-leave-requests-req-las-010
 */
class LeaveApproverStampListener implements IEventListener {

	public const LEAVE_REQUEST_SLUG = 'leaverequest';

	/**
	 * Constructor.
	 *
	 * @param HoursRegisterGateway $gateway  Resolves the schema of the saved object.
	 * @param OrgLookups           $org      Reads the org lookups of the employee.
	 * @param LeaveApproverGroups  $groups   Resolves the group members.
	 * @param LoggerInterface      $logger   Records a failed resolution.
	 */
	public function __construct(
		private readonly HoursRegisterGateway $gateway,
		private readonly OrgLookups $org,
		private readonly LeaveApproverGroups $groups,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Stamp the leave request about to be saved.
	 *
	 * @param Event $event The pre-save event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/leave-approver-group-per-team/specs/leave-approval-steps/spec.md#requirement-a-team-shall-name-the-group-whose-members-approve-its-leave-requests-req-las-010
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent || $event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		$entity = ($event instanceof ObjectUpdatingEvent) ? $event->getNewObject() : $event->getObject();
		if ($this->isLeaveRequest(entity: $entity) === false) {
			return;
		}

		$employeeId = self::employeeIdOf(event: $event, entity: $entity);
		$event->setModifiedData(array_merge($event->getModifiedData(), ['approverUserIds' => $this->approversOf(employeeId: $employeeId)]));
	}//end handle()

	/**
	 * Whether the saved object is a leave request.
	 *
	 * @param object $entity The saved entity.
	 *
	 * @return bool
	 */
	private function isLeaveRequest(object $entity): bool {
		return strtolower($this->gateway->resolveSchemaSlug((string)$entity->getSchema())) === self::LEAVE_REQUEST_SLUG;
	}//end isLeaveRequest()

	/**
	 * The employee the request is for: the stored one on an update, else the written one.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-save event.
	 * @param ObjectEntity                            $entity The saved entity.
	 *
	 * @return string
	 */
	private static function employeeIdOf(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): string {
		$stored = ($event instanceof ObjectUpdatingEvent) ? ($event->getOldObject()?->getObject() ?? []) : [];

		return trim((string)($stored['employeeId'] ?? ($entity->getObject()['employeeId'] ?? '')));
	}//end employeeIdOf()

	/**
	 * The approvers of the employee's team group today, or none when they cannot be resolved.
	 *
	 * @param string $employeeId The employee the request is for.
	 *
	 * @return list<string>
	 */
	private function approversOf(string $employeeId): array {
		try {
			$indexes = $this->org->readFor(employeeId: $employeeId);
			if ($indexes['complete'] === false) {
				return [];
			}

			return $this->groups->approversOf(query: new LeaveApproverQuery(employeeId: $employeeId, onDate: gmdate('Y-m-d'), indexes: $indexes));
		} catch (Throwable $e) {
			$this->logger->warning('humaniq: leave approvers not stamped', ['exception' => $e->getMessage()]);
			return [];
		}
	}//end approversOf()
}//end class
