<?php

/**
 * TimeEntryRequestService
 *
 * Humaniq's side of the two time-entry seams sibling apps use (ADR-041):
 * booking hours as a humaniq TimeEntry and reading entries back. Hours live
 * once, on humaniq's TimeEntry; an app that bills, plans or reports on hours
 * keeps only a reference to the entry and asks humaniq through these seams
 * instead of writing or reading humaniq's register itself (ADR-022, ADR-066).
 *
 * The booking goes through the same save as a booking typed by hand, so the
 * stamping listener resolves the timesheet, refuses a closed period and stamps
 * the user and administration exactly as it does for any other entry.
 *
 * Access follows TimeEntry's own rules: a signed-in caller books and reads only
 * their own hours unless they are HR (booking) or HR, payroll or an
 * administrator (reading). A call without a signed-in user is a background
 * job or a repair step of the asking app and is not narrowed.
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Event\TimeEntriesRequestedEvent;
use OCA\Humaniq\Event\TimeEntryRequestedEvent;
use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCP\IUserSession;
use Throwable;

/**
 * Answers the TimeEntryRequested and TimeEntriesRequested commands.
 *
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
 */
class TimeEntryRequestService {

	use ConvertsRowsToArrays;

	/**
	 * The TimeEntry schema slug.
	 *
	 * @var string
	 */
	public const SLUG = 'TimeEntry';

	/**
	 * The origins a sibling app may give its booking; `import` by default.
	 *
	 * @var list<string>
	 */
	public const ORIGINS = ['import', 'migration'];

	/**
	 * The most hours one booking of one day may carry.
	 *
	 * @var float
	 */
	public const MAX_HOURS = 24.0;

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $store   The hours process's door to OpenRegister.
	 * @param OrgLookupInterface   $people  Resolves the Employee of a Nextcloud user.
	 * @param HumaniqRoles         $roles   The HR, payroll and administrator checks.
	 * @param IUserSession         $session The signed-in caller, when there is one.
	 */
	public function __construct(
		private readonly RecordStoreInterface $store,
		private readonly OrgLookupInterface $people,
		private readonly HumaniqRoles $roles,
		private readonly IUserSession $session,
	) {
	}//end __construct()

	/**
	 * Book the requested hours, or refuse them with a code and a reason.
	 *
	 * A request that names its object (`domainObjectType` and
	 * `domainObjectRef`) is booked once: asked again, humaniq answers with the
	 * entry already stored, so a migration that runs twice does not double the
	 * hours.
	 *
	 * @param TimeEntryRequestedEvent $event The command.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	public function book(TimeEntryRequestedEvent $event): void {
		$request = $event->getRequest();
		if ((new TimeEntryRequestExtras())->isMark(request: $request) === true) {
			$this->markOnly(event: $event, request: $request);
			return;
		}

		$booking = $this->prepared(request: $request);
		if (isset($booking['refusal']) === true) {
			$event->refuse(code: $booking['refusal'][0], reason: $booking['refusal'][1]);
			return;
		}

		if ($booking['id'] !== null) {
			$this->keepInStep(event: $event, booking: $booking);
			return;
		}

		$this->store(event: $event, booking: $booking, employeeId: $booking['employeeId']);
	}//end book()

	/**
	 * Read the requested entries the caller may read.
	 *
	 * @param TimeEntriesRequestedEvent $event The query.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
	 */
	public function read(TimeEntriesRequestedEvent $event): void {
		$caller = $this->caller();
		try {
			$entries = $this->readableEntries(ids: $event->getIds(), caller: $caller);
		} catch (Throwable) {
			$event->refuse(code: 'unavailable', reason: 'De urenboekingen konden niet worden gelezen.');
			return;
		}

		$event->setAnswer(['entries' => $entries]);
	}//end read()

	/**
	 * The asked entries the caller may read, by id: all of them for HR,
	 * payroll and the system, otherwise only the caller's own.
	 *
	 * @param iterable<string> $ids    The asked entry ids.
	 * @param string           $caller The calling user, '' for the system.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function readableEntries(iterable $ids, string $caller): array {
		$readsAll = $this->readsAll(caller: $caller);
		$entries  = [];
		foreach ($ids as $id) {
			$entry = $this->storedEntry(id: $id);
			if ($entry !== null && ($readsAll === true || $entry['userId'] === $caller)) {
				$entries[$id] = $entry;
			}
		}

		return $entries;
	}//end readableEntries()

	/**
	 * The stored entry with this id, or null when it is gone.
	 *
	 * @param string $id The entry id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function storedEntry(string $id): ?array {
		$row = $this->store->findObjectData($id, self::SLUG);
		if ($row === null) {
			return null;
		}

		return (new TimeEntryView())->entryOf(row: $row, id: $id);
	}//end storedEntry()

	/**
	 * Whether the caller reads every entry.
	 *
	 * @param string $caller The calling user, '' for the system.
	 *
	 * @return bool
	 */
	private function readsAll(string $caller): bool {
		return ($caller === '' || $this->roles->isHr($caller) === true || $this->roles->isPayroll($caller) === true);
	}//end readsAll()

