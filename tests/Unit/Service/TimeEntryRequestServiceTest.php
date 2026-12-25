<?php

/**
 * TimeEntryRequestService unit tests
 *
 * The two time-entry seams sibling apps use: booking hours as a humaniq
 * TimeEntry and reading entries back.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Event\TimeEntriesRequestedEvent;
use OCA\Humaniq\Event\TimeEntryRequestedEvent;
use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Service\HumaniqRoles;
use OCA\Humaniq\Service\OrgLookupInterface;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\Humaniq\Service\TimeEntryRequestService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Booking and reading hours for a sibling app.
 */
class TimeEntryRequestServiceTest extends TestCase {

	/**
	 * A caller-chosen entry id.
	 *
	 * @var string
	 */
	private const ENTRY_ID = '5b0c1f7e-3d2a-5c1b-9e8f-0a1b2c3d4e5f';

	/**
	 * An Employee id a sync already knows.
	 *
	 * @var string
	 */
	private const EMPLOYEE_ID = '7d1e2f3a-4b5c-5d6e-8f90-a1b2c3d4e5f6';


	/**
	 * The register door.
	 *
	 * @var RecordStoreInterface&MockObject
	 */
	private RecordStoreInterface $store;

	/**
	 * The Employee lookup.
	 *
	 * @var OrgLookupInterface&MockObject
	 */
	private OrgLookupInterface $people;

	/**
	 * The role checks.
	 *
	 * @var HumaniqRoles&MockObject
	 */
	private HumaniqRoles $roles;

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $session;

	/**
	 * The subject.
	 *
	 * @var TimeEntryRequestService
	 */
	private TimeEntryRequestService $service;

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = $this->createMock(RecordStoreInterface::class);
		$this->people = $this->createMock(OrgLookupInterface::class);
		$this->roles = $this->createMock(HumaniqRoles::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->service = new TimeEntryRequestService($this->store, $this->people, $this->roles, $this->session);
	}//end setUp()

	/**
	 * A valid request for pipelinq's billing line.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return TimeEntryRequestedEvent
	 */
	private function booking(array $overrides = []): TimeEntryRequestedEvent {
		return new TimeEntryRequestedEvent(
			'pipelinq',
			array_merge(
				[
					'user' => 'alice',
					'date' => '2026-11-20',
					'hours' => '2.5',
					'description' => ' Intake call ',
					'domainObjectType' => 'pipelinq:billingTimeEntry',
					'domainObjectRef' => 'line-1',
				],
				$overrides
			)
		);
	}//end booking()

