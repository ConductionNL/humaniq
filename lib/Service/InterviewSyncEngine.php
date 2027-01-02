<?php

/**
 * Interview Sync Engine
 *
 * Per-Interview sync decisions for interview-scheduling, extracted out of
 * `InterviewCalendarService` (single-responsibility split so the parent
 * service stays a thin orchestrator): status dispatch (`scheduled` upserts,
 * `cancelled` removes, `completed` is left untouched, design.md D3/D4) and
 * the idempotent create-vs-update-vs-unchanged decision against the
 * duck-typed CalDavBackend (via the injected `InterviewCalendarTarget`).
 * Orphan reconciliation is `InterviewOrphanReconciler`'s own responsibility.
 * Delegates ICS rendering/diffing to `InterviewIcsRenderer` and Interview/
 * Application data access + the PUT-semantic `calendarEventUid` persist to
 * `InterviewRepository`.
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
 * @spec openspec/specs/interview-scheduling/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCP\Calendar\ICreateFromString;
use RuntimeException;
use Throwable;

/**
 * Per-Interview status dispatch, idempotent upsert/remove, and the
 * duck-typed CalDavBackend I/O.
 *
 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-003
 */
class InterviewSyncEngine {

	/**
	 * @var string
	 */
	// FROZEN at the old app id: already-synced CalDAV events carry this URI
	// prefix. Renaming it would double-create every interview event and leave
	// the existing ones permanently unreclaimable by the orphan reconciler.
	private const URI_PREFIX = 'hrmq-interview-';

	/**
	 * The statuses a sync leaves alone, with the outcome message. design.md
	 * D4: a completed Interview's last-synced event stays on the calendar as
	 * completed history -- no further sync touches it.
	 *
	 * @var array<string, string>
	 */
	private const LEFT_ALONE = [
		'completed' => 'Interview is voltooid; kalenderafspraak blijft ongewijzigd als geschiedenis.',
	];

	/**
	 * @param InterviewRepository $repository Interview/Application/Vacancy data access + PUT-semantic persist.
	 * @param InterviewIcsRenderer $icsRenderer ICS render/diff/date-parse helper.
	 * @param InterviewAttendees|null $attendees  Names the organiser and the interviewers as attendees; without it the event carries the interviewers as text only.
	 * @param SchedulingCalendarWriter|null $scheduler Delivers an event with attendees to their own calendars (REQ-INTV-010); without it every write goes through the backend only.
	 * @param InterviewerList $interviewerList Reads the stored interviewers as description text.
	 */
	public function __construct(
		private readonly InterviewRepository $repository,
		private readonly InterviewIcsRenderer $icsRenderer,
		private readonly ?InterviewAttendees $attendees = null,
		private readonly ?SchedulingCalendarWriter $scheduler = null,
		private readonly InterviewerList $interviewerList = new InterviewerList(),
	) {

	}//end __construct()

	/**
	 * Dispatch one Interview by status (design.md D3/D4): `scheduled`
	 * upserts (bounded by `$from` on scheduledStart), `cancelled` removes
	 * the event, `completed` is left untouched (kept as history).
	 *
	 * @param InterviewSyncRun $run The target, indexes and bound of the run, collecting the outcomes.
	 * @param array<string, mixed> $interview The Interview object.
	 * @param string $id The Interview id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-003
	 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-004
	 */
	public function syncInterview(InterviewSyncRun $run, array $interview, string $id): void {
		$sync = new InterviewEventSync();
		$sync->interview = $interview;
		$sync->id = $id;
		$status = (string)($interview['status'] ?? '');
		if ($status === 'cancelled') {
			$this->removeInterviewEvent(run: $run, sync: $sync);
			return;
		}

		if ($status === 'scheduled') {
			$this->syncScheduledInterview(run: $run, sync: $sync);
			return;
		}

		$run->results[] = $this->outcome($id, 'unchanged', (self::LEFT_ALONE[$status] ?? 'Onbekende status; overgeslagen.'));

	}//end syncInterview()

