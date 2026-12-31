<?php

/**
 * Humaniq TimeEntryStampListener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pre-save listener on OpenRegister's `ObjectCreatingEvent` /
 * `ObjectUpdatingEvent` / `ObjectDeletingEvent` for the `TimeEntry` schema
 * (hours-process-redesign Decisions 3 + 5). One listener, two concerns:
 *
 * 1. **Mutability guard (Decision 3, REQ-TEC-005)**: any create, update or
 *    delete of an entry whose parent Timesheet is not in `draft`/`rejected`
 *    is refused with a structured 422 — approved history stays immutable;
 *    the `reopen` transition is the sanctioned route to correction.
 * 2. **Stamping (Decision 5)**: resolves `employeeId` from the signed-in
 *    user when absent (the self-service form carries no identity fields),
 *    derives `hours` from `startedAt`/`endedAt`/`breakMinutes` (refusing
 *    impossible spans), stamps `userId`/`administrationId` from the Employee
 *    and `costCenter` from the org chain (shared OrgResolutionService), and
 *    resolves/creates the parent Timesheet for the entry's month
 *    (`YYYY-MM`, fixed grain per design resolution 2).
 *
 * Mutations travel through the event's `setModifiedData()` channel, which
 * MagicMapper merges into the entity before persistence — proven by
 * OpenRegisterPreSaveMutationContractTest (task V1) with a must-fail
 * control. humaniq's own internal writes (migration synthesis) are exempted
 * wholesale via the request-scoped {@see InternalWriteMarker} — the internal
 * writer takes full responsibility for the values it writes.
 *
 * Failure posture: a write this listener cannot stamp is REFUSED, never let
 * through half-stamped — an unstamped `userId` would silently hide the entry
 * from every `@me` page, which is the exact defect this change removes.
 *
 * All register plumbing lives in {@see HoursRegisterGateway} (which clones
 * ObjectService per use — the outer-save context-poisoning hazard); this
 * class carries only the decisions.
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-humaniq-captures-time-entries-under-a-submit→approve-lifecycle-(REQ-TEC-001)
 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-Entries-of-a-submitted-or-approved-timesheet-are-immutable-(REQ-TEC-005)
 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
 * @spec openspec/specs/employer-hourly-cost-rate/spec.md#Requirement:-Cost-allocation-references-live-on-the-time-entry-and-are-never-employee-typed
 * @spec openspec/specs/time-entry-approval-state/spec.md#Requirement:-A-time-entry-SHALL-carry-the-approval-state-of-its-timesheet-(REQ-TAS-001)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Kernel\Contracts\TimeEntryHoursDeriverInterface;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\TimeActivityCatalog;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IDateTimeZone;
use OCP\IUserSession;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Pre-save mutability guard + stamping for TimeEntry writes.
 *
 * @implements IEventListener<Event>
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) 13, one over the threshold,
 *  and the metric is right about the cause: this class does three jobs — the
 *  mutability guard, the resolutions, and the stamping — and its collaborator
 *  count is what that costs. It sat at exactly 12 before
 *  `a-time-entry-can-be-booked-to-a-day` moved the hours derivation OUT of it
 *  into {@see \OCA\Humaniq\Service\TimeEntryHoursDeriver}, which cut its
 *  complexity from 56 to under the threshold and added the one edge that
 *  crossed this one. Suppressed here rather than in `phpmd.baseline.xml` so
 *  the reason travels with the class: splitting the three jobs is a real
 *  refactor of a lifecycle-bearing listener and belongs in its own change,
 *  not folded into one that adds a booking shape.
 *
 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-humaniq-captures-time-entries-under-a-submit→approve-lifecycle-(REQ-TEC-001)
 */
class TimeEntryStampListener implements IEventListener {

	use PreSaveEvents;

	/**
	 * Lower-cased slug of the schema this listener stamps.
	 *
	 * @var string
	 */
	public const TIMEENTRY_SLUG = 'timeentry';

	/**
	 * Timesheet states whose entries are mutable.
	 *
	 * @var array<int, string>
	 */
	public const MUTABLE_PARENT_STATES = ['draft', 'rejected'];

