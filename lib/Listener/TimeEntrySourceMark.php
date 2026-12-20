<?php

/**
 * Humaniq TimeEntrySourceMark
 *
 * Recognises the one TimeEntry update the stamp listener lets through a
 * locked parent: an importer marking that the record an entry was imported
 * from is gone (sourceStatus `removed-in-tempo`), or back (`active`). The
 * hours, the day, the employee and the approval stay exactly as they are,
 * so the mark needs no guard and no restamping.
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
 * @spec openspec/changes/time-entry-source-status/specs/time-entry-capture/spec.md#Requirement:-An-importer-SHALL-mark-an-entry-whose-source-record-is-gone-(REQ-TEC-012)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

/**
 * Whether a TimeEntry write is only a source mark.
 *
 * @spec openspec/changes/time-entry-source-status/specs/time-entry-capture/spec.md#Requirement:-An-importer-SHALL-mark-an-entry-whose-source-record-is-gone-(REQ-TEC-012)
 */
final class TimeEntrySourceMark {

	/**
	 * Keys a source mark may differ in or that carry no booking data.
	 *
	 * @var array<string, true>
	 */
	private const IGNORED = ['sourceStatus' => true, '@self' => true, 'id' => true];

	/**
	 * Whether the stamp listener stands aside for this write.
	 *
	 * True for no TimeEntry write at all, and for an update whose only
	 * change is sourceStatus.
	 *
	 * @param TimeEntryWrite|null $write The write, or null for a foreign schema.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-false TimeEntryWrite $write
	 *
	 * @spec openspec/changes/time-entry-source-status/specs/time-entry-capture/spec.md#Requirement:-An-importer-SHALL-mark-an-entry-whose-source-record-is-gone-(REQ-TEC-012)
	 */
	public function standsAside(?TimeEntryWrite $write): bool {
		if ($write === null) {
			return true;
		}

		return $write->stored !== null && $this->onlyMark(incoming: $write->incoming, stored: $write->stored);
	}//end standsAside()

	/**
	 * Whether two payloads differ in sourceStatus and in nothing else.
	 *
	 * @param array<string, mixed> $incoming The incoming payload.
	 * @param array<string, mixed> $stored   The stored payload.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/time-entry-source-status/specs/time-entry-capture/spec.md#Requirement:-An-importer-SHALL-mark-an-entry-whose-source-record-is-gone-(REQ-TEC-012)
	 */
	private function onlyMark(array $incoming, array $stored): bool {
		$rest = array_diff_key($incoming, self::IGNORED);
		$storedRest = array_diff_key($stored, self::IGNORED);
		ksort($rest);
		ksort($storedRest);

		return $rest == $storedRest && ($incoming['sourceStatus'] ?? 'active') !== ($stored['sourceStatus'] ?? 'active');
	}//end onlyMark()
}//end class
