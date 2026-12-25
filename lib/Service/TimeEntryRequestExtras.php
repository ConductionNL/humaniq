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
		$extras = ['billable' => ($request['billable'] ?? null)];
		foreach (['id', 'employeeId', 'sourceStatus', 'projectId', 'allocationKey'] as $key) {
			$extras[$key] = $this->text(value: ($request[$key] ?? null));
		}

		$reason = $this->reasonFor(extras: $extras);
		if ($reason !== null) {
			return ['reason' => $reason];
		}

		return $extras;
	}//end read()

	/**
	 * Whether the request only marks an entry by its id (REQ-TEC-016): `id` and
	 * `sourceStatus`, without a day or hours.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sync-MAY-mark-an-entry-by-its-id-alone-(REQ-TEC-016)
	 */
	public function isMark(array $request): bool {
		return isset($request['id'], $request['sourceStatus']) === true && isset($request['date']) === false && isset($request['hours']) === false;
	}//end isMark()

	/**
	 * A trimmed string, or null when blank or not a string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-background-sync-MAY-name-the-Employee-and-the-booking-details-(REQ-TEC-015)
	 */
	public function text(mixed $value): ?string {
		if (is_string($value) === false && is_numeric($value) === false) {
			return null;
		}

		$value = trim((string)$value);

		return ($value === '' ? null : $value);
	}//end text()

	/**
	 * What is wrong with the extras, or null.
	 *
	 * @param array<string, mixed> $extras The extras.
	 *
	 * @return string|null The reason.
	 */
	private function reasonFor(array $extras): ?string {
		$checks = [
			'id' => [fn (mixed $value): bool => preg_match(self::UUID, (string)$value) === 1, 'Het id van de boeking is een uuid.'],
			'employeeId' => [fn (mixed $value): bool => preg_match(self::UUID, (string)$value) === 1, 'Het id van de medewerker is een uuid.'],
			'sourceStatus' => [fn (mixed $value): bool => in_array($value, self::SOURCE_STATUSES, true), 'De bronstatus is active of removed-in-tempo.'],
			'billable' => [fn (mixed $value): bool => is_bool($value), 'Declarabel is waar of onwaar.'],
		];
		foreach ($checks as $key => [$valid, $reason]) {
			if ($extras[$key] !== null && $valid($extras[$key]) === false) {
				return $reason;
			}
		}

		return null;
	}//end reasonFor()

	/**
	 * Whether the value is a real calendar day written as Y-m-d.
	 *
	 * @param string|null $date The value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	public function isDay(?string $date): bool {
		if ($date === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1) {
			return false;
		}

		return checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]);
	}//end isDay()
}//end class