	/**
	 * Validate/bound/render one `scheduled` Interview, then upsert it.
	 *
	 * @param InterviewSyncRun   $run  The target, indexes and bound of the run, collecting the outcomes.
	 * @param InterviewEventSync $sync The Interview being synced.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-003
	 */
	private function syncScheduledInterview(InterviewSyncRun $run, InterviewEventSync $sync): void {
		if ($this->scheduleIsUsable(run: $run, sync: $sync) === false) {
			return;
		}

		$sync->prepared = $this->prepareEvent(run: $run, sync: $sync);
		$this->upsertInterviewEvent(run: $run, sync: $sync);

	}//end syncScheduledInterview()

	/**
	 * Whether the Interview has a start and end, inside the run's bound, that
	 * read as date-times. A missing or unreadable one appends a `failed`
	 * outcome; one before the bound is left alone without an outcome.
	 *
	 * @param InterviewSyncRun   $run  The run: its bound, collecting the outcomes.
	 * @param InterviewEventSync $sync The Interview being synced; its compact start and end are set.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-003
	 */
	private function scheduleIsUsable(InterviewSyncRun $run, InterviewEventSync $sync): bool {
		$scheduledStart = trim((string)($sync->interview['scheduledStart'] ?? ''));
		$scheduledEnd = trim((string)($sync->interview['scheduledEnd'] ?? ''));
		if ($scheduledStart === '' || $scheduledEnd === '') {
			$run->results[] = $this->outcome($sync->id, 'failed', 'Interview mist scheduledStart/scheduledEnd; kan niet gesynchroniseerd worden.');
			return false;
		}

		if ($run->from !== null && $this->icsRenderer->scheduledStartOnOrAfter($scheduledStart, $run->from) === false) {
			// Out of the --from bound; an already-synced event stays untouched.
			return false;
		}

		return $this->readTimes(run: $run, sync: $sync);
	}//end scheduleIsUsable()

	/**
	 * Read the Interview's start and end as compact date-times, or append a
	 * `failed` outcome when either does not read.
	 *
	 * @param InterviewSyncRun   $run  The run, collecting the outcomes.
	 * @param InterviewEventSync $sync The Interview being synced; its compact start and end are set.
	 *
	 * @return bool
	 */
	private function readTimes(InterviewSyncRun $run, InterviewEventSync $sync): bool {
		$sync->dtstart = $this->icsRenderer->compactDateTime(trim((string)($sync->interview['scheduledStart'] ?? '')));
		$sync->dtend = $this->icsRenderer->compactDateTime(trim((string)($sync->interview['scheduledEnd'] ?? '')));
		if ($sync->dtstart === null || $sync->dtend === null) {
			$run->results[] = $this->outcome($sync->id, 'failed', 'Interview scheduledStart/scheduledEnd is geen geldige datum/tijd.');
			return false;
		}

		return true;
	}//end readTimes()

	/**
	 * Render the Interview's event under its stored UID, or under the
	 * deterministic one when none is stored yet.
	 *
	 * @param InterviewSyncRun   $run  The run: its application and vacancy indexes.
	 * @param InterviewEventSync $sync The Interview being synced, its start and end read.
	 *
	 * @return PreparedInterviewEvent
	 */
	private function prepareEvent(InterviewSyncRun $run, InterviewEventSync $sync): PreparedInterviewEvent {
		$interview = $sync->interview;
		$applicationId = (string)($interview['applicationId'] ?? '');
		$summary = $this->repository->resolveSummary($run->applicationsById, $run->vacanciesById, $applicationId);
		$location = trim((string)($interview['location'] ?? ''));
		$storedUid = trim((string)($interview['calendarEventUid'] ?? ''));
		$uid = ($storedUid !== '') ? $storedUid : (self::URI_PREFIX . $sync->id);
		$event = array_merge(
			['dtstart' => (string)$sync->dtstart, 'dtend' => (string)$sync->dtend, 'summary' => $summary, 'location' => $location],
			$this->peopleFields(interviewers: ($interview['interviewers'] ?? null), principal: $run->target->principal)
		);
		$ics = $this->icsRenderer->render($uid, $event);
		return new PreparedInterviewEvent($storedUid, $uid, $uid . '.ics', $ics, (string)$sync->dtstart, (string)$sync->dtend, $summary, $location, ($event['attendees'] ?? null));
	}//end prepareEvent()