	/**
	 * Constructor.
	 *
	 * @param HoursRegisterGateway $gateway The shared register plumbing + org-chain lookups.
	 * @param IUserSession $userSession The user session (acting uid for self-service resolution).
	 * @param InternalWriteMarker $marker The request-scoped internal-writer marker.
	 * @param LoggerInterface $logger The logger.
	 * @param TimeEntryHoursDeriverInterface $hoursDeriver Decides the booking's day and hours,
	 *  in either recorded shape.
	 * @param TimeActivityCatalog $activities The activity kinds (absence is never booked by hand).
	 * @param IDateTimeZone $timeZone The instance time zone the booking's day and month are read in.
	 * @param MutableTimesheetPicker $timesheetPicker Picks the timesheet a booking may still join.
	 */
	public function __construct(
		private readonly HoursRegisterGateway $gateway,
		private readonly IUserSession $userSession,
		private readonly InternalWriteMarker $marker,
		private readonly LoggerInterface $logger,
		private readonly TimeEntryHoursDeriverInterface $hoursDeriver,
		private readonly TimeActivityCatalog $activities,
		private readonly IDateTimeZone $timeZone,
		private readonly MutableTimesheetPicker $timesheetPicker = new MutableTimesheetPicker(),
	) {

	}//end __construct()

	/**
	 * Handle a pre-save event for a TimeEntry write.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-Entries-of-a-submitted-or-approved-timesheet-are-immutable-(REQ-TEC-005)
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($this->marker->isInternal() === true) {
			// humaniq's own internal write (migration synthesis) — the internal
			// writer owns its values.
			return;
		}

		try {
			$this->dispatch($event);
		} catch (HoursWriteRefusedException $e) {
			$this->refuse($event, $e->getMessage());
		} catch (\Throwable $e) {
			// Fail CLOSED: a half-stamped entry (no userId) silently vanishes
			// from every @me page, which is worse than a refused write.
			$this->logger->warning(
				'humaniq: TimeEntryStampListener could not stamp a TimeEntry write',
				['exception' => $e->getMessage()]
			);
			$this->refuse($event, 'De urenboeking kon niet worden verwerkt; probeer het later opnieuw.');
		}//end try

	}//end handle()

	/**
	 * Route the event to its guard/stamp path (TimeEntry schema only).
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @throws HoursWriteRefusedException On any deliberate refusal.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-Entries-of-a-submitted-or-approved-timesheet-are-immutable-(REQ-TEC-005)
	 */
	private function dispatch(Event $event): void {
		if ($event instanceof \OCA\OpenRegister\Event\ObjectDeletingEvent) {
			if ($this->isTimeEntry($event->getObject()) === true) {
				$this->guardDelete($event->getObject());
			}

			return;
		}

		if ($event instanceof \OCA\OpenRegister\Event\ObjectCreatingEvent || $event instanceof \OCA\OpenRegister\Event\ObjectUpdatingEvent) {
			$this->stampWrite(event: $event);
		}
	}//end dispatch()

	/**
	 * Stamp a create or update of a TimeEntry.
	 *
	 * @param \OCA\OpenRegister\Event\ObjectCreatingEvent|\OCA\OpenRegister\Event\ObjectUpdatingEvent $event The pre-save event.
	 *
	 * @return void
	 *
	 * @throws HoursWriteRefusedException On any deliberate refusal.
	 */
	private function stampWrite(\OCA\OpenRegister\Event\ObjectCreatingEvent|\OCA\OpenRegister\Event\ObjectUpdatingEvent $event): void {
		$write = $this->writeOf(event: $event);
		if ((new TimeEntrySourceMark())->standsAside(write: $write) === true) {
			return;
		}

		$event->setModifiedData($this->stamp(write: $write));
	}//end stampWrite()

