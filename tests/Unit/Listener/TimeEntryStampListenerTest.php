<?php

/**
 * TimeEntryStampListener unit tests
 *
 * The pre-save TimeEntry stamp + mutability guard (hours-process-redesign
 * Decisions 3 + 5): self-service employee resolution, hours derivation with
 * refusal of impossible spans, timesheet find-or-create on the month grain,
 * identity/cost-centre stamps, the locked-parent refusal (create, update,
 * delete), the submitted-parent conflict message, and the internal-writer
 * marker exemption.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Listener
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
 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-humaniq-captures-time-entries-under-a-submit→approve-lifecycle-(REQ-TEC-001)
 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-Entries-of-a-submitted-or-approved-timesheet-are-immutable-(REQ-TEC-005)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\TimeEntryStampListener;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\TimeEntryHoursDeriver;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\OrgResolutionService;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Service\TimeActivityCatalog;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use OCA\Humaniq\Tests\Unit\Support\FakeSchemaMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectLeavingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IUser;
use OCP\IDateTimeZone;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Stamping, refusal and marker behaviour of the TimeEntry pre-save hook.
 */
class TimeEntryStampListenerTest extends TestCase {

	/**
	 * The in-memory register.
	 *
	 * @var FakeObjectStore
	 */
	private FakeObjectStore $store;

	/**
	 * The internal-writer marker shared with the listener.
	 *
	 * @var InternalWriteMarker
	 */
	private InternalWriteMarker $marker;

	/**
	 * The subject.
	 *
	 * @var TimeEntryStampListener
	 */
	private TimeEntryStampListener $listener;

	/**
	 * The listener's collaborators except the time zone.
	 *
	 * @var array{gateway: HoursRegisterGateway, session: IUserSession}
	 */
	private array $collaborators;

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = new FakeObjectStore();
		$this->marker = new InternalWriteMarker();

		$this->store->seed('Employee', 'employee-jansen', [
			'nextcloudUserId' => 'admin',
			'administrationId' => 'ADM-001',
		]);
		$this->store->seed('OrgAssignment', 'assignment-jansen', [
			'employeeId' => 'employee-jansen',
			'orgUnitId' => 'unit-dev',
			'endDate' => '',
		]);
		$this->store->seed('OrgUnit', 'unit-dev', [
			'managerId' => 'employee-manager',
			'costCenter' => 'CC-100',
			'active' => true,
		]);

		$container = new FakeContainer([
			'OCA\OpenRegister\Service\ObjectService' => $this->store,
			'OCA\OpenRegister\Db\SchemaMapper' => new FakeSchemaMapper(),
		]);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');

		$this->store->seed('TimeActivity', 'timeactivity-verlof', ['code' => 'verlof', 'label' => 'Leave', 'kind' => 'absence']);
		$this->store->seed('TimeActivity', 'timeactivity-opleiding', ['code' => 'opleiding', 'label' => 'Training', 'kind' => 'non-project']);