	/**
	 * The event fields that name the people: the interviewers as text, and
	 * with an attendee resolver also the organizer and the attendees.
	 *
	 * @param mixed  $interviewers The stored interviewers: user ids, or text stored before they were.
	 * @param string $principal    The target calendar's owner, who organises.
	 *
	 * @return array{interviewers: string, organizer?: string, attendees?: array<int, array{name: string, email: string}>} `interviewers`, and `organizer` and `attendees` when attendees are resolved.
	 */
	private function peopleFields(mixed $interviewers, string $principal): array {
		if ($this->attendees === null) {
			return ['interviewers' => $this->interviewerList->text(interviewers: ($interviewers ?? ''))];
		}

		// REQ-INTV-010: the interviewers are attendees, the calendar's owner organises.
		$people = $this->attendees->forEvent(interviewers: $interviewers, principal: $principal);
		return ['interviewers' => $people['description'], 'organizer' => $people['organizer'], 'attendees' => $people['attendees']];
	}//end peopleFields()

	/**
	 * Create or update one VEVENT, identified by the prepared UID
	 * (design.md D3): probe `getCalendarObjectByUID`; absent ⇒ create;
	 * present ⇒ diff and update only when changed.
	 *
	 * @param InterviewSyncRun   $run  The run: its target, collecting the outcomes.
	 * @param InterviewEventSync $sync The Interview being synced, its event prepared.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-003
	 */
	private function upsertInterviewEvent(InterviewSyncRun $run, InterviewEventSync $sync): void {
		[$probeSucceeded, $existingPath] = $this->probeExistingPath($run, $sync->prepared->uid, $sync->id);
		if ($probeSucceeded === false) {
			return;
		}

		if ($existingPath === null) {
			$this->createEvent(run: $run, sync: $sync);
			return;
		}

		$this->updateEventIfChanged(run: $run, sync: $sync);

	}//end upsertInterviewEvent()

	/**
	 * Probe `getCalendarObjectByUID` for the given UID, scoped to the
	 * configured calendar. Returns `[true, $path]` on success (`$path` null
	 * means not found) or `[false, null]` after appending a `failed`
	 * outcome.
	 *
	 * @param InterviewSyncRun $run The run: its target, collecting the outcomes.
	 * @param string $uid The VEVENT UID to look up.
	 * @param string $id The Interview id, for the outcome row.
	 *
	 * @return array{0: bool, 1: mixed}
	 */
	private function probeExistingPath(InterviewSyncRun $run, string $uid, string $id): array {
		try {
			$path = (method_exists($run->target->backend, 'getCalendarObjectByUID') === true)
				? $run->target->backend->getCalendarObjectByUID($run->target->principal, $uid, $run->target->calendarUri)
				: null;
		} catch (Throwable $e) {
			$run->results[] = $this->outcome($id, 'failed', 'Kon bestaand kalenderobject niet opzoeken: ' . $e->getMessage());
			return [false, null];
		}

		return [true, $path];
	}//end probeExistingPath()

	/**
	 * Create the calendar object and, unless the UID was already stored,
	 * persist it back onto the Interview (design.md D3).
	 *
	 * @param InterviewSyncRun   $run  The run: its target, collecting the outcomes.
	 * @param InterviewEventSync $sync The Interview being synced, its event prepared.
	 *
	 * @return void
	 */
	private function createEvent(InterviewSyncRun $run, InterviewEventSync $sync): void {
		try {
			if ($this->sendInvited(run: $run, sync: $sync) === false) {
				$this->createInBackend(target: $run->target, prepared: $sync->prepared);
			}
		} catch (Throwable $e) {
			$run->results[] = $this->outcome($sync->id, 'failed', 'Aanmaken kalenderafspraak mislukt: ' . $e->getMessage());
			return;
		}

		$this->rememberUid(sync: $sync);
		$run->results[] = $this->outcome($sync->id, 'created', 'Kalenderafspraak aangemaakt.');

	}//end createEvent()