	/**
	 * The write an event carries, or null when it is not a TimeEntry's.
	 *
	 * @param \OCA\OpenRegister\Event\ObjectCreatingEvent|\OCA\OpenRegister\Event\ObjectUpdatingEvent $event The pre-save event.
	 *
	 * @return TimeEntryWrite|null
	 */
	private function writeOf(\OCA\OpenRegister\Event\ObjectCreatingEvent|\OCA\OpenRegister\Event\ObjectUpdatingEvent $event): ?TimeEntryWrite {
		$entity = ($event instanceof \OCA\OpenRegister\Event\ObjectCreatingEvent) ? $event->getObject() : $event->getNewObject();
		if ($this->isTimeEntry($entity) === false) {
			return null;
		}

		$write = new TimeEntryWrite();
		$write->isCreate = ($event instanceof \OCA\OpenRegister\Event\ObjectCreatingEvent);
		$write->incoming = ($entity->getObject() ?? []);
		$write->stored = ($event instanceof \OCA\OpenRegister\Event\ObjectUpdatingEvent) ? $event->getOldObject()?->getObject() : null;

		return $write;
	}//end writeOf()

	/**
	 * Whether the entity is a TimeEntry (slug gate, defence in depth under
	 * the subscription-level filter).
	 *
	 * @param object $entity The ObjectEntity.
	 *
	 * @return bool True for the TimeEntry schema.
	 */
	private function isTimeEntry(object $entity): bool {
		return strtolower($this->gateway->resolveSchemaSlug((string)$entity->getSchema())) === self::TIMEENTRY_SLUG;
	}//end isTimeEntry()

	/**
	 * Compute the stamped values for a create/update write.
	 *
	 * @param TimeEntryWrite $write The write; what is resolved for it is set on it.
	 *
	 * @return array<string, mixed> The modified-data map to merge into the write.
	 *
	 * @throws HoursWriteRefusedException On any deliberate refusal.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-humaniq-captures-time-entries-under-a-submit→approve-lifecycle-(REQ-TEC-001)
	 */
	private function stamp(TimeEntryWrite $write): array {
		// 0. Absence is composed from the leave and sickness records, never
		// booked by hand (time-non-project-activities D2).
		$this->activities->assertBookable(incoming: $write->incoming);

		// 1. Employee resolution (Decision 5.1): explicit id (HR entry) or
		// the acting user's own Employee (self-service).
		[$write->employeeId, $write->employee] = $this->resolveEmployee($write->incoming, $write->stored);
		$this->assertHostObject(write: $write);

		// 2. Hours derivation (Decision 5.5) — refuses impossible spans.
		$derived = $this->hoursDeriver->derive(incoming: $write->incoming, stored: $write->stored);
		$write->startedAt = $derived[0];
		$write->hours = $derived[1];

		// 3. Parent timesheet resolution + mutability guard (Decisions 5.6 + 3).
		$write->timesheetId = $this->resolveTimesheet(write: $write);

		$modified = $this->stamps(write: $write);

		// 5. Provenance, stamped on create and never trusted raw from the
		// client. THIS ALLOWLIST IS LOAD-BEARING and it silently swallowed the
		// timer marker: a timer started with `origin: timer` was not in the
		// list, fell through to `manual`, and then matched no timer lookup at
		// all. The timer was running, invisible, and every layer reported
		// success. `timer` is admitted here, and ONLY for a write that really is
		// a running timer, so a finished booking cannot dress itself up as one.
		if ($write->isCreate === true) {
			$modified['origin'] = $this->originFor(incoming: $write->incoming, stored: $write->stored);
		}

		return $modified;
	}//end stamp()

