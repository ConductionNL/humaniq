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
