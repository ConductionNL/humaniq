<?php

/**
 * TimeEntryView
 *
 * The shape in which humaniq's time-entry seams answer a sibling app.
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * A stored TimeEntry row as both seams answer with it.
 *
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
 */
final class TimeEntryView {

	/**
	 * The fields of an entry the seams return.
	 *
	 * @var list<string>
	 */
	public const FIELDS = [
		'date',
		'hours',
		'userId',
		'employeeId',
		'description',
		'approvalState',
		'domainObjectType',
		'domainObjectRef',
	];

	/**
	 * The entry in the shape both seams answer with.
	 *
	 * @param array<string, mixed> $row The stored row.
	 * @param string               $id  The id asked for, when the row lacks one.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
	 */
	public function entryOf(array $row, string $id = ''): array {
		$own = $this->idOf(row: $row);
		$entry = ['id' => ($own !== '' ? $own : $id)];
		foreach (self::FIELDS as $field) {
			$entry[$field] = ($row[$field] ?? null);
		}

		if ($entry['hours'] !== null) {
			$entry['hours'] = (float)$entry['hours'];
		}

		return $entry;
	}//end entryOf()

	/**
	 * The uuid of a register row, wherever it carries it.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The uuid, or ''.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
	 */
	public function idOf(array $row): string {
		$self = ($row['@self'] ?? []);

		return trim((string)($row['id'] ?? ((is_array($self) === true ? ($self['id'] ?? '') : ''))));
	}//end idOf()
}//end class
