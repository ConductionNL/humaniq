<?php

/**
 * TimeEntryRequestExtras
 *
 * Reads the optional fields of a TimeEntryRequestedEvent request that let a
 * syncing app keep its entries in step: the entry id it chose, the source
 * status, the Employee it already knows and the booking details it carries
 * (REQ-TEC-013, REQ-TEC-014).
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
 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-Only-an-entry-an-app-booked-can-be-kept-in-step-by-its-id-(REQ-TEC-014)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * The optional keep-in-step fields of a booking request, validated.
 *
 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-Only-an-entry-an-app-booked-can-be-kept-in-step-by-its-id-(REQ-TEC-014)
 */
final class TimeEntryRequestExtras {

	/**
	 * The source statuses a sibling app may give its booking (REQ-TEC-012).
	 *
	 * @var list<string>
	 */
	public const SOURCE_STATUSES = ['active', 'removed-in-tempo'];

	/**
	 * A UUID in its usual spelling.
	 *
	 * @var string
	 */
	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * The extras, or `['reason' => ...]` naming what is wrong.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return array<string, mixed> `id`, `employeeId`, `sourceStatus`, `billable`, `projectId`, `allocationKey` (null when absent), or the reason.
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-Only-an-entry-an-app-booked-can-be-kept-in-step-by-its-id-(REQ-TEC-014)
	 */
	public function read(array $request): array {
		$extras = [
			'id' => $this->text(value: ($request['id'] ?? null)),
			'employeeId' => $this->text(value: ($request['employeeId'] ?? null)),
			'sourceStatus' => $this->text(value: ($request['sourceStatus'] ?? null)),
			'billable' => ($request['billable'] ?? null),
			'projectId' => $this->text(value: ($request['projectId'] ?? null)),
			'allocationKey' => $this->text(value: ($request['allocationKey'] ?? null)),
		];

		$reason = match (true) {
			$this->uuidOrNull(value: $extras['id']) === false => 'Het id van de boeking is een uuid.',
			$this->uuidOrNull(value: $extras['employeeId']) === false => 'Het id van de medewerker is een uuid.',
			$extras['sourceStatus'] !== null && in_array($extras['sourceStatus'], self::SOURCE_STATUSES, true) === false => 'De bronstatus is active of removed-in-tempo.',
			$extras['billable'] !== null && is_bool($extras['billable']) === false => 'Declarabel is waar of onwaar.',
			default => null,
		};
		if ($reason !== null) {
			return ['reason' => $reason];
		}

		return $extras;
	}//end read()

	/**
	 * Whether the value is absent or a UUID.
	 *
	 * @param string|null $value The value.
	 *
	 * @return bool
	 */
	private function uuidOrNull(?string $value): bool {
		return $value === null || preg_match(self::UUID, $value) === 1;
	}//end uuidOrNull()

	/**
	 * A trimmed string, or null when blank or not a string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function text(mixed $value): ?string {
		if (is_string($value) === false && is_numeric($value) === false) {
			return null;
		}

		$value = trim((string)$value);

		return ($value === '' ? null : $value);
	}//end text()
}//end class
