<?php

/**
 * Department Leave Schedule Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One org unit's leave over a period, composed on read.
 *
 * WHY NOTHING IS STORED
 * ---------------------
 * A stored schedule is a second copy of the requests, and a copy drifts: a
 * withdrawn request keeps showing until something syncs, and the approver then
 * decides against a month that is not the month. Composing on read means a
 * withdrawal is gone from the next read with nothing in between (REQ-LVM-S01).
 *
 * WHAT A READER WHO MAY NOT SEE A REQUEST SEES
 * --------------------------------------------
 * That the person is unavailable in that period, and nothing else: no type, no
 * reason, no status. It is the boundary `leave-calendar-nc` already draws for
 * the Nextcloud calendar, and it is drawn here in the same shape so a colleague
 * planning a meeting learns availability without learning that somebody is on
 * zorgverlof.
 *
 * Which requests a reader may see is decided by the existing team-scope rules
 * and handed to this service as a list of ids. It deliberately makes no access
 * decision of its own: a view that invents its own scoping is a second answer
 * to a question `mss-team-scope` already answers.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leave-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateTimeImmutable;
use OCA\Humaniq\Kernel\Contracts\DepartmentLeaveScheduleServiceInterface;
use Override;

/**
 * Composes one org unit's leave schedule from the requests themselves.
 *
 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
 */
class DepartmentLeaveScheduleService implements DepartmentLeaveScheduleServiceInterface {

	/**
	 * The statuses that stand on a schedule.
	 *
	 * A draft is nobody's plan yet and a rejected or withdrawn request is not a
	 * plan any more, so neither takes a place on the month.
	 *
	 * @var array<int, string>
	 */
	public const SCHEDULED_STATUSES = ['submitted', 'approved'];

	/**
	 * Compose the schedule for one unit over a period.
	 *
	 * @param array<array<string, mixed>> $requests LeaveRequest objects, any employee and any status.
	 * @param array<int, string> $memberEmployeeIds The employees placed in this org unit.
	 * @param DateTimeImmutable $from First day of the period, inclusive.
	 * @param DateTimeImmutable $to Last day of the period, inclusive.
	 * @param array<int, string>|null $visibleRequestIds Ids the reader may see in full, or null when they may see them all.
	 *
	 * @return array<int, array<string, mixed>> The entries, in start-date order.
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	#[Override]
	public function compose(
		array $requests,
		array $memberEmployeeIds,
		DateTimeImmutable $from,
		DateTimeImmutable $to,
		?array $visibleRequestIds = null,
	): array {
		$members = array_flip(array_values($memberEmployeeIds));
		$window  = [$from->format('Y-m-d'), $to->format('Y-m-d')];
		$reader  = ['members' => $members, 'window' => $window, 'visible' => $visibleRequestIds];
		$standing = array_filter($requests, static fn (array $request): bool => self::isOnSchedule(request: $request, reader: $reader) === true);

		return self::inStartOrder(entries: $this->entriesOf(requests: array_values($standing), visibleRequestIds: $visibleRequestIds));
	}//end compose()

	/**
	 * One entry for each of the requests, in request order.
	 *
	 * @param array<array<string, mixed>> $requests          The member requests that stand in the window.
	 * @param array<int, string>|null     $visibleRequestIds Ids the reader may see in full, or null for all.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	private function entriesOf(array $requests, ?array $visibleRequestIds): array {
		return array_map(
			fn (array $request): array => $this->entry(request: $request, visibleRequestIds: $visibleRequestIds),
			$requests
		);
	}//end entriesOf()

	/**
	 * The entries sorted by start date, then employee.
	 *
	 * @param array<int, array<string, mixed>> $entries The composed entries.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	private static function inStartOrder(array $entries): array {
		usort(
			$entries,
			static function (array $a, array $b): int {
				return ([$a['startDate'], $a['employeeId']] <=> [$b['startDate'], $b['employeeId']]);
			}
		);

		return $entries;
	}//end inStartOrder()

	/**
	 * Whether a request is one of the unit's members'.
	 *
	 * @param array<string, mixed> $request The LeaveRequest.
	 * @param array<string, int>   $members The members' employee ids, as keys.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	private static function isMemberRequest(array $request, array $members): bool {
		$employeeId = trim((string)($request['employeeId'] ?? ''));

		return $employeeId !== '' && isset($members[$employeeId]) === true;
	}//end isMemberRequest()

	/**
	 * Whether a request is a member's, stands in the window and is shown to the reader.
	 *
	 * @param array<string, mixed> $request One LeaveRequest.
	 * @param array<string, mixed> $reader  The `members` flipped to keys, the `window` as two dates and the `visible` request ids or null.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	private static function isOnSchedule(array $request, array $reader): bool {
		return self::isMemberRequest(request: $request, members: $reader['members']) === true
			&& self::isScheduledIn(request: $request, window: $reader['window']) === true
			&& self::isShownTo(request: $request, visibleRequestIds: $reader['visible']) === true;
	}//end isOnSchedule()

	/**
	 * Whether the reader is shown this request at all.
	 *
	 * A colleague's request that is still only submitted is not shown to a reader
	 * who may not see it in full: it is not a plan yet, and redacting it would
	 * still tell them the person has asked for leave. Approved leave stays as
	 * unavailability.
	 *
	 * @param array<string, mixed> $request One LeaveRequest.
	 * @param array<int, string>|null $visibleRequestIds Ids the reader may see in full, or null for all.
	 *
	 * @return boolean Whether the request takes a place on the reader's schedule.
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	private static function isShownTo(array $request, ?array $visibleRequestIds): bool {
		if ($visibleRequestIds === null) {
			return true;
		}

		$id = trim((string)($request['id'] ?? ''));
		if (in_array($id, $visibleRequestIds, true) === true) {
			return true;
		}

		return trim((string)($request['status'] ?? '')) === 'approved';
	}//end isShownTo()

	/**
	 * Whether a request stands on a schedule and overlaps the window.
	 *
	 * @param array<string, mixed>        $request The LeaveRequest.
	 * @param array{0: string, 1: string} $window  The first and last day, Y-m-d.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	private static function isScheduledIn(array $request, array $window): bool {
		if (in_array(trim((string)($request['status'] ?? '')), self::SCHEDULED_STATUSES, true) === false) {
			return false;
		}

		$start = substr(trim((string)($request['startDate'] ?? '')), 0, 10);
		$end = substr(trim((string)($request['endDate'] ?? '')), 0, 10);

		return $start !== '' && $end !== '' && $start <= $window[1] && $end >= $window[0];
	}//end isScheduledIn()

	/**
	 * How many of a unit's members are at work on one date, given the
	 * schedule, and who is away.
	 *
	 * Counted over the same entries the schedule shows, redacted or not: an
	 * entry a reader may not see still takes its person off the floor, and a
	 * coverage count that ignored it would be wrong in the reader's favour.
	 *
	 * @param array<int, array<string, mixed>> $entries The composed entries.
	 * @param array<int, string> $memberEmployeeIds The employees placed in this org unit.
	 * @param DateTimeImmutable $date The date asked about.
	 *
	 * @return array{present: int, away: array<int, string>}
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S02
	 */
	public function presenceOn(array $entries, array $memberEmployeeIds, DateTimeImmutable $date): array {
		$away = self::awayOn(entries: $entries, day: $date->format('Y-m-d'));

		$members = array_values(array_unique(array_map('strval', $memberEmployeeIds)));
		$awayMembers = [];
		foreach ($members as $member) {
			if (isset($away[$member]) === true) {
				$awayMembers[] = $member;
			}
		}

		return [
			'present' => (count($members) - count($awayMembers)),
			'away' => $awayMembers,
		];
	}//end presenceOn()