	/**
	 * The host object is named whole, and general time is allowed where it is booked.
	 *
	 * @param TimeEntryWrite $write The write, its employee resolved.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	private function assertHostObject(TimeEntryWrite $write): void {
		(new HostObjectReference())->assertWhole(incoming: $write->incoming, stored: $write->stored);
		(new GeneralTimePolicy($this->gateway))->assertAllowed(write: $write);
	}//end assertHostObject()

	/**
	 * 4. Identity + cost-centre stamps (Decision 5.2-5.4).
	 *
	 * @param TimeEntryWrite $write The write, its employee, start, hours and parent resolved.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-humaniq-captures-time-entries-under-a-submit→approve-lifecycle-(REQ-TEC-001)
	 * @spec openspec/specs/time-entry-approval-state/spec.md#Requirement:-A-time-entry-SHALL-carry-the-approval-state-of-its-timesheet-(REQ-TAS-001)
	 */
	private function stamps(TimeEntryWrite $write): array {
		// time-entry-approval-state D2: the entry takes its parent's state,
		// never the client's. The guard has refused every parent outside
		// MUTABLE_PARENT_STATES, so this is draft or rejected; a missing or
		// unreadable parent status reads as draft, the schema default.
		$parentStatus = strtolower(trim((string)($this->gateway->findObjectData($write->timesheetId, 'Timesheet')['status'] ?? '')));

		return [
			'employeeId' => $write->employeeId,
			'timesheetId' => $write->timesheetId,
			'hours' => $write->hours,
			'userId' => $this->nullableTrim($write->employee['nextcloudUserId'] ?? null),
			'administrationId' => $this->nullableTrim($write->employee['administrationId'] ?? null),
			// The entry's own start date is the chain's reference date; null
			// when it does not resolve to exactly one answer (never guessed).
			'costCenter' => $this->gateway->uniqueCostCenterFor($write->employeeId, (new TimeEntryPlacement(store: $this->gateway))->day(write: $write, timeZone: $this->timeZone->getDefaultTimeZone())),
			// Stamped rather than required, so a clocked entry written before
			// `date` existed gains one on its next write instead of needing a
			// data migration, and both shapes end up answering "which day?"
			// the same way.
			'date' => (new TimeEntryPlacement(store: $this->gateway))->day(write: $write, timeZone: $this->timeZone->getDefaultTimeZone()),
			'approvalState' => (array_combine(self::MUTABLE_PARENT_STATES, self::MUTABLE_PARENT_STATES)[$parentStatus] ?? 'draft'),
			'approvedAt' => null,
		];
	}//end stamps()

	/**
	 * The provenance to stamp on a create.
	 *
	 * `timer` is admitted only when the write IS a running timer, which is the
	 * deriver's own rule rather than a second copy of it here. Every other value
	 * outside the allowlist collapses to `manual`, as it always has: provenance
	 * is a claim about how a booking was made, and an employee does not get to
	 * make that claim freely.
	 *
	 * @param array<string, mixed>      $incoming The incoming payload.
	 * @param array<string, mixed>|null $stored   The stored payload (update only).
	 *
	 * @return string The origin to stamp.
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-an-entry-without-an-end-is-a-running-timer-not-a-defective-booking
	 */
	private function originFor(array $incoming, ?array $stored): string {
		$origin = trim((string)($incoming['origin'] ?? ''));

		if ($origin === TimeEntryHoursDeriverInterface::ORIGIN_TIMER) {
			return $this->hoursDeriver->isRunningTimerWrite(incoming: $incoming, stored: $stored) === true
				? TimeEntryHoursDeriverInterface::ORIGIN_TIMER
				: 'manual';
		}

		return in_array($origin, ['manual', 'migration', 'import'], true) === true ? $origin : 'manual';
	}//end originFor()

	/**
	 * Resolve the employee for this booking: the write's explicit id (HR
	 * entry) wins; otherwise the acting user's own Employee (self-service).
	 *
	 * @param array<string, mixed> $incoming The incoming payload.
	 * @param array<string, mixed>|null $stored The stored payload (update only).
	 *
	 * @return array{0: string, 1: array<string, mixed>} Employee id + payload ([] when dangling).
	 *
	 * @throws HoursWriteRefusedException When no employee resolves at all.
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
	 */
	private function resolveEmployee(array $incoming, array|null $stored): array {
		$employeeId = self::explicitEmployeeId(incoming: $incoming, stored: $stored);
		if ($employeeId !== '') {
			return [$employeeId, ($this->gateway->findObjectData($employeeId, 'Employee') ?? [])];
		}

		return $this->ownEmployee();
	}//end resolveEmployee()