	/**
	 * Store the booking, or answer with the entry its object already has.
	 *
	 * @param TimeEntryRequestedEvent $event      The command.
	 * @param array<string, mixed>    $booking    The validated booking.
	 * @param string                  $employeeId The Employee the hours belong to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	private function store(TimeEntryRequestedEvent $event, array $booking, string $employeeId): void {
		try {
			$existing = $this->existingFor(booking: $booking);
			if ($existing !== null) {
				$event->setAnswer(['entry' => (new TimeEntryView())->entryOf(row: $existing), 'created' => false]);
				return;
			}

			$payload = $booking;
			unset($payload['user']);
			$payload['employeeId'] = $employeeId;
			$saved = $this->toArray($this->store->save(array_filter($payload, static fn ($value): bool => $value !== null), self::SLUG));
		} catch (HoursWriteRefusedException $refused) {
			$event->refuse(code: 'refused', reason: $refused->getMessage());
			return;
		} catch (Throwable) {
			$event->refuse(code: 'unavailable', reason: 'De urenboeking kon niet worden opgeslagen.');
			return;
		}

		$event->setAnswer(['entry' => (new TimeEntryView())->entryOf(row: $saved), 'created' => true]);
	}//end store()

	/**
	 * Mark an app-booked entry by its id alone (REQ-TEC-016).
	 *
	 * @param TimeEntryRequestedEvent $event   The command.
	 * @param array<string, mixed>    $request The request: `id` and `sourceStatus`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sync-MAY-mark-an-entry-by-its-id-alone-(REQ-TEC-016)
	 */
	private function markOnly(TimeEntryRequestedEvent $event, array $request): void {
		$extras = (new TimeEntryRequestExtras())->read(request: $request);
		if (isset($extras['reason']) === true) {
			$event->refuse(code: 'invalid-request', reason: $extras['reason']);
			return;
		}

		if ($this->mayBookFor(user: '') === false) {
			$event->refuse(code: 'not-allowed', reason: 'Alleen HR markeert uren van een andere gebruiker.');
			return;
		}

		$kept = new TimeEntryKeptInStep(store: $this->store, entryId: (string)$extras['id']);
		$this->answer(event: $event, written: $kept->mark(sourceStatus: (string)$extras['sourceStatus']));
	}//end markOnly()

	/**
	 * Answer the command with what a keep-in-step write did, or its refusal.
	 *
	 * @param TimeEntryRequestedEvent $event   The command.
	 * @param array<string, mixed>    $written `refusal` [code, reason], or `row`, `id`, `created`, `updated`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sibling-app-MAY-name-the-id-of-its-entry-to-keep-it-in-step-(REQ-TEC-013)
	 */
	private function answer(TimeEntryRequestedEvent $event, array $written): void {
		if (isset($written['refusal']) === true) {
			$event->refuse(code: $written['refusal'][0], reason: $written['refusal'][1]);
			return;
		}

		$entry = (new TimeEntryView())->entryOf(row: $written['row'], id: $written['id']);
		$event->setAnswer(['entry' => $entry, 'created' => $written['created'], 'updated' => $written['updated']]);
	}//end answer()

	/**
	 * Create or update the entry under the id the asking app chose (REQ-TEC-013).
	 *
	 * @param TimeEntryRequestedEvent $event   The command.
	 * @param array<string, mixed>    $booking The prepared booking, with `id` and `employeeId`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sibling-app-MAY-name-the-id-of-its-entry-to-keep-it-in-step-(REQ-TEC-013)
	 */
	private function keepInStep(TimeEntryRequestedEvent $event, array $booking): void {
		$payload = $booking;
		unset($payload['user'], $payload['id']);
		$payload = array_filter($payload, static fn ($value): bool => $value !== null);

		$kept = new TimeEntryKeptInStep(store: $this->store, entryId: (string)$booking['id']);
		$this->answer(event: $event, written: $kept->write(payload: $payload));
	}//end keepInStep()

	/**
	 * The booking with its Employee, or `['refusal' => [code, reason]]`.
	 *
	 * A request that names its Employee (REQ-TEC-015) is booked only for a
	 * caller without a session or for HR, whoever `user` names.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return array<string, mixed> The booking, or the refusal.
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-background-sync-MAY-name-the-Employee-and-the-booking-details-(REQ-TEC-015)
	 */
	private function prepared(array $request): array {
		$booking = $this->checked(request: $request);
		if (isset($booking['reason']) === true) {
			return ['refusal' => ['invalid-request', $booking['reason']]];
		}

		$bookingFor = ($booking['employeeId'] !== null) ? '' : (string)$booking['user'];
		if ($this->mayBookFor(user: $bookingFor) === false) {
			return ['refusal' => ['not-allowed', 'Alleen HR boekt uren voor een andere gebruiker.']];
		}

		$booking['employeeId'] = $this->employeeFor(booking: $booking);
		if ($booking['employeeId'] === '') {
			return ['refusal' => ['no-employee', 'Er is geen medewerker gekoppeld aan deze gebruiker.']];
		}

		return $booking;
	}//end prepared()