	/**
	 * The employees whose leave entry covers the day.
	 *
	 * @param list<array<string, mixed>> $entries The leave entries.
	 * @param string                     $day     The day (Y-m-d).
	 *
	 * @return array<string, true> Employee id as key.
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S02
	 */
	private static function awayOn(array $entries, string $day): array {
		$away = [];
		foreach ($entries as $entry) {
			if ($entry['startDate'] <= $day && $entry['endDate'] >= $day) {
				$away[(string)$entry['employeeId']] = true;
			}
		}

		return $away;
	}//end awayOn()

	/**
	 * One entry, in full or redacted to availability.
	 *
	 * @param array<string, mixed> $request The LeaveRequest.
	 * @param array<int, string>|null $visibleRequestIds Ids the reader may see in full, or null for all.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	private function entry(array $request, ?array $visibleRequestIds): array {
		$id = trim((string)($request['id'] ?? ''));
		$entry = [
			'requestId' => $id,
			'employeeId' => trim((string)($request['employeeId'] ?? '')),
			'startDate' => substr(trim((string)($request['startDate'] ?? '')), 0, 10),
			'endDate' => substr(trim((string)($request['endDate'] ?? '')), 0, 10),
		];

		if ($visibleRequestIds !== null && in_array($id, $visibleRequestIds, true) === false) {
			// Unavailability and nothing further. The key is absent rather than
			// null: a null `leaveType` beside a redacted entry reads as "no
			// type recorded", which is a different and wrong statement.
			$entry['redacted'] = true;

			return $entry;
		}

		$entry['redacted'] = false;
		$entry['status'] = trim((string)($request['status'] ?? ''));
		$entry['leaveType'] = trim((string)($request['leaveType'] ?? ''));

		return $entry;
	}//end entry()
}//end class
