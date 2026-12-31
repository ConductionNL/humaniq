<?php

/**
 * The caller's running timer: starting one, stopping it, and finding it again.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A running timer IS a time entry. `startedAt` is set, `endedAt` is absent, and
 * `origin` says `timer`. There is no second store, no session key and no cached
 * flag, so there is nothing that can disagree with the row: every surface that
 * can read humaniq's register can see that an object is being worked on right
 * now, on any device the person happens to be using.
 *
 * WHY THE SERVER DECIDES "ONE TIMER PER USER". A guard in the widget is not a
 * guard. Two tabs, two objects, a reload part-way through a request, or a second
 * device each get past it, and each one writes another open row that no stop
 * will ever close. The constraint spans rows the caller never sends, so it is
 * resolved here, from the caller's identity.
 *
 * WHY NOTHING TAKES AN ENTRY ID. Every method resolves the entry from the
 * calling user rather than from an id in the request, so there is no reference
 * for a caller to swap for someone else's (ADR-005 Rule 3). `stop()` takes no
 * arguments at all.
 *
 * @category  Service
 * @package   OCA\Humaniq\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\RunningTimerServiceInterface;
use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use Override;
use Throwable;

/**
 * Starts, stops and resolves the calling user's single running timer.
 *
 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
 */
class RunningTimerService implements RunningTimerServiceInterface {

	use ConvertsRowsToArrays;

	/**
	 * The schema slug every timer entry is written to.
	 *
	 * @var string
	 */
	public const TIMEENTRY_SLUG = 'timeentry';

	/**
	 * The `origin` value marking an entry as a running timer.
	 *
	 * Equal to {@see TimeEntryHoursDeriver::ORIGIN_TIMER} and to the enum member
	 * on `TimeEntry`. The deriver reads it to tell a running timer apart from a
	 * finished booking that lost its end, so a drift between the three shows up
	 * as a timer that cannot be written.
	 *
	 * @var string
	 */
	public const ORIGIN_TIMER = TimeEntryHoursDeriver::ORIGIN_TIMER;