	/**
	 * Send the event through the scheduling-aware write, which invites every attendee (REQ-INTV-010).
	 *
	 * @param InterviewSyncRun   $run  The run: its target.
	 * @param InterviewEventSync $sync The Interview being synced, its event prepared.
	 *
	 * @return bool True when it was sent; false when there is no scheduling calendar to send through.
	 */
	private function sendInvited(InterviewSyncRun $run, InterviewEventSync $sync): bool {
		$calendar = $this->schedulingCalendar(run: $run, recipients: ($sync->prepared->attendees ?? []));
		if ($calendar === null || $this->scheduler === null) {
			return false;
		}

		$this->scheduler->send($calendar, $sync->prepared->objectUri, $sync->prepared->ics);

		return true;
	}//end sendInvited()

	/**
	 * Write a prepared event straight into the target calendar.
	 *
	 * @param InterviewCalendarTarget $target   The target calendar.
	 * @param PreparedInterviewEvent  $prepared The event.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the backend cannot create calendar objects.
	 */
	private function createInBackend(InterviewCalendarTarget $target, PreparedInterviewEvent $prepared): void {
		if (method_exists($target->backend, 'createCalendarObject') === false) {
			throw new RuntimeException('CalDavBackend::createCalendarObject is not available.');
		}

		$target->backend->createCalendarObject($target->calendarId, $prepared->objectUri, $prepared->ics);
	}//end createInBackend()

	/**
	 * Diff the existing stored event against the desired values and update
	 * only when they differ (avoids etag churn on a no-op sync); persists
	 * the UID back onto the Interview if it was not already stored (the
	 * defensive self-heal path for a prior sync that created the event but
	 * crashed before persisting).
	 *
	 * @param InterviewSyncRun   $run  The run: its target, collecting the outcomes.
	 * @param InterviewEventSync $sync The Interview being synced, its event prepared.
	 *
	 * @return void
	 */
	private function updateEventIfChanged(InterviewSyncRun $run, InterviewEventSync $sync): void {
		$prepared = $sync->prepared;
		$existingIcs = $this->fetchCalendarData($run->target, $prepared->objectUri);
		$sync->storedIcs = $existingIcs;
		$wanted = ['dtstart' => $prepared->dtstart, 'dtend' => $prepared->dtend, 'summary' => $prepared->summary, 'location' => $prepared->location];
		if ($prepared->attendees !== null) {
			$wanted['attendees'] = $prepared->attendees;
		}

		if ($existingIcs !== null && $this->icsRenderer->unchanged($existingIcs, $wanted) === true) {
			$this->rememberUid(sync: $sync);
			$run->results[] = $this->outcome($sync->id, 'unchanged', 'Geen wijziging.');
			return;
		}

		if ($this->writeUpdate(run: $run, sync: $sync) === false) {
			return;
		}

		$this->rememberUid(sync: $sync);
		$run->results[] = $this->outcome($sync->id, 'updated', 'Kalenderafspraak bijgewerkt.');

	}//end updateEventIfChanged()

	/**
	 * Write the prepared event over the existing calendar object, or append
	 * a `failed` outcome when that fails. An event with attendees is
	 * rescheduled through the scheduling-aware calendar so their copies move
	 * with it (REQ-INTV-010).
	 *
	 * @param InterviewSyncRun   $run  The run: its target, collecting the outcomes.
	 * @param InterviewEventSync $sync The Interview being synced, its event prepared and its stored text read.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SchedulingCalendarWriter is a stateless ICS text helper with static functions, read the same way by the other calendar classes.
	 *
	 * @return bool Whether the object was updated.
	 *
	 * @spec openspec/changes/interview-in-the-interviewers-calendars/specs/interview-scheduling/spec.md
	 */
	private function writeUpdate(InterviewSyncRun $run, InterviewEventSync $sync): bool {
		$stored = $sync->storedIcs;
		$calendar = ($stored === null) ? null : $this->schedulingCalendar(run: $run, recipients: [...($sync->prepared->attendees ?? []), ...SchedulingCalendarWriter::attendeeEmails(ics: $stored)]);
		if ($calendar !== null) {
			return $this->rescheduleForAttendees(run: $run, sync: $sync, calendar: $calendar);
		}

		try {
			$this->updateInBackend(target: $run->target, prepared: $sync->prepared);
		} catch (Throwable $e) {
			$run->results[] = $this->outcome($sync->id, 'failed', 'Bijwerken kalenderafspraak mislukt: ' . $e->getMessage());
			return false;
		}

		return true;
	}//end writeUpdate()

