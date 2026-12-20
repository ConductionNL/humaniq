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
	 * The source statuses a sibling app may give its booking (REQ-TEC-012).
	 *
	 * @var list<string>
	 */
	public const SOURCE_STATUSES = ['active', 'removed-in-tempo'];

	/**
	 * The fields of an entry the read seam returns.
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
		$booking = $this->validBooking(request: $event->getRequest());
		if (isset($booking['reason']) === true) {
			$event->refuse(code: 'invalid-request', reason: $booking['reason']);
			return;
		}

		if ($this->mayBookFor(user: $booking['user']) === false) {
			$event->refuse(code: 'not-allowed', reason: 'Alleen HR boekt uren voor een andere gebruiker.');
			return;
		}

		$employee = ($this->people->findEmployeeByUserId($booking['user']) ?? []);
		$employeeId = $this->idOf(row: $employee);
		if ($employeeId === '') {
			$event->refuse(code: 'no-employee', reason: 'Er is geen medewerker gekoppeld aan deze gebruiker.');
			return;
		}

		$this->store(event: $event, booking: $booking, employeeId: $employeeId);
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
		$readsAll = ($caller === '' || $this->roles->isHr($caller) === true || $this->roles->isPayroll($caller) === true);

		$entries = [];
		try {
			foreach ($event->getIds() as $id) {
				$row = $this->store->findObjectData($id, self::SLUG);
				if ($row === null) {
					continue;
				}

				$entry = $this->entryOf(row: $row, id: $id);
				if ($readsAll === true || $entry['userId'] === $caller) {
					$entries[$id] = $entry;
				}
			}
		} catch (Throwable) {
			$event->refuse(code: 'unavailable', reason: 'De urenboekingen konden niet worden gelezen.');
			return;
		}

		$event->setAnswer(['entries' => $entries]);
	}//end read()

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
		if ($booking['id'] !== null) {
			$this->keepInStep(event: $event, booking: $booking, employeeId: $employeeId);
			return;
		}

		try {
			$existing = $this->existingFor(booking: $booking);
			if ($existing !== null) {
				$event->setAnswer(['entry' => $this->entryOf(row: $existing), 'created' => false]);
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

		$event->setAnswer(['entry' => $this->entryOf(row: $saved), 'created' => true]);
	}//end store()

	/**
	 * Create or update the entry under the id the asking app chose (REQ-TEC-013).
	 *
	 * A new id creates the entry. A known id updates it with the request's
	 * fields over the stored ones, or answers it unchanged when nothing
	 * differs, so a sync that runs twice writes nothing. An update goes through
	 * the same save, so a locked timesheet still refuses it, except an update
	 * that only changes `sourceStatus` (REQ-TEC-012). Only an entry an app
	 * booked (origin import or migration) may be updated this way.
	 *
	 * @param TimeEntryRequestedEvent $event      The command.
	 * @param array<string, mixed>    $booking    The validated booking, with `id`.
	 * @param string                  $employeeId The Employee the hours belong to.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sibling-app-MAY-name-the-id-of-its-entry-to-keep-it-in-step-(REQ-TEC-013)
	 */
	private function keepInStep(TimeEntryRequestedEvent $event, array $booking, string $employeeId): void {
		$entryId = (string)$booking['id'];
		$payload = $booking;
		unset($payload['user'], $payload['id']);
		$payload['employeeId'] = $employeeId;
		$payload = array_filter($payload, static fn ($value): bool => $value !== null);

		try {
			$written = (new TimeEntryKeptInStep(store: $this->store))->write(entryId: $entryId, payload: $payload);
		} catch (HoursWriteRefusedException $refused) {
			$event->refuse(code: 'refused', reason: $refused->getMessage());
			return;
		} catch (Throwable) {
			$event->refuse(code: 'unavailable', reason: 'De urenboeking kon niet worden opgeslagen.');
			return;
		}

		if ($written === null) {
			$event->refuse(code: 'not-allowed', reason: 'Deze urenboeking is niet door een app geboekt.');
			return;
		}

		$event->setAnswer(['entry' => $this->entryOf(row: $written['row'], id: $entryId), 'created' => $written['created'], 'updated' => $written['updated']]);
	}//end keepInStep()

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
		$user = $this->text(value: ($request['user'] ?? null));
		$date = $this->text(value: ($request['date'] ?? null));
		$hours = ($request['hours'] ?? null);
		$type = $this->text(value: ($request['domainObjectType'] ?? null));
		$ref = $this->text(value: ($request['domainObjectRef'] ?? null));
		$origin = ($this->text(value: ($request['origin'] ?? null)) ?? self::ORIGINS[0]);
		$entryId = $this->text(value: ($request['id'] ?? null));
		$sourceStatus = $this->text(value: ($request['sourceStatus'] ?? null));

		$reason = match (true) {
			$user === null => 'Geef de gebruiker van de uren mee.',
			$this->isDay(date: $date) === false => 'Geef de dag als JJJJ-MM-DD.',
			is_numeric($hours) === false || (float)$hours <= 0.0 || (float)$hours > self::MAX_HOURS => 'Geef meer dan 0 en hoogstens 24 uur.',
			($type === null) !== ($ref === null) => 'Geef het type en de verwijzing van het object samen, of geen van beide.',
			$type !== null && preg_match('/^[a-z0-9_]+:[A-Za-z0-9_-]+$/', $type) !== 1 => 'Het objecttype heeft de vorm app:schema.',
			in_array($origin, self::ORIGINS, true) === false => 'De herkomst is import of migration.',
			$entryId !== null && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $entryId) !== 1 => 'Het id van de boeking is een uuid.',
			$sourceStatus !== null && in_array($sourceStatus, self::SOURCE_STATUSES, true) === false => 'De bronstatus is active of removed-in-tempo.',
			default => null,
		};
		if ($reason !== null) {
			return ['reason' => $reason];
		}

		return [
			'user' => $user,
			'date' => $date,
			'hours' => round((float)$hours, 2),
			'description' => $this->text(value: ($request['description'] ?? null)),
			'origin' => $origin,
			'domainObjectType' => $type,
			'domainObjectRef' => $ref,
			'sourceStatus' => $sourceStatus,
			'id' => $entryId,
		];
	}//end validBooking()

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
	 * The entry in the shape both seams answer with.
	 *
	 * @param array<string, mixed> $row The stored row.
	 * @param string               $id  The id asked for, when the row lacks one.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
	 */
	private function entryOf(array $row, string $id = ''): array {
		$entry = ['id' => ($this->idOf(row: $row) !== '' ? $this->idOf(row: $row) : $id)];
		foreach (self::FIELDS as $field) {
			$entry[$field] = ($row[$field] ?? null);
		}

		if ($entry['hours'] !== null) {
			$entry['hours'] = (float)$entry['hours'];
		}

		return $entry;
	}//end entryOf()

	/**
	 * The signed-in caller's uid, or '' without a session.
	 *
	 * @return string
	 */
	private function caller(): string {
		return trim((string)($this->session->getUser()?->getUID() ?? ''));
	}//end caller()

	/**
	 * Whether the value is a real calendar day written as Y-m-d.
	 *
	 * @param string|null $date The value.
	 *
	 * @return bool
	 */
	private function isDay(?string $date): bool {
		if ($date === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1) {
			return false;
		}

		return checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]);
	}//end isDay()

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

	/**
	 * The uuid of a register row, wherever it carries it.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The uuid, or ''.
	 */
	private function idOf(array $row): string {
		$self = ($row['@self'] ?? []);

		return trim((string)($row['id'] ?? ((is_array($self) === true ? ($self['id'] ?? '') : ''))));
	}//end idOf()
}//end class