	/**
	 * Outcome: the timer was stopped and the entry now carries its hours.
	 *
	 * @var string
	 */
	public const STATUS_STOPPED = 'stopped';

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $gateway The hours process's door to OpenRegister.
	 * @param OrgLookupInterface   $people  Resolves the caller's Employee.
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
		private readonly OrgLookupInterface $people,
	) {
	}//end __construct()

	/**
	 * The caller's running timer entry, or null.
	 *
	 * Filters on the caller and the timer marker in the query, then keeps only
	 * the rows with no end. "No end" is checked in PHP on purpose: OpenRegister
	 * has no filter grammar for "this property is absent", and asking it for a
	 * null would filter on the literal instead.
	 *
	 * @param string $uid The calling user's Nextcloud id.
	 *
	 * @return array<string, mixed>|null The running entry, or null.
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-running-timer-survives-leaving-the-page
	 */
	#[Override]
	public function running(string $uid): ?array {
		$uid = trim($uid);
		if ($uid === '') {
			return null;
		}

		try {
			$rows = $this->gateway->findFiltered(
				self::TIMEENTRY_SLUG,
				[
					'userId' => $uid,
					'origin' => self::ORIGIN_TIMER,
				]
			);
		} catch (Throwable) {
			// A register that cannot be read is not a timer that is not
			// running. The caller renders its unknown state; it does not offer
			// a start that would write a second open row.
			throw new HoursWriteRefusedException('De lopende timer kon niet worden opgehaald.');
		}

		return self::newestOpen(rows: $rows);
	}//end running()

	/**
	 * The newest row without an end, or null when every row has ended.
	 *
	 * Newest first, so a pre-existing duplicate from before the one-timer
	 * guard existed resolves to the one the person most plausibly started.
	 *
	 * @param array<int, array<string, mixed>> $rows The caller's timer rows.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function newestOpen(array $rows): ?array {
		$open = array_values(
			array_filter($rows, static fn (array $row): bool => trim((string)($row['endedAt'] ?? '')) === '')
		);
		if ($open === []) {
			return null;
		}

		usort(
			$open,
			static fn (array $a, array $b): int => strcmp(
				(string)($b['startedAt'] ?? ''),
				(string)($a['startedAt'] ?? '')
			)
		);

		return $open[0];
	}//end newestOpen()

	/**
	 * Start a timer, against a host object or as a general timer.
	 *
	 * Writes only what an integration knows: the moment, the marker, and the
	 * host object's reference. Both halves of the reference empty starts a
	 * general timer, whose object the person links when they book the entry.
	 * Everything else on the entry, including the
	 * employee, the user and the parent timesheet, is stamped by
	 * {@see \OCA\Humaniq\Listener\TimeEntryStampListener} exactly as it is for a
	 * booking typed by hand.
	 *
	 * @param string $uid               The calling user's Nextcloud id.
	 * @param string $domainObjectType  The `<app>:<schema>` literal of the host object, or '' for a general timer.
	 * @param string $domainObjectRef   The host object's uuid, or '' for a general timer.
	 *
	 * @return array{status: string, entry?: array<string, mixed>, error?: string}
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
	 */
	#[Override]
	public function start(string $uid, string $domainObjectType, string $domainObjectRef): array {
		$uid = trim($uid);
		$domainObjectType = trim($domainObjectType);
		$domainObjectRef = trim($domainObjectRef);

		$refusal = $this->startRefusal(uid: $uid, host: ['type' => $domainObjectType, 'ref' => $domainObjectRef]);
		if ($refusal !== null) {
			return $refusal;
		}

		return ['status' => self::STATUS_RUNNING, 'entry' => $this->openEntry(domainObjectType: $domainObjectType, domainObjectRef: $domainObjectRef)];
	}//end start()

	/**
	 * Save a new open time entry, for a host object or without one.
	 *
	 * A general timer leaves both reference keys out rather than writing empty
	 * strings, so the entry reads exactly like a booking typed without an object.
	 *
	 * @param string $domainObjectType The `<app>:<schema>` literal of the host object, or ''.
	 * @param string $domainObjectRef  The host object's uuid, or ''.
	 *
	 * @return array<string, mixed> The saved entry.
	 */
	private function openEntry(string $domainObjectType, string $domainObjectRef): array {
		$entry = [
			'startedAt' => gmdate('c'),
			'origin' => self::ORIGIN_TIMER,
		];
		if ($domainObjectType !== '') {
			$entry['domainObjectType'] = $domainObjectType;
			$entry['domainObjectRef'] = $domainObjectRef;
		}

		$saved = $this->gateway->save($entry, self::TIMEENTRY_SLUG);

		return $this->toArray($saved);
	}//end openEntry()

	/**
	 * Why a timer cannot start for these (trimmed) values, or null when it can.
	 *
	 * @param string                           $uid  The calling user's Nextcloud id.
	 * @param array{type: string, ref: string} $host The host object: its `<app>:<schema>` literal and its uuid.
	 *
	 * @return array{status: string, entry?: array<string, mixed>, error?: string}|null
	 */
	private function startRefusal(string $uid, array $host): ?array {
		if ($uid === '') {
			return ['status' => self::STATUS_INVALID, 'error' => 'Log in om een timer te starten.'];
		}

		// Both or neither, the same rule the schema states for the pair:
		// a bare uuid nobody can resolve is worse than no reference. Neither
		// is a general timer, whose object is chosen when it is booked.
		if (($host['type'] === '') !== ($host['ref'] === '')) {
			return ['status' => self::STATUS_INVALID, 'error' => 'Geef het type en de verwijzing van het object allebei mee, of geen van beide.'];
		}

		$existing = $this->running($uid);
		if ($existing !== null) {
			return ['status' => self::STATUS_ALREADY_RUNNING, 'entry' => $existing];
		}

		return $this->employeeRefusal(uid: $uid);
	}//end startRefusal()

	/**
	 * Why a timer cannot start for a caller without an Employee, or null.
	 *
	 * The stamping listener refuses the write of such an entry; asking first
	 * answers the caller with that reason instead of a failed save.
	 *
	 * @param string $uid The calling user's Nextcloud id.
	 *
	 * @return array{status: string, error: string}|null
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
	 */
	private function employeeRefusal(string $uid): ?array {
		$employee = ($this->people->findEmployeeByUserId($uid) ?? []);
		$employeeId = trim((string)($employee['id'] ?? $employee['@self']['id'] ?? ''));
		if ($employeeId !== '') {
			return null;
		}

		return [
			'status' => self::STATUS_INVALID,
			'error' => 'Er is geen medewerker gekoppeld aan uw account; uren boeken is niet mogelijk. Vraag HR om uw medewerkersprofiel te koppelen.',
		];
	}//end employeeRefusal()

	/**
	 * Stop the caller's running timer.
	 *
	 * Writes the end onto the row that is already there. The entry has been one
	 * row throughout: it does not move, and nothing has to be reconciled between
	 * a timer and a booking, because there was never more than the booking.
	 *
	 * @param string $uid The calling user's Nextcloud id.
	 *
	 * @return array{status: string, entry?: array<string, mixed>}
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-running-timer-survives-leaving-the-page
	 */
	#[Override]
	public function stop(string $uid): array {
		$running = $this->running(trim($uid));
		if ($running === null) {
			return ['status' => self::STATUS_NONE];
		}

		$uuid = $this->idOf($running);
		if ($uuid === '') {
			return ['status' => self::STATUS_NONE];
		}

		$payload = $running;
		unset($payload['id'], $payload['@self']);
		$payload['endedAt'] = self::endAfter(startedAt: (string)($running['startedAt'] ?? ''), now: time());

		$saved = $this->gateway->save($payload, self::TIMEENTRY_SLUG, $uuid);

		return ['status' => self::STATUS_STOPPED, 'entry' => $this->toArray($saved)];
	}//end stop()

	/**
	 * The end to write for a timer stopped now: now, or one second after the
	 * start when the timer is stopped within the second it started. The hours
	 * deriver refuses an end that is not after the start, so a quick
	 * start-and-stop would otherwise leave a timer that cannot be stopped.
	 *
	 * @param string $startedAt The stored start.
	 * @param int    $now       The current timestamp.
	 *
	 * @return string The end, ISO 8601 in UTC.
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
	 */
	public static function endAfter(string $startedAt, int $now): string {
		$start = strtotime($startedAt);
		if ($start !== false && $now <= $start) {
			$now = ($start + 1);
		}

		return gmdate('c', $now);
	}//end endAfter()

	/**
	 * The uuid of a register row, wherever it carries it.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The uuid, or ''.
	 */
	private function idOf(array $row): string {
		$self = ($row['@self'] ?? []);

		return trim(
			(string)($row['id'] ?? ((is_array($self) === true ? ($self['id'] ?? '') : '')))
		);
	}//end idOf()

}//end class
