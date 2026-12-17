<?php

/**
 * Roster Assignment Projection Listener
 *
 * Writes a `RosterAssignment`'s planned-clock fields when the assignment is
 * written (rostering REQ-ROST-003): `plannedStart`/`plannedEnd`/
 * `plannedBreakMinutes` are composed from the assignment's `date` and its
 * `Shift`, and `userId` is copied from the employee's `nextcloudUserId`.
 *
 * A new assignment is always projected. An update re-projects only when the
 * assignment's own `date` or `shiftId` changes, or when it carries no
 * projection yet, so a later edit of the `Shift` leaves a published plan as
 * it was.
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
 * @spec openspec/specs/rostering/spec.md#REQ-ROST-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\Humaniq\Service\RosterAssignmentProjectionService;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Projects a shift onto a roster assignment's date when the assignment is written.
 *
 * @spec openspec/specs/rostering/spec.md#REQ-ROST-003
 *
 * @template-implements IEventListener<Event>
 */
class RosterAssignmentProjectionListener implements IEventListener {

	/**
	 * Lower-cased slug of the roster assignment schema.
	 */
	public const SLUG = 'rosterassignment';

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $records Reads the shift and the employee.
	 * @param LoggerInterface      $logger  The logger.
	 *
	 * @spec openspec/specs/rostering/spec.md#REQ-ROST-003
	 */
	public function __construct(
		private readonly RecordStoreInterface $records,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Project a new assignment, or an assignment whose date or shift changed.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rostering/spec.md#REQ-ROST-003
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->handleCreating(event: $event);
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->handleUpdating(event: $event);
		}
	}//end handle()

	/**
	 * Stamp a new assignment with its projection and its user.
	 *
	 * @param ObjectCreatingEvent $event The event.
	 *
	 * @return void
	 */
	private function handleCreating(ObjectCreatingEvent $event): void {
		$assignment = ($event->getObject()->getObject() ?? []);
		$stamp = array_merge($this->projection(assignment: $assignment), $this->userStamp(assignment: $assignment));
		if ($stamp !== []) {
			$event->setModifiedData($stamp);
		}
	}//end handleCreating()

	/**
	 * Stamp an updated assignment with what changed in its projection and its user.
	 *
	 * @param ObjectUpdatingEvent $event The event.
	 *
	 * @return void
	 */
	private function handleUpdating(ObjectUpdatingEvent $event): void {
		$assignment = ($event->getNewObject()->getObject() ?? []);
		$old = ($event->getOldObject()?->getObject() ?? []);
		$stamp = $this->userStamp(assignment: $assignment);
		if ($this->needsProjection(assignment: $assignment, old: $old) === true) {
			$stamp = array_merge($this->projection(assignment: $assignment), $stamp);
		}

		$changed = array_diff_assoc(array_map('strval', $stamp), array_map('strval', array_intersect_key($assignment, $stamp)));
		if ($changed !== []) {
			$event->setModifiedData(array_intersect_key($stamp, $changed));
		}
	}//end handleUpdating()

	/**
	 * Whether an updated assignment is projected again: its date or shift
	 * changed, or it carries no projection yet.
	 *
	 * @param array<string, mixed> $assignment The assignment as it will be saved.
	 * @param array<string, mixed> $old        The stored assignment.
	 *
	 * @return bool
	 */
	private function needsProjection(array $assignment, array $old): bool {
		foreach (['date', 'shiftId'] as $key) {
			if ((string)($assignment[$key] ?? '') !== (string)($old[$key] ?? '')) {
				return true;
			}
		}

		return trim((string)($assignment['plannedStart'] ?? '')) === ''
			|| trim((string)($assignment['plannedEnd'] ?? '')) === '';
	}//end needsProjection()

	/**
	 * The shift's times on the assignment's date, or nothing when the shift
	 * cannot be read or does not project.
	 *
	 * @param array<string, mixed> $assignment The assignment.
	 *
	 * @return array<string, string|float|null>
	 */
	private function projection(array $assignment): array {
		$shiftId = (string)($assignment['shiftId'] ?? '');
		$date = (string)($assignment['date'] ?? '');
		if ($shiftId === '' || $date === '') {
			return [];
		}

		$shift = $this->readRecord(id: $shiftId, schema: 'Shift');
		if ($shift === null) {
			return [];
		}

		return self::whole(projected: (new RosterAssignmentProjectionService())->projectShift(shift: $shift, date: substr($date, 0, 10)));
	}//end projection()

	/**
	 * The projection, or nothing when it lacks a start or an end.
	 *
	 * @param array<string, string|float|null> $projected The shift's times on the date.
	 *
	 * @return array<string, string|float|null>
	 */
	private static function whole(array $projected): array {
		return ($projected['plannedStart'] === null || $projected['plannedEnd'] === null) ? [] : $projected;
	}//end whole()

	/**
	 * The employee's Nextcloud account, copied onto the assignment.
	 *
	 * @param array<string, mixed> $assignment The assignment.
	 *
	 * @return array<string, string>
	 */
	private function userStamp(array $assignment): array {
		$employeeId = (string)($assignment['employeeId'] ?? '');
		if ($employeeId === '') {
			return [];
		}

		$employee = $this->readRecord(id: $employeeId, schema: 'Employee');
		$userId = (string)($employee['nextcloudUserId'] ?? '');
		if ($userId === '') {
			return [];
		}

		return ['userId' => $userId];
	}//end userStamp()

	/**
	 * A record of the register, or null when it cannot be read (logged, never thrown).
	 *
	 * @param string $id     The record id.
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readRecord(string $id, string $schema): ?array {
		try {
			return $this->records->findObjectData($id, $schema);
		} catch (\Throwable $e) {
			$this->logger->warning('humaniq: the '.strtolower($schema).' of a roster assignment could not be read', ['exception' => $e->getMessage()]);
			return null;
		}
	}//end readRecord()
}//end class