	/**
	 * Write a prepared event over the stored object in the target calendar.
	 *
	 * @param InterviewCalendarTarget $target   The target calendar.
	 * @param PreparedInterviewEvent  $prepared The event.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the backend cannot update calendar objects.
	 */
	private function updateInBackend(InterviewCalendarTarget $target, PreparedInterviewEvent $prepared): void {
		if (method_exists($target->backend, 'updateCalendarObject') === false) {
			throw new RuntimeException('CalDavBackend::updateCalendarObject is not available.');
		}

		$target->backend->updateCalendarObject($target->calendarId, $prepared->objectUri, $prepared->ics);
	}//end updateInBackend()

	/**
	 * Replace a stored event that has (or had) attendees through the
	 * scheduling-aware calendar (REQ-INTV-010). That calendar refuses a UID
	 * it already holds, so the stored copy is removed through the backend
	 * first (which sends nothing). Attendees taken off the event receive a
	 * cancellation, everyone still on it receives the new version with a
	 * higher SEQUENCE, which replaces the copy in their calendars. When any
	 * step fails the stored copy is put back, so the next sync tries again.
	 *
	 * @param InterviewSyncRun   $run      The run: its target, collecting the outcomes.
	 * @param InterviewEventSync $sync     The Interview being synced, its event prepared and its stored text read.
	 * @param ICreateFromString  $calendar The scheduling-aware calendar.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SchedulingCalendarWriter is a stateless ICS text helper with static functions, read the same way by the other calendar classes.
	 *
	 * @return bool Whether the event was replaced.
	 *
	 * @spec openspec/changes/interview-in-the-interviewers-calendars/specs/interview-scheduling/spec.md
	 */
	private function rescheduleForAttendees(InterviewSyncRun $run, InterviewEventSync $sync, ICreateFromString $calendar): bool {
		$existingIcs = (string)$sync->storedIcs;
		$objectUri = $sync->prepared->objectUri;
		$removed = array_values(array_diff(SchedulingCalendarWriter::attendeeEmails(ics: $existingIcs), SchedulingCalendarWriter::attendeeEmails(ics: $sync->prepared->ics)));
		$next = SchedulingCalendarWriter::withSequence(ics: $sync->prepared->ics, sequence: (SchedulingCalendarWriter::sequence(ics: $existingIcs) + 1));
		try {
			$this->deleteFromBackend(target: $run->target, objectUri: $objectUri);
			if ($removed !== []) {
				$this->scheduler?->send($calendar, $objectUri, SchedulingCalendarWriter::cancelled(ics: $existingIcs, onlyTo: $removed));
				$this->deleteFromBackend(target: $run->target, objectUri: $objectUri);
				$next = SchedulingCalendarWriter::withSequence(ics: $next, sequence: (SchedulingCalendarWriter::sequence(ics: $existingIcs) + 2));
			}

			$this->scheduler?->send($calendar, $objectUri, $next);
		} catch (Throwable $e) {
			$this->restore(target: $run->target, objectUri: $objectUri, ics: $existingIcs);
			$run->results[] = $this->outcome($sync->id, 'failed', 'Bijwerken kalenderafspraak mislukt: ' . $e->getMessage());
			return false;
		}

		return true;
	}//end rescheduleForAttendees()