	/**
	 * The request as a booking with its keep-in-step fields, or `['reason' => ...]`.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return array<string, mixed> The booking, or the reason it is invalid.
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-background-sync-MAY-name-the-Employee-and-the-booking-details-(REQ-TEC-015)
	 */
	private function checked(array $request): array {
		$extras = (new TimeEntryRequestExtras())->read(request: $request);
		if (isset($extras['reason']) === true) {
			return $extras;
		}

		return $this->validBooking(request: $request) + $extras;
	}//end checked()

	/**
	 * The Employee the hours belong to: the one the request names, else the user's.
	 *
	 * @param array<string, mixed> $booking The validated booking.
	 *
	 * @return string The Employee uuid, or ''.
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-background-sync-MAY-name-the-Employee-and-the-booking-details-(REQ-TEC-015)
	 */
	private function employeeFor(array $booking): string {
		if ($booking['employeeId'] !== null) {
			return (string)$booking['employeeId'];
		}

		return (new TimeEntryView())->idOf(row: ($this->people->findEmployeeByUserId((string)$booking['user']) ?? []));
	}//end employeeFor()

	/**
	 * The entry already booked on the request's object, or null.
	 *
	 * @param array<string, mixed> $booking The validated booking.
	 *
	 * @return array<string, mixed>|null The stored entry.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	private function existingFor(array $booking): ?array {
		if ($booking['domainObjectRef'] === null) {
			return null;
		}

		$rows = $this->store->findFiltered(
			self::SLUG,
			[
				'domainObjectType' => $booking['domainObjectType'],
				'domainObjectRef' => $booking['domainObjectRef'],
			]
		);

		return ($rows[0] ?? null);
	}//end existingFor()

	/**
	 * The request as a booking, or `['reason' => ...]` naming what is wrong.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return array<string, mixed> The booking, or the reason it is invalid.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	private function validBooking(array $request): array {
		$booking = [
			'user' => $this->text(value: ($request['user'] ?? $request['employeeId'] ?? null)),
			'date' => $this->text(value: ($request['date'] ?? null)),
			'hours' => ($request['hours'] ?? null),
			'description' => $this->text(value: ($request['description'] ?? null)),
			'origin' => ($this->text(value: ($request['origin'] ?? null)) ?? self::ORIGINS[0]),
			'domainObjectType' => $this->text(value: ($request['domainObjectType'] ?? null)),
			'domainObjectRef' => $this->text(value: ($request['domainObjectRef'] ?? null)),
		];

		$reason = self::invalidReason(booking: $booking);
		if ($reason !== null) {
			return ['reason' => $reason];
		}

		$booking['hours'] = round((float)$booking['hours'], 4);

		return $booking;
	}//end validBooking()

	/**
	 * What is wrong with a booking, in the words shown to the caller.
	 *
	 * @param array<string, mixed> $booking The booking with its hours still as given.
	 *
	 * @return string|null The reason, or null when the booking is valid.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	private static function invalidReason(array $booking): ?string {
		['date' => $date, 'hours' => $hours, 'origin' => $origin, 'domainObjectType' => $type, 'domainObjectRef' => $ref] = $booking;

		return match (true) {
			$booking['user'] === null => 'Geef de gebruiker van de uren mee.',
			(new TimeEntryRequestExtras())->isDay(date: $date) === false => 'Geef de dag als JJJJ-MM-DD.',
			is_numeric($hours) === false || (float)$hours <= 0.0 || (float)$hours > self::MAX_HOURS => 'Geef meer dan 0 en hoogstens 24 uur.',
			($type === null) !== ($ref === null) => 'Geef het type en de verwijzing van het object samen, of geen van beide.',
			$type !== null && preg_match('/^[a-z0-9_]+:[A-Za-z0-9_-]+$/', $type) !== 1 => 'Het objecttype heeft de vorm app:schema.',
			in_array($origin, self::ORIGINS, true) === false => 'De herkomst is import of migration.',
			default => null,
		};
	}//end invalidReason()

	/**
	 * Whether the signed-in caller may book hours for the user.
	 *
	 * @param string $user The user the hours belong to.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	private function mayBookFor(string $user): bool {
		$caller = $this->caller();

		return $caller === '' || $caller === $user || $this->roles->isHr($caller) === true;
	}//end mayBookFor()

	/**
	 * The signed-in caller's uid, or '' without a session.
	 *
	 * @return string
	 */
	private function caller(): string {
		return trim((string)($this->session->getUser()?->getUID() ?? ''));
	}//end caller()

	/**
	 * A trimmed string, or null when blank or not a string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function text(mixed $value): ?string {
		return (new TimeEntryRequestExtras())->text(value: $value);
	}//end text()

}//end class
