<?php

/**
 * Humaniq Leave Request Process Stamp Listener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pre-save stamping of a leave request's process fields, mirroring
 * TimesheetProcessStampListener. On create the request starts as a draft with
 * empty process fields. On update the stored `submittedAt`, `approvedBy`,
 * `approvedAt` and `decisions` are restored against client input, and the
 * lifecycle edge in the write is stamped from the session user and the clock.
 * A create inside OpenRegister's historic-import scope keeps the state and
 * process fields it carries (REQ-LVM-H01).
 *
 * Update edges:
 *
 * | edge                               | stamps                                                   |
 * |------------------------------------|----------------------------------------------------------|
 * | to `submitted`                     | `submittedAt`; clears `approvedBy` and `approvedAt`      |
 * | `submitted` to `manager-approved`  | appends the manager's decision; `coverageWarningAccepted`|
 * | to `approved`                      | `approvedBy`, `approvedAt`; appends the step's decision; |
 * |                                    | `coverageWarningAccepted`                                |
 * | to `rejected`                      | `approvedBy`, `approvedAt`, `rejectionReason`; appends   |
 *
 * `decisions` is never cleared, so a resubmitted request keeps its history.
 * `coverageWarningAccepted` is the coverage warning the approver could read on
 * the request when they approved it, composed by LeaveCoverageWarning exactly
 * as `GET /api/leave/coverage` shows it, or null when there was none
 * (REQ-LVM-S02). It warns and never refuses: when the warning cannot be
 * composed the approval still lands, with nothing recorded.
 * The only client values accepted are the decision remark (`decisionRemark`,
 * not stored on its own) and `rejectionReason`.
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leave-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Kernel\Contracts\LeaveCoverageWarningInterface;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Support\HistoricImportScope;
use OCA\Humaniq\Support\ProcessFieldRepairScope;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stamps who decided a leave request, and when, inside the carrying write.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/leave-management/spec.md
 */
class LeaveRequestProcessStampListener implements IEventListener {

	use StampsProcessFields;

	/**
	 * The warning logged when stamping throws.
	 */
	private const STAMP_FAILURE = 'humaniq: LeaveRequestProcessStampListener could not stamp a LeaveRequest write';

	/**
	 * The user-facing message a write is refused with when stamping throws.
	 */
	private const STAMP_REFUSAL = 'De verlofaanvraag kon niet worden verwerkt; probeer het later opnieuw.';

	public const LEAVE_REQUEST_SLUG = 'leaverequest';

	/**
	 * Fields only the server writes.
	 */
	public const PROCESS_FIELDS = ['submittedAt', 'approvedBy', 'approvedAt', 'rejectionReason', 'decisions', 'coverageWarningAccepted'];

	/**
	 * Constructor.
	 *
	 * @param HoursRegisterGateway          $gateway     Resolves schema slugs and reads the stored request.
	 * @param IUserSession                  $userSession The deciding user.
	 * @param LoggerInterface               $logger      PSR logger.
	 * @param LeaveCoverageWarningInterface $coverage    The coverage warning an approval accepts (REQ-LVM-S02).
	 * @param HistoricImportScope           $historic    Whether OpenRegister runs a historic import (REQ-LVM-H01).
	 * @param ProcessFieldRepairScope|null $repair     While a repair writes, the stamps are left alone (REQ-LVM-H02).
	 */
	public function __construct(
		private readonly HoursRegisterGateway $gateway,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly LeaveCoverageWarningInterface $coverage,
		private readonly HistoricImportScope $historic,
		private readonly ?ProcessFieldRepairScope $repair = null,
	) {
	}//end __construct()

	/**
	 * Handle an ObjectCreatingEvent or ObjectUpdatingEvent.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$this->stampOrRefuse(event: $event);
	}//end handle()

	/**
	 * A new request starts as a draft with empty process fields, unless a
	 * historic import carries its own state (REQ-LVM-H01).
	 *
	 * @param \OCA\OpenRegister\Event\ObjectCreatingEvent $event The event.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) Called from StampsProcessFields::stampOrRefuse().
	 */
	private function stampCreating(\OCA\OpenRegister\Event\ObjectCreatingEvent $event): void {
		$entity = $event->getObject();
		if ($this->isLeaveRequest(entity: $entity) === false || $this->historic->isActive() === true) {
			return;
		}

		$modified = ['status' => 'draft', 'decisions' => []];
		foreach (['submittedAt', 'approvedBy', 'approvedAt', 'rejectionReason', 'coverageWarningAccepted'] as $field) {
			$modified[$field] = null;
		}

		$event->setModifiedData($modified);
	}//end stampCreating()

