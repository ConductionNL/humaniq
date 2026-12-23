<?php

/**
 * Finds and clears the approvals an import stamped on historic leave.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateTimeImmutable;
use Exception;
use OCA\Humaniq\Support\ProcessFieldRepairScope;

/**
 * Clears `approvedBy`, `approvedAt` and the one decision a historic import
 * stamped as if the importing account approved the request now.
 *
 * A request counts only when every sign holds: it was never submitted
 * (`submittedAt` is empty, and an approval through the lifecycle always
 * passes `submit`, which stamps it), it is approved by the given account,
 * and it carries an approved decision by that account at exactly
 * `approvedAt` (compared as instants at second precision, since the
 * stored values can differ only in format, `Z` against `+00:00`). A real human approval was always submitted first, so it is
 * never touched.
 *
 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-never-invents-an-approval-req-lvm-h02
 */
class LeaveImportApprovalRepair {

	/**
	 * Constructor.
	 *
	 * @param HoursRegisterGateway    $gateway Reads and writes the leave requests.
	 * @param ProcessFieldRepairScope $scope   Lets the write past the stamp listener.
	 */
	public function __construct(
		private readonly HoursRegisterGateway $gateway,
		private readonly ProcessFieldRepairScope $scope,
	) {
	}//end __construct()

	/**
	 * The leave requests whose approval the import stamped for this account.
	 *
	 * @param string $by The importing account, for example admin.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-never-invents-an-approval-req-lvm-h02
	 */
	public function candidates(string $by): array {
		$rows = $this->gateway->loadAll('LeaveRequest');

		return array_values(array_filter($rows, static fn (array $row): bool => self::isImportStamp(row: $row, by: $by)));
	}//end candidates()

	/**
	 * Clear the stamp on each candidate.
	 *
	 * @param array<int, array<string, mixed>> $rows The candidates.
	 * @param string                           $by   The importing account.
	 *
	 * @return int How many were written.
	 *
	 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-never-invents-an-approval-req-lvm-h02
	 */
	public function apply(array $rows, string $by): int {
		foreach ($rows as $row) {
			$payload = self::cleared(row: $row, by: $by);
			$this->scope->run(fn () => $this->gateway->save($payload, 'LeaveRequest', (string)($row['id'] ?? '')));
		}

		return count($rows);
	}//end apply()

	/**
	 * Whether every sign of an import stamp holds.
	 *
	 * @param array<string, mixed> $row The leave request.
	 * @param string               $by  The importing account.
	 *
	 * @return bool
	 */
	public static function isImportStamp(array $row, string $by): bool {
		if (empty($row['submittedAt']) === false || ($row['approvedBy'] ?? null) !== $by || empty($row['approvedAt']) === true) {
			return false;
		}

		return self::stampDecision(row: $row, by: $by) !== null;
	}//end isImportStamp()

	/**
	 * The index of the approved decision by the account at the same second as approvedAt, or null.
	 *
	 * @param array<string, mixed> $row The leave request.
	 * @param string               $by  The importing account.
	 *
	 * @return int|null
	 */
	private static function stampDecision(array $row, string $by): ?int {
		foreach ((array)($row['decisions'] ?? []) as $index => $decision) {
			$decision = (array)$decision;
			if (($decision['by'] ?? null) === $by && ($decision['decision'] ?? null) === 'approved' && self::sameSecond(first: ($decision['at'] ?? null), second: $row['approvedAt']) === true) {
				return (int)$index;
			}
		}

		return null;
	}//end stampDecision()

	/**
	 * Whether two timestamps name the same instant at second precision, whatever their format.
	 *
	 * @param mixed $first A timestamp, for example 2026-12-22T14:31:46Z.
	 * @param mixed $second A timestamp, for example 2026-12-22T14:31:46+00:00.
	 *
	 * @return bool False when either one is not a readable timestamp.
	 *
	 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-never-invents-an-approval-req-lvm-h02
	 */
	public static function sameSecond(mixed $first, mixed $second): bool {
		$instant = self::epoch(value: $first);

		return $instant !== null && $instant === self::epoch(value: $second);
	}//end sameSecond()

	/**
	 * The Unix second a timestamp names, or null when it is not one.
	 *
	 * @param mixed $value The timestamp.
	 *
	 * @return int|null
	 */
	private static function epoch(mixed $value): ?int {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return (new DateTimeImmutable($value))->getTimestamp();
		} catch (Exception) {
			return null;
		}
	}//end epoch()

	/**
	 * The request with the stamp cleared: no approver, no time, without that one decision.
	 *
	 * @param array<string, mixed> $row The leave request.
	 * @param string               $by  The importing account.
	 *
	 * @return array<string, mixed>
	 */
	public static function cleared(array $row, string $by): array {
		$decisions = (array)($row['decisions'] ?? []);
		unset($decisions[self::stampDecision(row: $row, by: $by)]);

		return array_merge($row, ['approvedBy' => null, 'approvedAt' => null, 'decisions' => array_values($decisions)]);
	}//end cleared()
}//end class