	/**
	 * The scheduling-aware calendar for a write, when the event has or had
	 * attendees and the calendar manager offers that calendar; null means
	 * write through the backend only.
	 *
	 * @param InterviewSyncRun $run        The run: its target.
	 * @param array<int, mixed> $recipients Who the event concerns: the new version's attendees and the stored version's attendee emails.
	 *
	 * @return ICreateFromString|null
	 *
	 * @spec openspec/changes/interview-in-the-interviewers-calendars/specs/interview-scheduling/spec.md
	 */
	private function schedulingCalendar(InterviewSyncRun $run, array $recipients): ?ICreateFromString {
		if ($this->scheduler === null || $recipients === []) {
			return null;
		}

		return $this->scheduler->calendar(principal: $run->target->principal, calendarUri: $run->target->calendarUri);
	}//end schedulingCalendar()

	/**
	 * Delete one calendar object through the backend (sends nothing).
	 *
	 * @param InterviewCalendarTarget $target    The resolved sync target.
	 * @param string                  $objectUri The object URI.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the backend cannot delete.
	 */
	private function deleteFromBackend(InterviewCalendarTarget $target, string $objectUri): void {
		if (method_exists($target->backend, 'deleteCalendarObject') === false) {
			throw new RuntimeException('CalDavBackend::deleteCalendarObject is not available.');
		}

		$target->backend->deleteCalendarObject($target->calendarId, $objectUri);
	}//end deleteFromBackend()

	/**
	 * Put a stored event back after a failed replace, when it is gone. A
	 * failure here leaves the calendar as it is; the outcome already says
	 * the write failed.
	 *
	 * @param InterviewCalendarTarget $target    The resolved sync target.
	 * @param string                  $objectUri The object URI.
	 * @param string                  $ics       The stored event's text.
	 *
	 * @return void
	 */
	private function restore(InterviewCalendarTarget $target, string $objectUri, string $ics): void {
		if ($this->fetchCalendarData($target, $objectUri) !== null || method_exists($target->backend, 'createCalendarObject') === false) {
			return;
		}

		try {
			$target->backend->createCalendarObject($target->calendarId, $objectUri, $ics);
		} catch (Throwable $e) {
			return;
		}
	}//end restore()

	/**
	 * Persist the event's UID onto the Interview when it was not stored yet.
	 *
	 * @param InterviewEventSync $sync The Interview being synced, its event prepared.
	 *
	 * @return void
	 */
	private function rememberUid(InterviewEventSync $sync): void {
		if ($sync->prepared->storedUid === '') {
			$this->repository->persistCalendarEventUid($sync->interview, $sync->id, $sync->prepared->uid);
		}
	}//end rememberUid()

	/**
	 * Delete the event of a cancelled Interview (design.md D4), looked up
	 * by the Interview's stored `calendarEventUid` -- a no-op (`unchanged`)
	 * when no UID is stored yet or no event is found under it. The
	 * Interview's own `calendarEventUid` field is left as-is (a historical
	 * pointer; humaniq's own audit log is the record of what happened, not the
	 * calendar).
	 *
	 * @param InterviewSyncRun   $run  The run: its target, collecting the outcomes.
	 * @param InterviewEventSync $sync The Interview being synced.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-004
	 */
	private function removeInterviewEvent(InterviewSyncRun $run, InterviewEventSync $sync): void {
		$storedUid = trim((string)($sync->interview['calendarEventUid'] ?? ''));
		if ($storedUid === '') {
			$run->results[] = $this->outcome($sync->id, 'unchanged', 'Geen kalenderafspraak om te verwijderen.');
			return;
		}

		$this->removeStoredEvent(run: $run, sync: $sync);

	}//end removeInterviewEvent()

	/**
	 * Delete the event under the Interview's stored UID when the calendar
	 * still holds it.
	 *
	 * @param InterviewSyncRun   $run  The run: its target, collecting the outcomes.
	 * @param InterviewEventSync $sync The Interview being synced, with a stored UID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-004
	 */
	private function removeStoredEvent(InterviewSyncRun $run, InterviewEventSync $sync): void {
		[$probeSucceeded, $existingPath] = $this->probeExistingPath($run, trim((string)$sync->interview['calendarEventUid']), $sync->id);
		if ($probeSucceeded === false) {
			return;
		}

		if ($existingPath === null) {
			$run->results[] = $this->outcome($sync->id, 'unchanged', 'Geen kalenderafspraak (meer) aanwezig.');
			return;
		}

		$this->deleteEvent(run: $run, sync: $sync);
	}//end removeStoredEvent()