	/**
	 * Restore the stored process fields and stamp the edge.
	 *
	 * @param \OCA\OpenRegister\Event\ObjectUpdatingEvent $event The event.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) Called from StampsProcessFields::stampOrRefuse().
	 */
	private function stampUpdating(\OCA\OpenRegister\Event\ObjectUpdatingEvent $event): void {
		$entity = $event->getNewObject();
		if ($this->isLeaveRequest(entity: $entity) === false || $this->repair?->isActive() === true) {
			return;
		}

		$stored = $event->getOldObject()?->getObject();
		if (is_array($stored) === false) {
			$stored = $this->gateway->findObjectData((string)$entity->getUuid(), 'LeaveRequest');
		}

		if ($stored === null) {
			// Without the stored values the history cannot be kept: refuse
			// rather than let a possibly tampered write through.
			$this->refuse(event: $event, message: 'De verlofaanvraag kon niet worden geladen; de wijziging is niet opgeslagen.');
			return;
		}

		$event->setModifiedData($this->updatedProcessFields(incoming: ($entity->getObject() ?? []), stored: $stored));
	}//end stampUpdating()

	/**
	 * The process fields after an update: a historic import moves the state
	 * but keeps the stored fields, so no approver, time or decision is invented
	 * for the acting user; any other write is stamped.
	 *
	 * @param array<string, mixed> $incoming The written request.
	 * @param array<string, mixed> $stored   The request as stored.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/leave-management/spec.md
	 */
	private function updatedProcessFields(array $incoming, array $stored): array {
		if ($this->historic->isActive() === true) {
			return $this->storedProcessFields(stored: $stored);
		}

		return $this->stampUpdate(incoming: $incoming, stored: $stored);
	}//end updatedProcessFields()

	/**
	 * The process fields as stored; decisions is always a list.
	 *
	 * @param array<string, mixed> $stored The request as stored.
	 *
	 * @return array<string, mixed>
	 */
	private function storedProcessFields(array $stored): array {
		$modified = [];
		foreach (self::PROCESS_FIELDS as $field) {
			$modified[$field] = ($stored[$field] ?? null);
		}

		if (is_array($modified['decisions']) === false) {
			$modified['decisions'] = [];
		}

		return $modified;
	}//end storedProcessFields()

	/**
	 * The process fields as they must be stored after this write.
	 *
	 * @param array<string, mixed> $incoming The written request.
	 * @param array<string, mixed> $stored   The request as stored.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/leave-management/spec.md
	 */
	public function stampUpdate(array $incoming, array $stored): array {
		$modified = $this->storedProcessFields(stored: $stored);

		$edge = $this->stampEdge(incoming: $incoming, stored: $stored);
		$decision = ($edge['decision'] ?? null);
		unset($edge['decision']);
		if ($decision !== null) {
			$modified['decisions'] = array_values([...$modified['decisions'], $this->decisionEntry(decision: $decision, incoming: $incoming)]);
		}

		return array_merge($modified, $edge);
	}//end stampUpdate()

	/**
	 * The stamps of a status change, with the decision to record under `decision`.
	 *
	 * @param array<string, mixed> $incoming The incoming payload.
	 * @param array<string, mixed> $stored   The stored request.
	 *
	 * @return array<string, mixed> Stamps to merge, and `decision` (`step`, `decision`) when a decision was made.
	 */
	private function stampEdge(array $incoming, array $stored): array {
		$to = $this->statusOf(request: $incoming);
		if ($this->statusOf(request: $stored) === $to) {
			return [];
		}

		if ($to === 'submitted') {
			return ['submittedAt' => $this->now(), 'approvedBy' => null, 'approvedAt' => null];
		}

		return $this->decisionEdge(incoming: $incoming, stored: $stored);
	}//end stampEdge()

	/**
	 * The stamps of a status change that records a decision: an approval, a verdict or a withdrawal.
	 *
	 * @param array<string, mixed> $incoming The incoming payload.
	 * @param array<string, mixed> $stored   The stored request.
	 *
	 * @return array<string, mixed> Stamps to merge, and `decision` when a decision was made.
	 */
	private function decisionEdge(array $incoming, array $stored): array {
		return match ($this->statusOf(request: $incoming)) {
			'manager-approved' => $this->managerApproval(incoming: $incoming, stored: $stored),
			'approved', 'rejected' => $this->verdict(incoming: $incoming, stored: $stored),
			'withdrawn' => ['decision' => ['step' => 'employee', 'decision' => 'withdrawn']],
			default => [],
		};
	}//end decisionEdge()