	/**
	 * The employee id the write names, else the one already stored, else ''.
	 *
	 * @param array<string, mixed> $incoming The incoming payload.
	 * @param array<string, mixed>|null $stored The stored payload (update only).
	 *
	 * @return string
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
	 */
	private static function explicitEmployeeId(array $incoming, array|null $stored): string {
		$employeeId = trim((string)($incoming['employeeId'] ?? ''));
		if ($employeeId === '' && $stored !== null) {
			$employeeId = trim((string)($stored['employeeId'] ?? ''));
		}

		return $employeeId;
	}//end explicitEmployeeId()

	/**
	 * The acting user's own Employee (self-service booking).
	 *
	 * @return array{0: string, 1: array<string, mixed>} Employee id + payload.
	 *
	 * @throws HoursWriteRefusedException When no employee is linked to the account.
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
	 */
	private function ownEmployee(): array {
		$uid = trim((string)($this->userSession->getUser()?->getUID() ?? ''));
		$employee = ($this->gateway->findEmployeeByUserId($uid) ?? []);
		$employeeId = trim((string)($employee['id'] ?? $employee['@self']['id'] ?? ''));
		if ($employeeId === '') {
			throw new HoursWriteRefusedException(
				'Er is geen medewerker gekoppeld aan uw account; uren boeken is niet mogelijk. '
				. 'Vraag HR om uw medewerkersprofiel te koppelen.'
			);
		}

		return [$employeeId, $employee];
	}//end ownEmployee()


	/**
	 * Resolve the parent Timesheet (find-or-create on the month grain) and
	 * enforce the mutability guard on every parent involved.
	 *
	 * @param TimeEntryWrite $write The write, its employee and start resolved.
	 *
	 * @return string The parent timesheet uuid.
	 *
	 * @throws HoursWriteRefusedException When a parent is immutable or conflicts.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-Entries-of-a-submitted-or-approved-timesheet-are-immutable-(REQ-TEC-005)
	 * @spec openspec/changes/time-entry-follows-employee-and-month/specs/time-entry-capture/spec.md#Requirement:-A-time-entry-SHALL-follow-its-employee-and-month-to-the-right-timesheet-(REQ-TEC-020)
	 */
	private function resolveTimesheet(TimeEntryWrite $write): string {
		$storedParentId = $this->guardedStoredParent(write: $write);
		$period = substr((new TimeEntryPlacement(store: $this->gateway))->day(write: $write, timeZone: $this->timeZone->getDefaultTimeZone()), 0, 7);

		$timesheetId = (new TimeEntryPlacement(store: $this->gateway))->parentFor(
			slot: new TimeEntrySlot(employeeId: $write->employeeId, period: $period, storedParentId: $storedParentId),
			named: trim((string)($write->incoming['timesheetId'] ?? ''))
		);

		if ($timesheetId === '') {
			// No parent named, and none stored or the stored one belongs to
			// another employee or month: the entry follows its employee and day.
			$timesheetId = $this->findOrCreateTimesheet($write->employeeId, $period);
		}

		$this->guardReparent(timesheetId: $timesheetId, storedParentId: $storedParentId);
		return $timesheetId;
	}//end resolveTimesheet()

	/**
	 * The stored entry's parent, refused when it is locked.
	 *
	 * Editing an entry that already belongs to a locked timesheet is
	 * refused regardless of what the write tries to change.
	 *
	 * @param TimeEntryWrite $write The write.
	 *
	 * @return string The stored parent uuid, or '' for none.
	 *
	 * @throws HoursWriteRefusedException When the stored parent is locked.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-Entries-of-a-submitted-or-approved-timesheet-are-immutable-(REQ-TEC-005)
	 */
	private function guardedStoredParent(TimeEntryWrite $write): string {
		$storedParentId = $write->stored === null ? '' : trim((string)($write->stored['timesheetId'] ?? ''));
		if ($storedParentId !== '') {
			$this->assertParentMutable($storedParentId);
		}

		return $storedParentId;
	}//end guardedStoredParent()

