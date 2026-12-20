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

use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use Throwable;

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
	 * @param RecordStoreInterface $store   The hours process's door to OpenRegister.
	 * @param string               $entryId The caller-chosen uuid of the entry.
	 */
	public function __construct(
		private readonly RecordStoreInterface $store,
		private readonly string $entryId,
	) {
	}//end __construct()

	/**
	 * Create the entry under the id, update it with the payload over its
	 * stored fields, or leave it when nothing differs.
	 *
	 * The save is the ordinary one, so the stamping listener refuses an update
	 * on a locked timesheet unless only `sourceStatus` changes (REQ-TEC-012).
	 *
	 * @param array<string, mixed> $payload The entry's fields, without nulls.
	 *
	 * @return array<string, mixed> `row`, `id`, `created`, `updated`; or `refusal` [code, reason].
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sibling-app-MAY-name-the-id-of-its-entry-to-keep-it-in-step-(REQ-TEC-013)
	 */
	public function write(array $payload): array {
		return $this->guarded(write: fn (): ?array => $this->upsert(payload: $payload));
	}//end write()

	/**
	 * Mark the entry under the id with a source status, changing nothing else
	 * (REQ-TEC-012), so the mark passes a locked timesheet.
	 *
	 * @param string $sourceStatus The source status.
	 *
	 * @return array<string, mixed> `row`, `id`, `created`, `updated`; or `refusal` [code, reason].
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sync-MAY-mark-an-entry-by-its-id-alone-(REQ-TEC-016)
	 */
	public function mark(string $sourceStatus): array {
		return $this->guarded(write: fn (): ?array => $this->marked(sourceStatus: $sourceStatus));
	}//end mark()

	/**
	 * Run a write, turning a refused or failed save and an entry no app booked into a refusal.
	 *
	 * @param callable(): (array|null) $write The write; null when no entry an app booked has the id.
	 *
	 * @return array<string, mixed> The write's outcome with `id`, or `refusal` [code, reason].
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-Only-an-entry-an-app-booked-can-be-kept-in-step-by-its-id-(REQ-TEC-014)
	 */
	private function guarded(callable $write): array {
		try {
			$written = $write();
		} catch (HoursWriteRefusedException $refused) {
			return ['refusal' => ['refused', $refused->getMessage()]];
		} catch (Throwable) {
			return ['refusal' => ['unavailable', 'De urenboeking kon niet worden opgeslagen.']];
		}

		if ($written === null) {
			return ['refusal' => ['not-allowed', 'Deze urenboeking is niet door een app geboekt.']];
		}

		return $written + ['id' => $this->entryId];
	}//end guarded()

	/**
	 * Create, update or leave the entry.
	 *
	 * @param array<string, mixed> $payload The entry's fields.
	 *
	 * @return array{row: array<string, mixed>, created: bool, updated: bool}|null The outcome, or null for an entry no app booked.
	 */
	private function upsert(array $payload): ?array {
		$stored = $this->store->findObjectData($this->entryId, TimeEntryRequestService::SLUG);
		if ($stored === null) {
			return ['row' => $this->saved(payload: $payload), 'created' => true, 'updated' => false];
		}

		return $this->changed(stored: $stored, payload: $payload);
	}//end upsert()

	/**
	 * Set the source status on the stored entry.
	 *
	 * @param string $sourceStatus The source status.
	 *
	 * @return array{row: array<string, mixed>, created: bool, updated: bool}|null The outcome, or null for an entry no app booked.
	 */
	private function marked(string $sourceStatus): ?array {
		$stored = $this->store->findObjectData($this->entryId, TimeEntryRequestService::SLUG);
		if ($stored === null) {
			return null;
		}

		return $this->changed(stored: $stored, payload: ['sourceStatus' => $sourceStatus]);
	}//end marked()

	/**
	 * Save the payload over an app-booked entry's stored fields when that changes them.
	 *
	 * @param array<string, mixed> $stored  The stored row, answered when nothing changed.
	 * @param array<string, mixed> $payload The fields to set.
	 *
	 * @return array{row: array<string, mixed>, created: bool, updated: bool}|null The outcome, or null for an entry no app booked.
	 */
	private function changed(array $stored, array $payload): ?array {
		$current = $this->appBooked(stored: $stored);
		if ($current === null) {
			return null;
		}

		$next = array_merge($current, $payload);
		if ($this->normal(values: $next) === $this->normal(values: $current)) {
			return ['row' => $stored, 'created' => false, 'updated' => false];
		}

		return ['row' => $this->saved(payload: $next), 'created' => false, 'updated' => true];
	}//end changed()

	/**
	 * The fields in key order, with numbers as floats, so `2.5` and `"2.5"` compare equal.
	 *
	 * @param array<string, mixed> $values The fields.
	 *
	 * @return array<string, mixed> The comparable fields.
	 */
	private function normal(array $values): array {
		ksort($values);

		return array_map(static fn (mixed $value): mixed => (is_numeric($value) === true ? (float)$value : $value), $values);
	}//end normal()

	/**
	 * The stored fields of an entry an app booked (origin import or migration), or null.
	 *
	 * @param array<string, mixed> $stored The stored row.
	 *
	 * @return array<string, mixed>|null The fields without `@self` and `id`.
	 */
	private function appBooked(array $stored): ?array {
		if (in_array(($stored['origin'] ?? null), TimeEntryRequestService::ORIGINS, true) === false) {
			return null;
		}

		return array_diff_key($stored, ['@self' => true, 'id' => true]);
	}//end appBooked()

	/**
	 * Save through the ordinary save.
	 *
	 * @param array<string, mixed> $payload The fields.
	 *
	 * @return array<string, mixed> The saved row.
	 */
	private function saved(array $payload): array {
		return $this->toArray($this->store->save($payload, TimeEntryRequestService::SLUG, $this->entryId));
	}//end saved()
}//end class