	/**
	 * The lowercase, trimmed status of a leave request payload.
	 *
	 * @param array<string, mixed> $request The request as incoming or stored.
	 *
	 * @return string
	 */
	private function statusOf(array $request): string {
		return strtolower(trim((string)($request['status'] ?? '')));
	}//end statusOf()

	/**
	 * The stamps of the manager's approval of a request that still needs HR.
	 *
	 * @param array<string, mixed> $incoming The incoming payload.
	 * @param array<string, mixed> $stored   The stored request.
	 *
	 * @return array<string, mixed>
	 */
	private function managerApproval(array $incoming, array $stored): array {
		return [
			'decision' => ['step' => 'manager', 'decision' => 'approved'],
			'coverageWarningAccepted' => $this->acceptedWarning(request: array_merge($stored, $incoming)),
		];
	}//end managerApproval()

	/**
	 * The stamps of a final approval or rejection, by the manager or, after the manager, by HR.
	 *
	 * @param array<string, mixed> $incoming The incoming payload, its status `approved` or `rejected`.
	 * @param array<string, mixed> $stored   The stored request.
	 *
	 * @return array<string, mixed>
	 */
	private function verdict(array $incoming, array $stored): array {
		$from = strtolower(trim((string)($stored['status'] ?? '')));
		$to   = strtolower(trim((string)($incoming['status'] ?? '')));
		$step = 'manager';
		if ($from === 'manager-approved') {
			$step = 'hr';
		}

		$stamps = [
			'approvedBy' => $this->userId(),
			'approvedAt' => $this->now(),
			'decision' => ['step' => $step, 'decision' => $to],
		];
		if ($to === 'rejected') {
			$stamps['rejectionReason'] = self::nullableTrim(value: ($incoming['rejectionReason'] ?? null));
		}

		if ($to === 'approved') {
			$stamps['coverageWarningAccepted'] = $this->acceptedWarning(request: array_merge($stored, $incoming));
		}

		return $stamps;
	}//end verdict()

	/**
	 * The coverage warning the approver accepts by approving, or null (REQ-LVM-S02).
	 *
	 * @param array<string, mixed> $request The request as it will be stored.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S02
	 */
	private function acceptedWarning(array $request): ?string {
		try {
			return $this->coverage->acceptedOnApproval(request: $request);
		} catch (Throwable $exception) {
			// A warning never refuses: the approval lands, unrecorded.
			$this->logger->warning(
				'humaniq: the coverage warning of a leave request could not be composed on approval',
				['exception' => $exception]
			);
			return null;
		}
	}//end acceptedWarning()

	/**
	 * One entry of the decision history: the step and decision, by whom, when, and the remark.
	 *
	 * @param array{step: string, decision: string} $decision The step and the decision.
	 * @param array<string, mixed>                  $incoming The incoming payload.
	 *
	 * @return array<string, mixed>
	 */
	private function decisionEntry(array $decision, array $incoming): array {
		$remark = self::nullableTrim(value: ($incoming['decisionRemark'] ?? ($incoming['rejectionReason'] ?? null)));
		if (in_array($decision['decision'], ['approved', 'withdrawn'], true) === true) {
			$remark = self::nullableTrim(value: ($incoming['decisionRemark'] ?? null));
		}

		return [
			'step' => $decision['step'],
			'decision' => $decision['decision'],
			'by' => (string)($this->userId() ?? ''),
			'at' => $this->now(),
			'remark' => $remark,
		];
	}//end decisionEntry()

	/**
	 * Whether the written object is a LeaveRequest.
	 *
	 * @param object $entity The written entity.
	 *
	 * @return bool
	 */
	private function isLeaveRequest(object $entity): bool {
		return strtolower($this->gateway->resolveSchemaSlug((string)$entity->getSchema())) === self::LEAVE_REQUEST_SLUG;
	}//end isLeaveRequest()

	/**
	 * The session user's id, or null.
	 *
	 * @return string|null
	 */
	private function userId(): ?string {
		return self::nullableTrim(value: $this->userSession->getUser()?->getUID());
	}//end userId()

}//end class