	/**
	 * Explicit (re)parent — the target must be mutable too.
	 *
	 * @param string $timesheetId    The parent the write books into.
	 * @param string $storedParentId The stored parent, already guarded, or ''.
	 *
	 * @return void
	 *
	 * @throws HoursWriteRefusedException When the new parent is locked.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-Entries-of-a-submitted-or-approved-timesheet-are-immutable-(REQ-TEC-005)
	 */
	private function guardReparent(string $timesheetId, string $storedParentId): void {
		if ($timesheetId !== $storedParentId) {
			$this->assertParentMutable($timesheetId);
		}
	}//end guardReparent()

	/**
	 * Find the employee's draft/rejected Timesheet for a period, creating a
	 * draft one when none exists. Refuses when the only timesheet(s) for the
	 * period are submitted/approved — never silently books into a second
	 * timesheet for the same period.
	 *
	 * @param string $employeeId The employee id.
	 * @param string $period The month, `YYYY-MM`.
	 *
	 * @return string The timesheet uuid.
	 *
	 * @throws HoursWriteRefusedException When the period's timesheet is locked.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-humaniq-captures-time-entries-under-a-submit→approve-lifecycle-(REQ-TEC-001)
	 */
	private function findOrCreateTimesheet(string $employeeId, string $period): string {
		$candidates = $this->gateway->findFiltered('Timesheet', ['employeeId' => $employeeId, 'period' => $period]);

		return $this->timesheetPicker->idOf(candidates: $candidates, mutable: self::MUTABLE_PARENT_STATES) ?? $this->newTimesheetId(employeeId: $employeeId, period: $period);
	}//end findOrCreateTimesheet()

	/**
	 * Create a draft Timesheet for an employee and period.
	 *
	 * @param string $employeeId The employee id.
	 * @param string $period     The month, `YYYY-MM`.
	 *
	 * @return string The new timesheet uuid.
	 */
	private function newTimesheetId(string $employeeId, string $period): string {
		$saved = $this->gateway->save(
			payload: [
				'employeeId' => $employeeId,
				'period' => $period,
				'status' => 'draft',
				'hours' => 0,
				'entryCount' => 0,
			],
			schema: 'Timesheet'
		);

		return (string)$saved->getUuid();
	}//end newTimesheetId()

	/**
	 * Refuse the write when the given parent Timesheet is not draft/rejected.
	 *
	 * A missing parent does not refuse — a dangling reference is a data
	 * problem for the aggregate recompute, not a lock.
	 *
	 * @param string $timesheetId The parent timesheet uuid.
	 *
	 * @return void
	 *
	 * @throws HoursWriteRefusedException When the parent is locked.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-Entries-of-a-submitted-or-approved-timesheet-are-immutable-(REQ-TEC-005)
	 */
	private function assertParentMutable(string $timesheetId): void {
		$parent = $this->gateway->findObjectData($timesheetId, 'Timesheet');
		if ($parent === null) {
			return;
		}

		$status = strtolower(trim((string)($parent['status'] ?? '')));
		if ($status !== '' && in_array($status, self::MUTABLE_PARENT_STATES, true) === false) {
			throw new HoursWriteRefusedException(
				sprintf(
					'De urenstaat van deze boeking heeft de status "%s"; urenboekingen kunnen niet worden gewijzigd. '
					. 'Laat de urenstaat heropenen om te corrigeren.',
					$status
				)
			);
		}
	}//end assertParentMutable()

	/**
	 * Guard a delete: entries of a locked timesheet cannot be removed.
	 *
	 * @param object $entity The ObjectEntity being deleted.
	 *
	 * @return void
	 *
	 * @throws HoursWriteRefusedException When the parent is locked.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-Entries-of-a-submitted-or-approved-timesheet-are-immutable-(REQ-TEC-005)
	 */
	private function guardDelete(object $entity): void {
		$data = ($entity->getObject() ?? []);
		$parentId = trim((string)($data['timesheetId'] ?? ''));
		if ($parentId !== '') {
			$this->assertParentMutable($parentId);
		}
	}//end guardDelete()

	/**
	 * Trim to a non-empty string or null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null The trimmed value, or null.
	 */
	private function nullableTrim(mixed $value): ?string {
		$trimmed = trim((string)($value ?? ''));

		return $trimmed === '' ? null : $trimmed;
	}//end nullableTrim()

}//end class