	/**
	 * Delete the calendar object under the Interview's stored UID.
	 *
	 * @param InterviewSyncRun   $run  The run: its target, collecting the outcomes.
	 * @param InterviewEventSync $sync The Interview being synced, with a stored UID.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SchedulingCalendarWriter is a stateless ICS text helper with static functions, read the same way by the other calendar classes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-004
	 */
	private function deleteEvent(InterviewSyncRun $run, InterviewEventSync $sync): void {
		$objectUri = trim((string)$sync->interview['calendarEventUid']) . '.ics';
		$storedIcs = ($this->scheduler === null) ? null : $this->fetchCalendarData($run->target, $objectUri);
		$calendar = ($storedIcs === null) ? null : $this->schedulingCalendar(run: $run, recipients: SchedulingCalendarWriter::attendeeEmails(ics: $storedIcs));
		try {
			$this->deleteFromBackend(target: $run->target, objectUri: $objectUri);
			$this->withdrawFromAttendees(run: $run, calendar: $calendar, objectUri: $objectUri, storedIcs: $storedIcs);
		} catch (Throwable $e) {
			if ($storedIcs !== null) {
				$this->restore(target: $run->target, objectUri: $objectUri, ics: $storedIcs);
			}

			$run->results[] = $this->outcome($sync->id, 'failed', 'Verwijderen kalenderafspraak mislukt: ' . $e->getMessage());
			return;
		}

		$run->results[] = $this->outcome($sync->id, 'removed', 'Kalenderafspraak verwijderd.');
	}//end deleteEvent()

	/**
	 * Send the cancelled copy so the event leaves every attendee's calendar (REQ-INTV-010).
	 *
	 * @param InterviewSyncRun $run       The run: its target.
	 * @param ICreateFromString|null $calendar  The scheduling calendar, null when there is nobody to tell.
	 * @param string           $objectUri The calendar object URI.
	 * @param string|null      $storedIcs The stored ICS text, null when it could not be read.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SchedulingCalendarWriter is a stateless ICS text helper with static functions, read the same way by the other calendar classes.
	 *
	 * @return void
	 */
	private function withdrawFromAttendees(InterviewSyncRun $run, ?ICreateFromString $calendar, string $objectUri, ?string $storedIcs): void {
		if ($calendar === null || $storedIcs === null) {
			return;
		}

		$this->scheduler?->send($calendar, $objectUri, SchedulingCalendarWriter::cancelled(ics: $storedIcs));
		$this->deleteFromBackend(target: $run->target, objectUri: $objectUri);
	}//end withdrawFromAttendees()

	/**
	 * Fetch a calendar object's raw ICS text, or null on any resolution
	 * failure (design.md D3 diffing input).
	 *
	 * @param InterviewCalendarTarget $target The resolved sync target.
	 * @param string $objectUri The deterministic object URI.
	 *
	 * @return string|null
	 */
	private function fetchCalendarData(InterviewCalendarTarget $target, string $objectUri): string|null {
		try {
			if (method_exists($target->backend, 'getCalendarObject') === false) {
				return null;
			}

			$object = $target->backend->getCalendarObject($target->calendarId, $objectUri);
		} catch (Throwable $e) {
			return null;
		}

		if (is_array($object) === false || isset($object['calendardata']) === false) {
			return null;
		}

		$data = $object['calendardata'];
		return is_string($data) === true ? $data : null;
	}//end fetchCalendarData()

	/**
	 * Build one outcome row.
	 *
	 * @param string $sourceId The Interview id.
	 * @param string $status `created|updated|removed|unchanged|failed`.
	 * @param string $message A human-readable outcome message.
	 *
	 * @return array<string, mixed>
	 */
	private function outcome(string $sourceId, string $status, string $message): array {
		return [
			'type' => 'interview',
			'sourceId' => $sourceId,
			'status' => $status,
			'message' => $message,
		];

	}//end outcome()

}//end class
