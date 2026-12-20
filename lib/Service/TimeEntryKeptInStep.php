<?php

/**
 * TimeEntryKeptInStep
 *
 * Creates or updates a TimeEntry under the id a sibling app chose for it, so a
 * sync that books the same source record again keeps one entry in step with it
 * instead of adding another (REQ-TEC-013, REQ-TEC-014).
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
 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sibling-app-MAY-name-the-id-of-its-entry-to-keep-it-in-step-(REQ-TEC-013)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Support\ConvertsRowsToArrays;

/**
 * One booking under a caller-chosen id: created, updated or left alone.
 *
 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sibling-app-MAY-name-the-id-of-its-entry-to-keep-it-in-step-(REQ-TEC-013)
 */
final class TimeEntryKeptInStep {

	use ConvertsRowsToArrays;

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $store The hours process's door to OpenRegister.
	 */
	public function __construct(
		private readonly RecordStoreInterface $store,
	) {
	}//end __construct()

	/**
	 * Create the entry under the id, update it with the payload over its
	 * stored fields, or leave it when nothing differs.
	 *
	 * The save is the ordinary one, so the stamping listener refuses an update
	 * on a locked timesheet unless only `sourceStatus` changes (REQ-TEC-012).
	 *
	 * @param string               $entryId The caller-chosen uuid.
	 * @param array<string, mixed> $payload The entry's fields, without nulls.
	 *
	 * @return array{row: array<string, mixed>, created: bool, updated: bool}|null The entry and what happened, or null when the stored entry was not booked by an app (REQ-TEC-014).
	 *
	 * @throws \OCA\Humaniq\Listener\HoursWriteRefusedException When the save is refused.
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sibling-app-MAY-name-the-id-of-its-entry-to-keep-it-in-step-(REQ-TEC-013)
	 */
	public function write(string $entryId, array $payload): ?array {
		$stored = $this->store->findObjectData($entryId, TimeEntryRequestService::SLUG);
		if ($stored === null) {
			$row = $this->toArray($this->store->save($payload, TimeEntryRequestService::SLUG, $entryId));
			return ['row' => $row, 'created' => true, 'updated' => false];
		}

		if (in_array(($stored['origin'] ?? null), TimeEntryRequestService::ORIGINS, true) === false) {
			return null;
		}

		$current = array_diff_key($stored, ['@self' => true, 'id' => true]);
		$merged  = array_merge($current, $payload);
		if ($this->same(left: $merged, right: $current) === true) {
			return ['row' => $stored, 'created' => false, 'updated' => false];
		}

		$row = $this->toArray($this->store->save($merged, TimeEntryRequestService::SLUG, $entryId));
		return ['row' => $row, 'created' => false, 'updated' => true];
	}//end write()

	/**
	 * Mark the entry under the id with a source status, changing nothing else
	 * (REQ-TEC-012), so the mark passes a locked timesheet.
	 *
	 * @param string $entryId      The caller-chosen uuid.
	 * @param string $sourceStatus The source status.
	 *
	 * @return array{row: array<string, mixed>, created: bool, updated: bool}|null The entry and whether it changed, or null when no entry an app booked has the id.
	 *
	 * @throws \OCA\Humaniq\Listener\HoursWriteRefusedException When the save is refused.
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sync-MAY-mark-an-entry-by-its-id-alone-(REQ-TEC-016)
	 */
	public function mark(string $entryId, string $sourceStatus): ?array {
		$stored = $this->store->findObjectData($entryId, TimeEntryRequestService::SLUG);
		if ($stored === null || in_array(($stored['origin'] ?? null), TimeEntryRequestService::ORIGINS, true) === false) {
			return null;
		}

		if (($stored['sourceStatus'] ?? 'active') === $sourceStatus) {
			return ['row' => $stored, 'created' => false, 'updated' => false];
		}

		$marked = array_merge(array_diff_key($stored, ['@self' => true, 'id' => true]), ['sourceStatus' => $sourceStatus]);
		$row    = $this->toArray($this->store->save($marked, TimeEntryRequestService::SLUG, $entryId));
		return ['row' => $row, 'created' => false, 'updated' => true];
	}//end mark()

	/**
	 * Whether two bookings hold the same values, whatever their key order or
	 * number spelling (`2.5` against `"2.5"`).
	 *
	 * @param array<string, mixed> $left  One booking.
	 * @param array<string, mixed> $right The other.
	 *
	 * @return bool
	 */
	private function same(array $left, array $right): bool {
		ksort($left);
		ksort($right);

		return $left == $right;
	}//end same()
}//end class