	/**
	 * A saved object as OpenRegister returns it: a serialisable entity.
	 *
	 * @param array<string, mixed> $data The serialised row.
	 *
	 * @return object
	 */
	private function entity(array $data): object {
		return new class($data) implements \JsonSerializable {
			/**
			 * @param array<string, mixed> $data The row.
			 */
			public function __construct(private readonly array $data) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}//end entity()

	/**
	 * Sign a user in.
	 *
	 * @param string $uid The uid.
	 *
	 * @return void
	 */
	private function signIn(string $uid): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * The hours are saved for the user's Employee, through the ordinary save,
	 * with the line as host object and origin import.
	 *
	 * @return void
	 */
	public function testABookingIsSavedForTheUsersEmployee(): void {
		$this->people->method('findEmployeeByUserId')->with('alice')->willReturn(['id' => 'emp-1']);
		$this->store->method('findFiltered')->willReturn([]);
		$this->store->expects($this->once())->method('save')
			->with(
				[
					'date' => '2026-11-20',
					'hours' => 2.5,
					'description' => 'Intake call',
					'origin' => 'import',
					'domainObjectType' => 'pipelinq:billingTimeEntry',
					'domainObjectRef' => 'line-1',
					'employeeId' => 'emp-1',
				],
				'TimeEntry'
			)
			->willReturn($this->entity(['id' => 'te-1', 'date' => '2026-11-20', 'hours' => 2.5, 'userId' => 'alice']));

		$event = $this->booking();
		$this->service->book($event);

		$this->assertNull($event->getRefusal());
		$this->assertTrue($event->getResult()['created']);
		$this->assertSame('te-1', $event->getResult()['entry']['id']);
		$this->assertSame(2.5, $event->getResult()['entry']['hours']);
		$this->assertTrue($event->isHandled());
	}//end testABookingIsSavedForTheUsersEmployee()

	/**
	 * Booked hours are stored rounded to four decimals.
	 *
	 * @return void
	 */
	public function testBookedHoursAreRoundedToFourDecimals(): void {
		$this->people->method('findEmployeeByUserId')->with('alice')->willReturn(['id' => 'emp-1']);
		$this->store->method('findFiltered')->willReturn([]);
		$this->store->expects($this->once())->method('save')
			->with($this->callback(static fn (array $data): bool => $data['hours'] === 1.3333), 'TimeEntry')
			->willReturn($this->entity(['id' => 'te-1', 'date' => '2026-11-20', 'hours' => 1.3333, 'userId' => 'alice']));

		$event = $this->booking(['hours' => '1.333333']);
		$this->service->book($event);

		$this->assertNull($event->getRefusal());
	}

	/**
	 * A booking without an object is saved without one, and a migration keeps
	 * its origin.
	 *
	 * @return void
	 */
	public function testABookingWithoutAnObjectAndAMigrationOrigin(): void {
		$this->people->method('findEmployeeByUserId')->willReturn(['@self' => ['id' => 'emp-1']]);
		$this->store->expects($this->never())->method('findFiltered');
		$this->store->expects($this->once())->method('save')
			->with($this->callback(static fn (array $p): bool => $p['origin'] === 'migration' && isset($p['domainObjectRef']) === false && isset($p['description']) === false))
			->willReturn($this->entity(['id' => 'te-2']));

		$event = $this->booking(['domainObjectType' => null, 'domainObjectRef' => '', 'description' => null, 'origin' => 'migration']);
		$this->service->book($event);

		$this->assertTrue($event->getResult()['created']);
	}//end testABookingWithoutAnObjectAndAMigrationOrigin()

	/**
	 * Asked again for the same object, humaniq answers with the stored entry.
	 *
	 * @return void
	 */
	public function testTheSameObjectIsBookedOnce(): void {
		$this->people->method('findEmployeeByUserId')->willReturn(['id' => 'emp-1']);
		$this->store->method('findFiltered')
			->with('TimeEntry', ['domainObjectType' => 'pipelinq:billingTimeEntry', 'domainObjectRef' => 'line-1'])
			->willReturn([['id' => 'te-1', 'hours' => '2.5', 'userId' => 'alice']]);
		$this->store->expects($this->never())->method('save');

		$event = $this->booking();
		$this->service->book($event);

		$this->assertFalse($event->getResult()['created']);
		$this->assertSame('te-1', $event->getResult()['entry']['id']);
		$this->assertSame(2.5, $event->getResult()['entry']['hours']);
	}//end testTheSameObjectIsBookedOnce()

	/**
	 * REQ-TEC-013: a new id creates the entry under that id, without the
	 * per-object lookup, so several entries may share one host object.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sibling-app-MAY-name-the-id-of-its-entry-to-keep-it-in-step-(REQ-TEC-013)
	 */
	public function testANewIdCreatesTheEntryUnderIt(): void {
		$this->people->method('findEmployeeByUserId')->willReturn(['id' => 'emp-1']);
		$this->store->expects($this->never())->method('findFiltered');
		$this->store->method('findObjectData')->with(self::ENTRY_ID, 'TimeEntry')->willReturn(null);
		$this->store->expects($this->once())->method('save')
			->with(
				$this->callback(static fn (array $p): bool => $p['origin'] === 'migration' && $p['employeeId'] === 'emp-1' && $p['hours'] === 1.3333 && isset($p['id']) === false && isset($p['user']) === false),
				'TimeEntry',
				self::ENTRY_ID
			)
			->willReturn($this->entity(['date' => '2026-11-20', 'hours' => 2.5]));

		$event = $this->booking(['id' => self::ENTRY_ID, 'origin' => 'migration', 'hours' => '1.3333']);
		$this->service->book($event);

		$this->assertNull($event->getRefusal());
		$this->assertSame(['created' => true, 'updated' => false], array_intersect_key($event->getResult(), ['created' => 1, 'updated' => 1]));
		$this->assertSame(self::ENTRY_ID, $event->getResult()['entry']['id']);
	}//end testANewIdCreatesTheEntryUnderIt()

	/**
	 * REQ-TEC-013: a background sync names the Employee and the booking
	 * details itself; a signed-in non-HR caller may not name an Employee.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sibling-app-MAY-name-the-id-of-its-entry-to-keep-it-in-step-(REQ-TEC-013)
	 */
	public function testASyncNamesTheEmployeeAndTheDetails(): void {
		$this->people->expects($this->never())->method('findEmployeeByUserId');
		$this->store->method('findObjectData')->willReturn(null);
		$this->store->expects($this->once())->method('save')
			->with(
				$this->callback(static fn (array $p): bool => $p['employeeId'] === self::EMPLOYEE_ID && $p['billable'] === false && $p['projectId'] === self::EMPLOYEE_ID && $p['allocationKey'] === 'ACC-1' && $p['sourceStatus'] === 'active'),
				'TimeEntry',
				self::ENTRY_ID
			)
			->willReturn($this->entity([]));

		$request = [
			'user' => null,
			'employeeId' => self::EMPLOYEE_ID,
			'id' => self::ENTRY_ID,
			'origin' => 'migration',
			'billable' => false,
			'projectId' => self::EMPLOYEE_ID,
			'allocationKey' => 'ACC-1',
			'sourceStatus' => 'active',
		];
		$event = $this->booking($request);
		$this->service->book($event);
		$this->assertNull($event->getRefusal());

		$this->signIn('bob');
		$this->roles->method('isHr')->willReturn(false);
		$signedIn = $this->booking($request);
		$this->service->book($signedIn);
		$this->assertSame('not-allowed', $signedIn->getRefusal()['code']);
	}//end testASyncNamesTheEmployeeAndTheDetails()

	/**
	 * REQ-TEC-016: an id with only a source status marks the stored entry and
	 * changes nothing else; marking it again saves nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sync-MAY-mark-an-entry-by-its-id-alone-(REQ-TEC-016)
	 */
	public function testAnIdAloneMarksTheEntry(): void {
		$stored = ['@self' => ['id' => self::ENTRY_ID], 'date' => '2026-11-20', 'hours' => '2.5', 'origin' => 'migration', 'timesheetId' => 'ts-1'];
		$this->store->method('findObjectData')->willReturnOnConsecutiveCalls($stored, $stored + ['sourceStatus' => 'removed-in-tempo'], null);
		$this->store->expects($this->once())->method('save')
			->with(['date' => '2026-11-20', 'hours' => '2.5', 'origin' => 'migration', 'timesheetId' => 'ts-1', 'sourceStatus' => 'removed-in-tempo'], 'TimeEntry', self::ENTRY_ID)
			->willReturn($this->entity(['id' => self::ENTRY_ID]));
		$this->people->expects($this->never())->method('findEmployeeByUserId');

		$mark = ['id' => self::ENTRY_ID, 'sourceStatus' => 'removed-in-tempo'];
		$first = new TimeEntryRequestedEvent('integriq', $mark);
		$this->service->book($first);
		$this->assertTrue($first->getResult()['updated']);

		$again = new TimeEntryRequestedEvent('integriq', $mark);
		$this->service->book($again);
		$this->assertFalse($again->getResult()['updated']);

		$unknown = new TimeEntryRequestedEvent('integriq', $mark);
		$this->service->book($unknown);
		$this->assertSame('not-allowed', $unknown->getRefusal()['code']);
	}//end testAnIdAloneMarksTheEntry()

	/**
	 * REQ-TEC-016: a mark with an unknown status, or from a signed-in user who
	 * is not HR, is refused before anything is read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sync-MAY-mark-an-entry-by-its-id-alone-(REQ-TEC-016)
	 */
	public function testABadOrForeignMarkIsRefused(): void {
		$this->store->expects($this->never())->method('findObjectData');
		$this->store->expects($this->never())->method('save');

		$bad = new TimeEntryRequestedEvent('integriq', ['id' => self::ENTRY_ID, 'sourceStatus' => 'gone']);
		$this->service->book($bad);
		$this->assertSame('invalid-request', $bad->getRefusal()['code']);

		$this->signIn('bob');
		$this->roles->method('isHr')->willReturn(false);
		$foreign = new TimeEntryRequestedEvent('integriq', ['id' => self::ENTRY_ID, 'sourceStatus' => 'removed-in-tempo']);
		$this->service->book($foreign);
		$this->assertSame('not-allowed', $foreign->getRefusal()['code']);
	}//end testABadOrForeignMarkIsRefused()

	/**
	 * REQ-TEC-013: a save the stamping listener refuses, or one that fails,
	 * becomes a refusal of the command.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sibling-app-MAY-name-the-id-of-its-entry-to-keep-it-in-step-(REQ-TEC-013)
	 */
	public function testAFailedKeepInStepSaveIsRefused(): void {
		$this->people->method('findEmployeeByUserId')->willReturn(['id' => 'emp-1']);
		$this->store->method('findObjectData')->willReturn(null);
		$this->store->method('save')->willReturnOnConsecutiveCalls(
			$this->throwException(new HoursWriteRefusedException('De periode is goedgekeurd.')),
			$this->throwException(new RuntimeException('database down'))
		);

		$locked = $this->booking(['id' => self::ENTRY_ID, 'origin' => 'migration']);
		$this->service->book($locked);
		$this->assertSame(['code' => 'refused', 'reason' => 'De periode is goedgekeurd.'], array_intersect_key($locked->getRefusal(), ['code' => 1, 'reason' => 1]));

		$down = $this->booking(['id' => self::ENTRY_ID, 'origin' => 'migration']);
		$this->service->book($down);
		$this->assertSame('unavailable', $down->getRefusal()['code']);
	}//end testAFailedKeepInStepSaveIsRefused()

	/**
	 * REQ-TEC-013: a known id is updated with the request over the stored
	 * fields; the same request again changes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-A-sibling-app-MAY-name-the-id-of-its-entry-to-keep-it-in-step-(REQ-TEC-013)
	 */
	public function testAKnownIdIsUpdatedOnlyWhenItChanged(): void {
		$stored = [
			'@self' => ['id' => self::ENTRY_ID],
			'date' => '2026-11-20',
			'hours' => '2.5',
			'description' => 'Intake call',
			'origin' => 'migration',
			'domainObjectType' => 'pipelinq:billingTimeEntry',
			'domainObjectRef' => 'line-1',
			'employeeId' => 'emp-1',
			'timesheetId' => 'ts-1',
		];
		$this->people->method('findEmployeeByUserId')->willReturn(['id' => 'emp-1']);
		$this->store->method('findObjectData')->willReturn($stored);
		$this->store->expects($this->once())->method('save')
			->with(
				$this->callback(static fn (array $p): bool => $p['hours'] === 3.0 && $p['timesheetId'] === 'ts-1' && isset($p['@self']) === false),
				'TimeEntry',
				self::ENTRY_ID
			)
			->willReturn($this->entity(['id' => self::ENTRY_ID, 'hours' => 3.0]));

		$same = $this->booking(['id' => self::ENTRY_ID, 'origin' => 'migration']);
		$this->service->book($same);
		$this->assertSame(['created' => false, 'updated' => false], array_intersect_key($same->getResult(), ['created' => 1, 'updated' => 1]));

		$changed = $this->booking(['id' => self::ENTRY_ID, 'origin' => 'migration', 'hours' => 3]);
		$this->service->book($changed);
		$this->assertSame(['created' => false, 'updated' => true], array_intersect_key($changed->getResult(), ['created' => 1, 'updated' => 1]));
	}//end testAKnownIdIsUpdatedOnlyWhenItChanged()

	/**
	 * REQ-TEC-013: an entry typed by hand cannot be taken over by its id, and
	 * an id or source status of the wrong shape is refused unread.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/time-entry-request-upsert/specs/time-entry-capture/spec.md#Requirement:-Only-an-entry-an-app-booked-can-be-kept-in-step-by-its-id-(REQ-TEC-014)
	 */
	public function testAHandTypedEntryAndBadShapesAreRefused(): void {
		$this->people->method('findEmployeeByUserId')->willReturn(['id' => 'emp-1']);
		$this->store->method('findObjectData')->willReturn(['@self' => ['id' => self::ENTRY_ID], 'origin' => 'manual', 'hours' => '1']);
		$this->store->expects($this->never())->method('save');

		$handTyped = $this->booking(['id' => self::ENTRY_ID]);
		$this->service->book($handTyped);
		$this->assertSame('not-allowed', $handTyped->getRefusal()['code']);

		foreach ([['id' => 'not-a-uuid'], ['sourceStatus' => 'gone'], ['employeeId' => 'emp-1'], ['billable' => 'yes']] as $bad) {
			$event = $this->booking($bad);
			$this->service->book($event);
			$this->assertSame('invalid-request', $event->getRefusal()['code']);
		}
	}//end testAHandTypedEntryAndBadShapesAreRefused()

	/**
	 * Every invalid shape is refused before anything is read or saved.
	 *
	 * @return void
	 */
	public function testAnInvalidRequestIsRefused(): void {
		$this->store->expects($this->never())->method('save');
		$this->people->expects($this->never())->method('findEmployeeByUserId');

		foreach ([
			['user' => '  '],
			['date' => '2026-02-30'],
			['date' => '20-11-2026'],
			['hours' => 0],
			['hours' => 24.5],
			['hours' => 'many'],
			['domainObjectRef' => null],
			['domainObjectType' => 'billing line'],
			['origin' => 'timer'],
		] as $overrides) {
			$event = $this->booking($overrides);
			$this->service->book($event);
			$this->assertSame('invalid-request', $event->getRefusal()['code'] ?? null, json_encode($overrides));
			$this->assertNull($event->getResult());
		}
	}//end testAnInvalidRequestIsRefused()

	/**
	 * A user without an Employee has nowhere for the hours to go.
	 *
	 * @return void
	 */
	public function testAUserWithoutAnEmployeeIsRefused(): void {
		$this->people->method('findEmployeeByUserId')->willReturn(null);
		$this->store->expects($this->never())->method('save');

		$event = $this->booking();
		$this->service->book($event);

		$this->assertSame('no-employee', $event->getRefusal()['code']);
	}//end testAUserWithoutAnEmployeeIsRefused()

	/**
	 * A signed-in caller outside HR books only their own hours; HR may book
	 * for anyone, and the user themself may too.
	 *
	 * @return void
	 */
	public function testOnlyHrBooksForAnotherUser(): void {
		$this->signIn('bob');
		$this->roles->method('isHr')->willReturnOnConsecutiveCalls(false, true);
		$this->people->method('findEmployeeByUserId')->willReturn(['id' => 'emp-1']);
		$this->store->method('findFiltered')->willReturn([]);
		$this->store->method('save')->willReturn($this->entity(['id' => 'te-1']));

		$refused = $this->booking();
		$this->service->book($refused);
		$this->assertSame('not-allowed', $refused->getRefusal()['code']);

		$asHr = $this->booking();
		$this->service->book($asHr);
		$this->assertTrue($asHr->getResult()['created']);

		$own = $this->booking(['user' => 'bob']);
		$this->service->book($own);
		$this->assertTrue($own->getResult()['created']);
	}//end testOnlyHrBooksForAnotherUser()

	/**
	 * The stamping listener's refusal (a closed period) reaches the asking
	 * app as a reason; any other failure as unavailable.
	 *
	 * @return void
	 */
	public function testASaveRefusalIsPassedOn(): void {
		$this->people->method('findEmployeeByUserId')->willReturn(['id' => 'emp-1']);
		$this->store->method('findFiltered')->willReturn([]);
		$this->store->method('save')->willReturnOnConsecutiveCalls(
			$this->throwException(new HoursWriteRefusedException('De periode is goedgekeurd.')),
			$this->throwException(new RuntimeException('database down'))
		);

		$closed = $this->booking();
		$this->service->book($closed);
		$this->assertSame(['code' => 'refused', 'reason' => 'De periode is goedgekeurd.'], $closed->getRefusal());

		$down = $this->booking();
		$this->service->book($down);
		$this->assertSame('unavailable', $down->getRefusal()['code']);
	}//end testASaveRefusalIsPassedOn()

	/**
	 * Without a signed-in user every requested entry that exists is read; a
	 * missing one is absent.
	 *
	 * @return void
	 */
	public function testARepairStepReadsEveryRequestedEntry(): void {
		$this->store->method('findObjectData')->willReturnMap(
			[
				['te-1', 'TimeEntry', ['id' => 'te-1', 'hours' => 2, 'date' => '2026-11-20', 'userId' => 'alice', 'secret' => 'x']],
				['te-2', 'TimeEntry', ['@self' => ['id' => 'te-2'], 'hours' => '1.25', 'userId' => 'bob']],
				['gone', 'TimeEntry', null],
			]
		);

		$event = new TimeEntriesRequestedEvent('pipelinq', ['te-1', ' te-2 ', 'gone', 'te-1', '']);
		$this->service->read($event);

		$entries = $event->getEntries();
		$this->assertSame(['te-1', 'te-2'], array_keys($entries));
		$this->assertSame(2.0, $entries['te-1']['hours']);
		$this->assertSame(1.25, $entries['te-2']['hours']);
		$this->assertSame('te-2', $entries['te-2']['id']);
		$this->assertArrayNotHasKey('secret', $entries['te-1']);
		$this->assertNull($entries['te-2']['date']);
	}//end testARepairStepReadsEveryRequestedEntry()

	/**
	 * A signed-in employee outside HR and payroll reads only their own.
	 *
	 * @return void
	 */
	public function testAnEmployeeReadsOnlyTheirOwnEntries(): void {
		$this->signIn('alice');
		$this->roles->method('isHr')->willReturn(false);
		$this->roles->method('isPayroll')->willReturn(false);
		$this->store->method('findObjectData')->willReturnMap(
			[
				['te-1', 'TimeEntry', ['id' => 'te-1', 'hours' => 2, 'userId' => 'alice']],
				['te-2', 'TimeEntry', ['id' => 'te-2', 'hours' => 3, 'userId' => 'bob']],
			]
		);

		$event = new TimeEntriesRequestedEvent('pipelinq', ['te-1', 'te-2']);
		$this->service->read($event);

		$this->assertSame(['te-1'], array_keys($event->getEntries()));
	}//end testAnEmployeeReadsOnlyTheirOwnEntries()

	/**
	 * Payroll reads every entry; a register that cannot be read refuses
	 * rather than answering zero hours.
	 *
	 * @return void
	 */
	public function testPayrollReadsAllAndAFailedReadIsRefused(): void {
		$this->signIn('pat');
		$this->roles->method('isHr')->willReturn(false);
		$this->roles->method('isPayroll')->willReturn(true);
		$this->store->method('findObjectData')->willReturnOnConsecutiveCalls(
			['id' => 'te-2', 'hours' => 3, 'userId' => 'bob'],
			$this->throwException(new RuntimeException('down'))
		);

		$all = new TimeEntriesRequestedEvent('pipelinq', ['te-2']);
		$this->service->read($all);
		$this->assertSame(['te-2'], array_keys($all->getEntries()));

		$failed = new TimeEntriesRequestedEvent('pipelinq', ['te-2']);
		$this->service->read($failed);
		$this->assertSame('unavailable', $failed->getRefusal()['code']);
		$this->assertSame([], $failed->getEntries());
	}//end testPayrollReadsAllAndAFailedReadIsRefused()
}//end class