		$gateway = new HoursRegisterGateway(
			container: $container,
			settingsService: $settings,
			orgResolution: new OrgResolutionService()
		);
		$this->collaborators = ['gateway' => $gateway, 'session' => $session];
		$this->listener = $this->listenerIn(zone: 'Europe/Amsterdam');
	}//end setUp()

	/**
	 * The subject on an instance whose default time zone is the given one.
	 *
	 * @param string $zone The time zone name.
	 *
	 * @return TimeEntryStampListener
	 */
	private function listenerIn(string $zone): TimeEntryStampListener {
		$timeZone = $this->createMock(IDateTimeZone::class);
		$timeZone->method('getDefaultTimeZone')->willReturn(new \DateTimeZone($zone));

		return new TimeEntryStampListener(
			gateway: $this->collaborators['gateway'],
			userSession: $this->collaborators['session'],
			marker: $this->marker,
			logger: new NullLogger(),
			hoursDeriver: new TimeEntryHoursDeriver(),
			activities: new TimeActivityCatalog(store: $this->collaborators['gateway']),
			timeZone: $timeZone
		);
	}//end listenerIn()

	/**
	 * Build a TimeEntry pre-save entity.
	 *
	 * @param array<string, mixed> $payload The payload.
	 * @param string|null $uuid Optional uuid.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entryEntity(array $payload, ?string $uuid = null): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setSchema('TimeEntry');
		$entity->setObject($payload);
		if ($uuid !== null) {
			$entity->setUuid($uuid);
		}

		return $entity;
	}//end entryEntity()

	/**
	 * Self-service create: no identity fields on the form — the listener
	 * resolves the acting user's own Employee, derives hours from the span,
	 * stamps userId/administrationId/costCenter, creates the draft
	 * timesheet for the booking's month, and defaults origin to manual.
	 *
	 * @return void
	 */
	public function testSelfServiceCreateStampsEverything(): void {
		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-05-04T09:00:00Z',
			'endedAt' => '2026-05-04T17:30:00Z',
			'breakMinutes' => 30,
			'description' => 'Projectwerk',
		]));

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$modified = $event->getModifiedData();
		$this->assertSame('employee-jansen', $modified['employeeId']);
		$this->assertSame(8.0, $modified['hours'], 'REQ-TEC-001: 09:00-17:30 minus 30 min break = 8.00.');
		$this->assertSame('admin', $modified['userId']);
		$this->assertSame('ADM-001', $modified['administrationId']);
		$this->assertSame('CC-100', $modified['costCenter']);
		$this->assertSame('manual', $modified['origin']);

		// The parent timesheet was created as a draft for the booking's month.
		$timesheetId = (string)$modified['timesheetId'];
		$this->assertNotSame('', $timesheetId);
		$timesheet = $this->store->state->objects['Timesheet'][$timesheetId];
		$this->assertSame('2026-05', $timesheet['period']);
		$this->assertSame('draft', $timesheet['status']);
		$this->assertSame('employee-jansen', $timesheet['employeeId']);
	}//end testSelfServiceCreateStampsEverything()

	/**
	 * An existing draft timesheet for the month is reused — never a second
	 * one for the same period.
	 *
	 * @return void
	 */
	public function testCreateReusesTheExistingDraftTimesheet(): void {
		$this->store->seed('Timesheet', 'ts-draft', [
			'employeeId' => 'employee-jansen',
			'period' => '2026-05',
			'status' => 'draft',
		]);

		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-05-06T08:00:00Z',
			'endedAt' => '2026-05-06T12:00:00Z',
		]));
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame('ts-draft', $event->getModifiedData()['timesheetId']);
		$this->assertCount(1, $this->store->state->objects['Timesheet'], 'No second timesheet may be created.');
	}//end testCreateReusesTheExistingDraftTimesheet()

	/**
	 * An impossible span is refused with a structured message: end before
	 * start, and a break swallowing the whole span (REQ-TEC-001).
	 *
	 * @return void
	 */
	public function testImpossibleSpansAreRefused(): void {
		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-05-04T17:00:00Z',
			'endedAt' => '2026-05-04T09:00:00Z',
		]));
		$this->listener->handle($event);
		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('eindtijd', (string)$event->getErrors()['message']);

		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-05-04T09:00:00Z',
			'endedAt' => '2026-05-04T10:00:00Z',
			'breakMinutes' => 90,
		]));
		$this->listener->handle($event);
		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('pauze', (string)$event->getErrors()['message']);
	}//end testImpossibleSpansAreRefused()

	/**
	 * A day booking — a `date` and an explicit `hours`, no clock times — is
	 * accepted, totalled and filed on the month's timesheet like any other.
	 *
	 * This is the shape pipelinq and planninq record. Neither captures clock
	 * times, so requiring `startedAt`/`endedAt` would have meant fabricating a
	 * start and an end that nobody measured.
	 *
	 * @return void
	 */
	public function testADayBookingIsAcceptedWithoutClockTimes(): void {
		$event = new ObjectCreatingEvent($this->entryEntity([
			'date' => '2026-05-04',
			'hours' => 6.5,
			'description' => 'Projectwerk',
		]));

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$modified = $event->getModifiedData();
		$this->assertSame(6.5, $modified['hours'], 'the supplied hours are taken as given');
		$this->assertSame('2026-05-04', $modified['date']);
		$this->assertSame('employee-jansen', $modified['employeeId']);
		$this->assertSame('CC-100', $modified['costCenter'], 'the cost centre resolves off the booked day');

		$timesheet = $this->store->state->objects['Timesheet'][(string)$modified['timesheetId']];
		$this->assertSame('2026-05', $timesheet['period'], 'a day booking files on the same month grain');

	}//end testADayBookingIsAcceptedWithoutClockTimes()

	/**
	 * Leave cannot be booked as hours: it comes from the leave request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-activities/spec.md#requirement-non-project-work-shall-be-bookable-as-an-activity-req-tac-001
	 */
	public function testABookingOnAnAbsenceActivityIsRefused(): void {
		$event = new ObjectCreatingEvent($this->entryEntity([
			'date' => '2026-05-06',
			'hours' => 8,
			'activityCode' => 'verlof',
		]));

		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('verlofaanvraag', (string)$event->getErrors()['message']);
		$this->assertSame([], ($this->store->state->objects['Timesheet'] ?? []), 'a refused booking opens no timesheet');

	}//end testABookingOnAnAbsenceActivityIsRefused()

	/**
	 * A training afternoon is booked without a project.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-activities/spec.md#requirement-non-project-work-shall-be-bookable-as-an-activity-req-tac-001
	 */
	public function testABookingOnANonProjectActivityIsAccepted(): void {
		$event = new ObjectCreatingEvent($this->entryEntity([
			'date' => '2026-05-06',
			'hours' => 4,
			'activityCode' => 'opleiding',
		]));

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$modified = $event->getModifiedData();
		$this->assertSame(4.0, (float)$modified['hours']);
		$this->assertSame('employee-jansen', $modified['employeeId']);
		$this->assertArrayNotHasKey('projectId', $modified, 'the listener adds no project to a non-project booking');

	}//end testABookingOnANonProjectActivityIsAccepted()

	/**
	 * A clocked booking still gets a `date`, stamped from its start.
	 *
	 * Stamped rather than required: an entry written before `date` existed
	 * gains one on its next write, so the field needed no data migration, and
	 * both shapes answer "which day?" the same way afterwards.
	 *
	 * @return void
	 */
	public function testAClockedBookingIsStampedWithItsDay(): void {
		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-05-04T09:00:00Z',
			'endedAt' => '2026-05-04T17:30:00Z',
			'breakMinutes' => 30,
		]));

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame('2026-05-04', $event->getModifiedData()['date']);
		$this->assertSame(8.0, $event->getModifiedData()['hours'], 'the clocked derivation is unchanged');

	}//end testAClockedBookingIsStampedWithItsDay()

	/**
	 * A booking that is neither clocked nor booked to a day is refused.
	 *
	 * The schema cannot express "either this pair or that field", so relaxing
	 * `required` moved the invariant here. If this passed, an entry carrying no
	 * time at all would land on a timesheet no aggregate could total.
	 *
	 * @return void
	 */
	public function testAnEntryWithNeitherShapeIsRefused(): void {
		$event = new ObjectCreatingEvent($this->entryEntity(['description' => 'Iets gedaan']));
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('datum', (string)$event->getErrors()['message']);

	}//end testAnEntryWithNeitherShapeIsRefused()

	/**
	 * A day booking with a date but no hours is refused, and so is one whose
	 * hours are zero, negative, or more than a day can hold.
	 *
	 * @return void
	 */
	public function testADayBookingWithImpossibleHoursIsRefused(): void {
		$cases = [
			[['date' => '2026-05-04'], 'uren nodig'],
			[['date' => '2026-05-04', 'hours' => 0], 'groter dan nul'],
			[['date' => '2026-05-04', 'hours' => -3], 'groter dan nul'],
			[['date' => '2026-05-04', 'hours' => 25], '24 uur'],
		];

		foreach ($cases as [$payload, $needle]) {
			$event = new ObjectCreatingEvent($this->entryEntity($payload));
			$this->listener->handle($event);

			$this->assertTrue(
				$event->isPropagationStopped(),
				'refused: '.json_encode($payload)
			);
			$this->assertStringContainsString(
				$needle,
				(string)$event->getErrors()['message'],
				'refused for the right reason: '.json_encode($payload)
			);
		}

	}//end testADayBookingWithImpossibleHoursIsRefused()

	/**
	 * HR entry: an explicit employeeId is taken as given and ITS identity is
	 * stamped — not the acting user's.
	 *
	 * @return void
	 */
	public function testExplicitEmployeeIdWins(): void {
		$this->store->seed('Employee', 'employee-devries', [
			'nextcloudUserId' => 'devries',
			'administrationId' => 'ADM-002',
		]);

		$event = new ObjectCreatingEvent($this->entryEntity([
			'employeeId' => 'employee-devries',
			'startedAt' => '2026-05-04T09:00:00Z',
			'endedAt' => '2026-05-04T11:00:00Z',
		]));
		$this->listener->handle($event);

		$modified = $event->getModifiedData();
		$this->assertSame('employee-devries', $modified['employeeId']);
		$this->assertSame('devries', $modified['userId'], 'REQ-MHS-002: userId re-derives from the employee link.');
		$this->assertSame('ADM-002', $modified['administrationId']);
		$this->assertNull($modified['costCenter'], 'No org chain for devries — never guessed.');
	}//end testExplicitEmployeeIdWins()

	/**
	 * Booking into a period whose ONLY timesheet is submitted is refused
	 * with the reopen message — never silently booked into a second one.
	 *
	 * @return void
	 */
	public function testSubmittedPeriodConflictIsRefused(): void {
		$this->store->seed('Timesheet', 'ts-submitted', [
			'employeeId' => 'employee-jansen',
			'period' => '2026-05',
			'status' => 'submitted',
		]);

		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-05-06T08:00:00Z',
			'endedAt' => '2026-05-06T12:00:00Z',
		]));
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('heropenen', (string)$event->getErrors()['message']);
		$this->assertCount(1, $this->store->state->objects['Timesheet'], 'No shadow timesheet may be created.');
	}//end testSubmittedPeriodConflictIsRefused()

	/**
	 * Editing or deleting an entry of a locked (submitted/approved) parent
	 * is refused; a draft parent accepts both (REQ-TEC-005).
	 *
	 * @return void
	 */
	public function testLockedParentRefusesUpdateAndDelete(): void {
		$this->store->seed('Timesheet', 'ts-approved', [
			'employeeId' => 'employee-jansen',
			'period' => '2026-04',
			'status' => 'approved',
		]);
		$this->store->seed('Timesheet', 'ts-open', [
			'employeeId' => 'employee-jansen',
			'period' => '2026-05',
			'status' => 'rejected',
		]);

		$storedEntry = [
			'employeeId' => 'employee-jansen',
			'timesheetId' => 'ts-approved',
			'startedAt' => '2026-04-01T09:00:00Z',
			'endedAt' => '2026-04-01T17:00:00Z',
		];

		// Update under a locked parent.
		$old = $this->entryEntity($storedEntry, 'entry-1');
		$new = $this->entryEntity(array_merge($storedEntry, ['description' => 'aangepast']), 'entry-1');
		$event = new ObjectUpdatingEvent($new, $old);
		$this->listener->handle($event);
		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('heropenen', (string)$event->getErrors()['message']);

		// Delete under a locked parent.
		$event = new ObjectDeletingEvent($this->entryEntity($storedEntry, 'entry-1'));
		$this->listener->handle($event);
		$this->assertTrue($event->isPropagationStopped());

		// A move out of the schema under a locked parent.
		$event = new ObjectLeavingEvent($this->entryEntity($storedEntry, 'entry-1'));
		$this->listener->handle($event);
		$this->assertTrue($event->isPropagationStopped());

		// The same operations under a rejected (mutable) parent pass.
		$openEntry = array_merge($storedEntry, ['timesheetId' => 'ts-open', 'startedAt' => '2026-05-01T09:00:00Z', 'endedAt' => '2026-05-01T17:00:00Z']);
		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($openEntry, ['description' => 'ok']), 'entry-2'),
			$this->entryEntity($openEntry, 'entry-2')
		);
		$this->listener->handle($event);
		$this->assertFalse($event->isPropagationStopped());

		$event = new ObjectDeletingEvent($this->entryEntity($openEntry, 'entry-2'));
		$this->listener->handle($event);
		$this->assertFalse($event->isPropagationStopped());
	}//end testLockedParentRefusesUpdateAndDelete()

	/**
	 * An importer may mark an entry of an approved timesheet as removed at
	 * its source: an update that changes only sourceStatus passes the locked
	 * parent unstamped, and the same mark carrying any other change is
	 * still refused (time-entry-source-status D2).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/time-entry-source-status/specs/time-entry-capture/spec.md#Requirement:-An-importer-SHALL-mark-an-entry-whose-source-record-is-gone-(REQ-TEC-012)
	 */
	public function testOnlyTheSourceMarkPassesALockedParent(): void {
		$this->store->seed('Timesheet', 'ts-approved', [
			'employeeId' => 'employee-jansen',
			'period' => '2026-04',
			'status' => 'approved',
		]);
		$storedEntry = [
			'employeeId' => 'employee-jansen',
			'timesheetId' => 'ts-approved',
			'startedAt' => '2026-04-01T09:00:00Z',
			'endedAt' => '2026-04-01T17:00:00Z',
			'hours' => 8,
			'origin' => 'import',
		];

		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($storedEntry, ['sourceStatus' => 'removed-in-tempo']), 'entry-1'),
			$this->entryEntity($storedEntry, 'entry-1')
		);
		$this->listener->handle($event);
		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getModifiedData());

		// Back to active when the worklog reappears.
		$marked = array_merge($storedEntry, ['sourceStatus' => 'removed-in-tempo']);
		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($marked, ['sourceStatus' => 'active']), 'entry-1'),
			$this->entryEntity($marked, 'entry-1')
		);
		$this->listener->handle($event);
		$this->assertFalse($event->isPropagationStopped());

		// The mark plus an hours change is an ordinary edit: refused.
		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($storedEntry, ['sourceStatus' => 'removed-in-tempo', 'endedAt' => '2026-04-01T18:00:00Z']), 'entry-1'),
			$this->entryEntity($storedEntry, 'entry-1')
		);
		$this->listener->handle($event);
		$this->assertTrue($event->isPropagationStopped());

		// Re-saving the same mark is no mark at all: the normal guard refuses.
		$event = new ObjectUpdatingEvent(
			$this->entryEntity($marked, 'entry-1'),
			$this->entryEntity($marked, 'entry-1')
		);
		$this->listener->handle($event);
		$this->assertTrue($event->isPropagationStopped());
	}//end testOnlyTheSourceMarkPassesALockedParent()

	/**
	 * Under the internal-writer marker the listener stands aside entirely:
	 * no refusal (even for a locked parent) and no stamping — the internal
	 * writer owns its values (migration synthesis, REQ-TEC-005 exemption).
	 *
	 * @return void
	 */
	public function testInternalWriterMarkerExemptsTheWrite(): void {
		$this->store->seed('Timesheet', 'ts-approved', [
			'employeeId' => 'employee-jansen',
			'period' => '2026-04',
			'status' => 'approved',
		]);

		$event = new ObjectCreatingEvent($this->entryEntity([
			'employeeId' => 'employee-jansen',
			'timesheetId' => 'ts-approved',
			'startedAt' => '2026-04-01T00:00:00Z',
			'endedAt' => '2026-04-01T08:00:00Z',
			'origin' => 'migration',
		]));

		$this->marker->runInternal(function () use ($event): void {
			$this->listener->handle($event);
		});

		$this->assertFalse($event->isPropagationStopped(), 'The marker path must admit the migration write.');
		$this->assertSame([], $event->getModifiedData(), 'The internal writer owns its values — no stamping.');
	}//end testInternalWriterMarkerExemptsTheWrite()

	/**
	 * No linked Employee for the acting user: the write is refused, not
	 * half-stamped (a userId-less entry vanishes from every @me page).
	 *
	 * @return void
	 */
	public function testUnlinkedAccountIsRefused(): void {
		unset($this->store->state->objects['Employee']);

		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-05-04T09:00:00Z',
			'endedAt' => '2026-05-04T17:00:00Z',
		]));
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('medewerker', (string)$event->getErrors()['message']);
	}//end testUnlinkedAccountIsRefused()

	/**
	 * A non-TimeEntry schema is ignored entirely — the aggregate/no-loop
	 * property depends on this gate.
	 *
	 * @return void
	 */
	public function testForeignSchemaIsIgnored(): void {
		$entity = new ObjectEntity();
		$entity->setSchema('Timesheet');
		$entity->setObject(['period' => '2026-05']);

		$event = new ObjectCreatingEvent($entity);
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getModifiedData());
	}//end testForeignSchemaIsIgnored()

	/**
	 * An UPDATE of a foreign schema is equally ignored — the update arm has
	 * its own slug gate.
	 *
	 * @return void
	 */
	public function testForeignSchemaUpdateIsIgnored(): void {
		$entity = new ObjectEntity();
		$entity->setSchema('Timesheet');
		$entity->setObject(['period' => '2026-05']);

		$event = new ObjectUpdatingEvent($entity, $entity);
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getModifiedData());
	}//end testForeignSchemaUpdateIsIgnored()

	/**
	 * An update whose write omits employeeId keeps the STORED employee — the
	 * form not resending an identity field must never re-resolve the booking
	 * to the acting user.
	 *
	 * @return void
	 */
	public function testUpdateWithoutIncomingEmployeeIdKeepsTheStoredOne(): void {
		$this->store->seed('Employee', 'employee-devries', ['administrationId' => 'ADM-002']);
		$this->store->seed('Timesheet', 'ts-open', [
			'employeeId' => 'employee-devries',
			'period' => '2026-05',
			'status' => 'rejected',
		]);

		$stored = [
			'employeeId' => 'employee-devries',
			'timesheetId' => 'ts-open',
			'startedAt' => '2026-05-01T09:00:00Z',
			'endedAt' => '2026-05-01T17:00:00Z',
		];
		$incoming = [
			'timesheetId' => 'ts-open',
			'startedAt' => '2026-05-01T09:00:00Z',
			'endedAt' => '2026-05-01T17:00:00Z',
			'description' => 'zonder identiteit',
		];

		$event = new ObjectUpdatingEvent(
			$this->entryEntity($incoming, 'entry-1'),
			$this->entryEntity($stored, 'entry-1')
		);
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame('employee-devries', $event->getModifiedData()['employeeId'], 'The stored employee wins, not the acting admin.');
	}//end testUpdateWithoutIncomingEmployeeIdKeepsTheStoredOne()

	/**
	 * Unparseable times and a negative break are refused with their own
	 * structured messages (REQ-TEC-001).
	 *
	 * @return void
	 */
	public function testUnparseableTimesAndNegativeBreakAreRefused(): void {
		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => 'geen-datum',
			'endedAt' => '2026-05-04T17:00:00Z',
		]));
		$this->listener->handle($event);
		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('ongeldig', (string)$event->getErrors()['message']);

		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-05-04T09:00:00Z',
			'endedAt' => '2026-05-04T17:00:00Z',
			'breakMinutes' => -10,
		]));
		$this->listener->handle($event);
		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('nul minuten', (string)$event->getErrors()['message']);
	}//end testUnparseableTimesAndNegativeBreakAreRefused()

	/**
	 * An explicit reparent checks the TARGET's mutability too: a locked
	 * target refuses, while a dangling target (a data problem, not a lock)
	 * lets the write through.
	 *
	 * @return void
	 */
	public function testReparentChecksTheTargetParent(): void {
		$this->store->seed('Timesheet', 'ts-open', [
			'employeeId' => 'employee-jansen',
			'period' => '2026-05',
			'status' => 'rejected',
		]);
		$this->store->seed('Timesheet', 'ts-locked', [
			'employeeId' => 'employee-jansen',
			'period' => '2026-06',
			'status' => 'submitted',
		]);

		$stored = [
			'employeeId' => 'employee-jansen',
			'timesheetId' => 'ts-open',
			'startedAt' => '2026-05-01T09:00:00Z',
			'endedAt' => '2026-05-01T17:00:00Z',
		];

		// Reparent onto a locked timesheet: refused.
		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($stored, ['timesheetId' => 'ts-locked']), 'entry-1'),
			$this->entryEntity($stored, 'entry-1')
		);
		$this->listener->handle($event);
		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('heropenen', (string)$event->getErrors()['message']);

		// Reparent onto a MISSING timesheet: a dangling reference is a data
		// problem for the aggregate recompute, not a lock — allowed.
		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($stored, ['timesheetId' => 'ts-gone']), 'entry-1'),
			$this->entryEntity($stored, 'entry-1')
		);
		$this->listener->handle($event);
		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame('ts-gone', $event->getModifiedData()['timesheetId']);
	}//end testReparentChecksTheTargetParent()

	/**
	 * The instance time zone the stamps are read in.
	 *
	 * @return IDateTimeZone A zone that answers Europe/Amsterdam.
	 */
	private function amsterdam(): IDateTimeZone {
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getDefaultTimeZone')->willReturn(new \DateTimeZone('Europe/Amsterdam'));

		return $zone;
	}//end amsterdam()

	/**
	 * An update that changes the employee moves the entry to that employee's
	 * timesheet for the month, and a locked target refuses.
	 *
	 * @return void
	 */
	public function testAnUpdateThatChangesTheEmployeeMovesTheEntry(): void {
		$this->store->seed('Employee', 'employee-bakker', ['nextcloudUserId' => 'bakker', 'administrationId' => 'ADM-001']);
		$this->store->seed('Timesheet', 'ts-jansen', ['employeeId' => 'employee-jansen', 'period' => '2026-05', 'status' => 'draft']);
		$this->store->seed('Timesheet', 'ts-bakker', ['employeeId' => 'employee-bakker', 'period' => '2026-05', 'status' => 'rejected']);
		$stored = [
			'employeeId' => 'employee-jansen',
			'timesheetId' => 'ts-jansen',
			'startedAt' => '2026-05-06T08:00:00Z',
			'endedAt' => '2026-05-06T12:00:00Z',
		];

		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($stored, ['employeeId' => 'employee-bakker']), 'entry-1'),
			$this->entryEntity($stored, 'entry-1')
		);
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame('ts-bakker', $event->getModifiedData()['timesheetId']);

		$this->store->seed('Timesheet', 'ts-bakker', ['employeeId' => 'employee-bakker', 'period' => '2026-05', 'status' => 'approved']);
		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($stored, ['employeeId' => 'employee-bakker']), 'entry-1'),
			$this->entryEntity($stored, 'entry-1')
		);
		$this->listener->handle($event);
		$this->assertTrue($event->isPropagationStopped(), 'a locked target timesheet refuses the move');
	}//end testAnUpdateThatChangesTheEmployeeMovesTheEntry()

	/**
	 * An update that moves the start into another month moves the entry to
	 * that month's timesheet, created when missing.
	 *
	 * @return void
	 */
	public function testAnUpdateThatChangesTheMonthMovesTheEntry(): void {
		$this->store->seed('Timesheet', 'ts-may', ['employeeId' => 'employee-jansen', 'period' => '2026-05', 'status' => 'draft']);
		$stored = [
			'employeeId' => 'employee-jansen',
			'timesheetId' => 'ts-may',
			'startedAt' => '2026-05-06T08:00:00Z',
			'endedAt' => '2026-05-06T12:00:00Z',
		];
		$moved = ['startedAt' => '2026-06-08T08:00:00Z', 'endedAt' => '2026-06-08T12:00:00Z'];

		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($stored, $moved), 'entry-1'),
			$this->entryEntity($stored, 'entry-1')
		);
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$newId = $event->getModifiedData()['timesheetId'];
		$this->assertNotSame('ts-may', $newId);
		$this->assertCount(2, $this->store->state->objects['Timesheet'], 'the June timesheet is created');

		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($stored, ['description' => 'same month']), 'entry-1'),
			$this->entryEntity($stored, 'entry-1')
		);
		$this->listener->handle($event);
		$this->assertSame('ts-may', $event->getModifiedData()['timesheetId'], 'an unchanged month stays put');
	}//end testAnUpdateThatChangesTheMonthMovesTheEntry()

	/**
	 * A clocked entry just after local midnight lands on the local day and
	 * in the local month's timesheet.
	 *
	 * @return void
	 */
	public function testAClockedEntryAfterLocalMidnightIsStampedWithTheLocalDay(): void {
		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-11-30T23:30:00Z',
			'endedAt' => '2026-12-01T07:30:00Z',
		]));
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame('2026-12-01', $event->getModifiedData()['date']);
		$timesheetId = $event->getModifiedData()['timesheetId'];
		$this->assertSame('2026-12', $this->store->state->objects['Timesheet'][$timesheetId]['period'] ?? null);
	}//end testAClockedEntryAfterLocalMidnightIsStampedWithTheLocalDay()

	/**
	 * A resync that replaces a derived employee id with the real Employee
	 * moves the entry into a timesheet created for that employee and month.
	 *
	 * @return void
	 */
	public function testAnEmployeeChangeCreatesTheTargetTimesheetWhenMissing(): void {
		$this->store->seed('Timesheet', 'ts-derived', ['employeeId' => 'employee-derived', 'period' => '2026-05', 'status' => 'draft']);
		$stored = [
			'employeeId' => 'employee-derived',
			'timesheetId' => 'ts-derived',
			'date' => '2026-05-06',
			'hours' => 4,
		];

		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($stored, ['employeeId' => 'employee-jansen']), 'entry-1'),
			$this->entryEntity($stored, 'entry-1')
		);
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$newId = $event->getModifiedData()['timesheetId'];
		$this->assertNotSame('ts-derived', $newId);
		$this->assertSame('employee-jansen', $this->store->state->objects['Timesheet'][$newId]['employeeId'] ?? null);
		$this->assertSame('2026-05', $this->store->state->objects['Timesheet'][$newId]['period'] ?? null);
	}//end testAnEmployeeChangeCreatesTheTargetTimesheetWhenMissing()

	/**
	 * An entry in a submitted or approved timesheet cannot move out of it:
	 * the employee change is refused until the timesheet is reopened.
	 *
	 * @return void
	 */
	public function testALockedStoredTimesheetRefusesTheMove(): void {
		$this->store->seed('Employee', 'employee-bakker', ['nextcloudUserId' => 'bakker', 'administrationId' => 'ADM-001']);
		$this->store->seed('Timesheet', 'ts-jansen', ['employeeId' => 'employee-jansen', 'period' => '2026-05', 'status' => 'approved']);
		$this->store->seed('Timesheet', 'ts-bakker', ['employeeId' => 'employee-bakker', 'period' => '2026-05', 'status' => 'draft']);
		$stored = [
			'employeeId' => 'employee-jansen',
			'timesheetId' => 'ts-jansen',
			'origin' => 'migration',
			'startedAt' => '2026-05-06T08:00:00Z',
			'endedAt' => '2026-05-06T12:00:00Z',
		];

		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($stored, ['employeeId' => 'employee-bakker']), 'entry-1'),
			$this->entryEntity($stored, 'entry-1')
		);
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped(), 'an approved stored timesheet refuses the move, also for an imported entry');
	}//end testALockedStoredTimesheetRefusesTheMove()

	/**
	 * A month change into a period whose only timesheet is submitted is
	 * refused rather than booked into a second timesheet for that month.
	 *
	 * @return void
	 */
	public function testAMonthChangeIntoALockedPeriodIsRefused(): void {
		$this->store->seed('Timesheet', 'ts-may', ['employeeId' => 'employee-jansen', 'period' => '2026-05', 'status' => 'draft']);
		$this->store->seed('Timesheet', 'ts-june', ['employeeId' => 'employee-jansen', 'period' => '2026-06', 'status' => 'submitted']);
		$stored = [
			'employeeId' => 'employee-jansen',
			'timesheetId' => 'ts-may',
			'startedAt' => '2026-05-06T08:00:00Z',
			'endedAt' => '2026-05-06T12:00:00Z',
		];

		$event = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($stored, ['startedAt' => '2026-06-08T08:00:00Z', 'endedAt' => '2026-06-08T12:00:00Z']), 'entry-1'),
			$this->entryEntity($stored, 'entry-1')
		);
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertCount(2, $this->store->state->objects['Timesheet'], 'no second June timesheet is created');
	}//end testAMonthChangeIntoALockedPeriodIsRefused()

	/**
	 * A booking without start and end keeps its own date and month, also on
	 * an instance west of UTC.
	 *
	 * @return void
	 */
	public function testADayBookingKeepsItsDateInAnyTimeZone(): void {
		$event = new ObjectCreatingEvent($this->entryEntity(['date' => '2026-12-01', 'hours' => 8]));
		$this->listenerIn(zone: 'America/New_York')->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame('2026-12-01', $event->getModifiedData()['date']);
		$timesheetId = $event->getModifiedData()['timesheetId'];
		$this->assertSame('2026-12', $this->store->state->objects['Timesheet'][$timesheetId]['period'] ?? null);
	}//end testADayBookingKeepsItsDateInAnyTimeZone()

	/**
	 * A non-refusal failure (infrastructure, not validation) fails CLOSED
	 * with the generic Dutch message — a half-stamped entry would silently
	 * vanish from every @me page, which is worse than a refused write.
	 *
	 * @return void
	 */
	public function testInfrastructureFailureFailsClosed(): void {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('resolveSchemaSlug')->willReturn('timeentry');
		$gateway->method('findObjectData')->willThrowException(new \RuntimeException('register down'));

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$listener = new TimeEntryStampListener(
			gateway: $gateway,
			userSession: $session,
			marker: new InternalWriteMarker(),
			logger: new NullLogger(),
			hoursDeriver: new TimeEntryHoursDeriver(),
			activities: new TimeActivityCatalog(store: $gateway),
			timeZone: $this->amsterdam()
		);

		$event = new ObjectCreatingEvent($this->entryEntity([
			'employeeId' => 'employee-jansen',
			'startedAt' => '2026-05-04T09:00:00Z',
			'endedAt' => '2026-05-04T17:00:00Z',
		]));
		$listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('niet worden verwerkt', (string)$event->getErrors()['message']);
	}//end testInfrastructureFailureFailsClosed()

	/**
	 * A timer start is stamped with the timer marker, not collapsed to manual.
	 *
	 * THE DEFECT THIS PINS. `origin` is stamped through an allowlist, and the
	 * allowlist did not contain `timer`. A started timer was therefore stored as
	 * `manual`, and `RunningTimerService` looks a running timer up BY that
	 * marker, so the entry it had just written was invisible to it. The timer
	 * ran, no second start was ever refused, and every layer reported success.
	 * Found by an e2e assertion on the stored row, not by any check that read
	 * the response.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-an-entry-without-an-end-is-a-running-timer-not-a-defective-booking
	 */
	public function testATimerStartIsStampedWithTheTimerMarker(): void {
		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-05-04T09:00:00Z',
			'origin' => 'timer',
			'domainObjectType' => 'dossiq:case',
			'domainObjectRef' => 'case-uuid',
		]));

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped(), 'A running timer is a legitimate write.');
		$modified = $event->getModifiedData();
		$this->assertSame('timer', $modified['origin'], 'Without the marker the running timer is invisible to its own lookup.');
		$this->assertSame(0.0, $modified['hours'], 'Work that has not finished is worth zero hours.');
	}//end testATimerStartIsStampedWithTheTimerMarker()

	/**
	 * A FINISHED booking cannot dress itself up as a timer.
	 *
	 * The marker decides which rows the one-timer-per-user rule looks at, so a
	 * closed entry carrying it would be counted as a timer that can never be
	 * stopped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-an-entry-without-an-end-is-a-running-timer-not-a-defective-booking
	 */
	public function testAFinishedBookingClaimingTheTimerMarkerIsStampedManual(): void {
		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-05-04T09:00:00Z',
			'endedAt' => '2026-05-04T11:00:00Z',
			'origin' => 'timer',
		]));

		$this->listener->handle($event);

		$modified = $event->getModifiedData();
		$this->assertSame('manual', $modified['origin'], 'Provenance is a claim an employee does not get to make freely.');
		$this->assertSame(2.0, $modified['hours']);
	}//end testAFinishedBookingClaimingTheTimerMarkerIsStampedManual()


	/**
	 * Golden matrix of the parent lock: which writes land on which timesheet
	 * and which are refused, so the guard order is pinned in one place.
	 *
	 * @return void
	 */
	public function testTheParentLockMatrix(): void {
		$this->store->seed('Timesheet', 'ts-draft', ['employeeId' => 'employee-jansen', 'period' => '2026-05', 'status' => 'draft']);
		$this->store->seed('Timesheet', 'ts-rejected', ['employeeId' => 'employee-jansen', 'period' => '2026-05', 'status' => 'rejected']);
		$this->store->seed('Timesheet', 'ts-approved', ['employeeId' => 'employee-jansen', 'period' => '2026-04', 'status' => 'approved']);
		$stored = ['employeeId' => 'employee-jansen', 'timesheetId' => 'ts-draft', 'startedAt' => '2026-05-04T09:00:00Z', 'endedAt' => '2026-05-04T17:00:00Z'];
		$outcome = function (array $incoming, ?array $old): array {
			$event = ($old === null)
				? new ObjectCreatingEvent($this->entryEntity($incoming))
				: new ObjectUpdatingEvent($this->entryEntity($incoming, 'entry-1'), $this->entryEntity($old, 'entry-1'));
			$this->listener->handle($event);
			return $event->isPropagationStopped() === true ? ['refused'] : ['landed', $event->getModifiedData()['timesheetId'] ?? null];
		};

		$this->assertSame(
			[
				'update keeps its parent' => ['landed', 'ts-draft'],
				'update without a parent keeps the stored one' => ['landed', 'ts-draft'],
				'reparent to a rejected timesheet' => ['landed', 'ts-rejected'],
				'reparent to an approved timesheet' => ['refused'],
				'update under an approved parent' => ['refused'],
				'create without a parent finds the draft' => ['landed', 'ts-draft'],
				'create onto an approved timesheet' => ['refused'],
			],
			[
				'update keeps its parent' => $outcome(array_merge($stored, ['description' => 'x']), $stored),
				'update without a parent keeps the stored one' => $outcome(array_diff_key($stored, ['timesheetId' => true]), $stored),
				'reparent to a rejected timesheet' => $outcome(array_merge($stored, ['timesheetId' => 'ts-rejected']), $stored),
				'reparent to an approved timesheet' => $outcome(array_merge($stored, ['timesheetId' => 'ts-approved']), $stored),
				'update under an approved parent' => $outcome(array_merge($stored, ['timesheetId' => 'ts-draft']), array_merge($stored, ['timesheetId' => 'ts-approved'])),
				'create without a parent finds the draft' => $outcome(array_diff_key($stored, ['timesheetId' => true]), null),
				'create onto an approved timesheet' => $outcome(array_merge($stored, ['timesheetId' => 'ts-approved']), null),
			]
		);
	}//end testTheParentLockMatrix()
	/**
	 * A new entry on a draft timesheet carries approvalState draft, and a
	 * client-sent approved state and approval time are overwritten
	 * (time-entry-approval-state D2).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-approval-state/spec.md#Requirement:-A-time-entry-SHALL-carry-the-approval-state-of-its-timesheet-(REQ-TAS-001)
	 */
	public function testAClientCannotApproveItsOwnEntry(): void {
		$event = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-09-07T09:00:00Z',
			'endedAt' => '2026-09-07T13:00:00Z',
			'approvalState' => 'approved',
			'approvedAt' => '2026-09-07T13:00:00Z',
		]));

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$modified = $event->getModifiedData();
		$this->assertSame('draft', $modified['approvalState']);
		$this->assertArrayHasKey('approvedAt', $modified);
		$this->assertNull($modified['approvedAt']);
	}//end testAClientCannotApproveItsOwnEntry()

	/**
	 * An entry written under a rejected timesheet carries approvalState
	 * rejected, on create and on update.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-approval-state/spec.md#Requirement:-A-time-entry-SHALL-carry-the-approval-state-of-its-timesheet-(REQ-TAS-001)
	 */
	public function testAnEntryOnARejectedTimesheetCarriesRejected(): void {
		$this->store->seed('Timesheet', 'ts-rejected', [
			'employeeId' => 'employee-jansen',
			'period' => '2026-09',
			'status' => 'rejected',
		]);

		$create = new ObjectCreatingEvent($this->entryEntity([
			'startedAt' => '2026-09-08T09:00:00Z',
			'endedAt' => '2026-09-08T12:00:00Z',
			'approvalState' => 'draft',
		]));
		$this->listener->handle($create);

		$this->assertFalse($create->isPropagationStopped());
		$this->assertSame('ts-rejected', $create->getModifiedData()['timesheetId']);
		$this->assertSame('rejected', $create->getModifiedData()['approvalState']);

		$stored = [
			'employeeId' => 'employee-jansen',
			'timesheetId' => 'ts-rejected',
			'startedAt' => '2026-09-08T09:00:00Z',
			'endedAt' => '2026-09-08T12:00:00Z',
			'approvalState' => 'draft',
		];
		$update = new ObjectUpdatingEvent(
			$this->entryEntity(array_merge($stored, ['endedAt' => '2026-09-08T13:00:00Z', 'approvalState' => 'approved']), 'entry-1'),
			$this->entryEntity($stored, 'entry-1')
		);
		$this->listener->handle($update);

		$this->assertFalse($update->isPropagationStopped());
		$this->assertSame('rejected', $update->getModifiedData()['approvalState']);
		$this->assertNull($update->getModifiedData()['approvedAt']);
	}//end testAnEntryOnARejectedTimesheetCarriesRejected()

	/**
	 * A booking under a submitted timesheet cannot have its hours edited;
	 * once `reopen` returns the timesheet to draft, the same edit passes
	 * (time-entry-capture REQ-TEC-005).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md
	 */
	public function testASubmittedBookingIsLockedUntilTheTimesheetIsReopened(): void {
		$this->store->seed('Timesheet', 'ts-05', [
			'employeeId' => 'employee-jansen',
			'period' => '2026-05',
			'status' => 'submitted',
		]);
		$stored = [
			'employeeId' => 'employee-jansen',
			'timesheetId' => 'ts-05',
			'date' => '2026-05-04',
			'hours' => 8.0,
		];
		$edit = function () use ($stored): ObjectUpdatingEvent {
			$event = new ObjectUpdatingEvent(
				$this->entryEntity(array_merge($stored, ['hours' => 6.0]), 'entry-5'),
				$this->entryEntity($stored, 'entry-5')
			);
			$this->listener->handle($event);
			return $event;
		};

		$refused = $edit();
		$this->assertTrue($refused->isPropagationStopped(), 'an hours edit under a submitted timesheet is refused');
		$this->assertStringContainsString('heropenen', (string)$refused->getErrors()['message']);

		// The reopen transition returns the timesheet to draft.
		$this->store->seed('Timesheet', 'ts-05', [
			'employeeId' => 'employee-jansen',
			'period' => '2026-05',
			'status' => 'draft',
		]);

		$accepted = $edit();
		$this->assertFalse($accepted->isPropagationStopped(), 'after reopening, the entry accepts edits again');

	}//end testASubmittedBookingIsLockedUntilTheTimesheetIsReopened()

}//end class
