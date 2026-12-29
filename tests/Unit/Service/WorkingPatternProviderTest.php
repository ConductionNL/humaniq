<?php

/**
 * Tests for humaniq's working-pattern provider and its answer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Humaniq\Listener\RegisterWorkingPatternProviderListener;
use OCA\Humaniq\Service\HumaniqWorkingPatternProvider;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\Humaniq\Service\WorkingHoursService;
use OCA\Humaniq\Service\WorkingPatternAnswer;
use OCA\OpenRegister\Service\Flow\Timer\RegisterWorkingPatternProvidersEvent;
use OCA\OpenRegister\Service\Flow\Timer\WorkingPatternProviders;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The provider answers OpenRegister's term engine from humaniq's records.
 */
#[CoversClass(\OCA\Humaniq\Service\HumaniqWorkingPatternProvider::class)]
#[CoversClass(\OCA\Humaniq\Service\WorkingPatternAnswer::class)]
#[CoversClass(\OCA\Humaniq\Listener\RegisterWorkingPatternProviderListener::class)]
#[UsesClass(\OCA\Humaniq\Service\EmployeeWorkingTime::class)]
#[UsesClass(\OCA\Humaniq\Service\WorkingDay::class)]
#[UsesClass(\OCA\Humaniq\Service\WorkingHoursService::class)]
#[UsesClass(\OCA\Humaniq\Service\WorkingTimeSources::class)]
class WorkingPatternProviderTest extends TestCase {

	/**
	 * A provider over the given rows, with today at 2026-12-07 (a Monday).
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows Rows by schema.
	 *
	 * @return HumaniqWorkingPatternProvider
	 */
	private function provider(array $rows): HumaniqWorkingPatternProvider {
		$store = $this->createMock(originalClassName: RecordStoreInterface::class);
		$store->method('findFiltered')->willReturnCallback(
			static function (string $schema, array $filters) use ($rows): array {
				return array_values(
					array_filter(
						array: ($rows[$schema] ?? []),
						callback: static function (array $row) use ($filters): bool {
							foreach ($filters as $key => $value) {
								if (($row[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}
		);
		$clock = $this->createMock(originalClassName: ITimeFactory::class);
		$clock->method('getTime')->willReturn((new DateTimeImmutable(datetime: '2026-12-07 10:00:00'))->getTimestamp());

		return new HumaniqWorkingPatternProvider(
			store: $store,
			answer: new WorkingPatternAnswer(workingHours: new WorkingHoursService()),
			timeFactory: $clock,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end provider()

	/**
	 * Rows for one employee working four days of eight hours, Wednesday off.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function rows(): array {
		return [
			'Employee' => [['id' => 'emp-1', 'nextcloudUserId' => 'sanne']],
			'WorkingPattern' => [[
				'employeeId' => 'emp-1',
				'validFrom' => '2026-01-01',
				'hoursMonday' => 8,
				'hoursTuesday' => 8,
				'hoursWednesday' => 0,
				'hoursThursday' => 8,
				'hoursFriday' => 6,
			],
			],
			'NonWorkingTime' => [[
				'employeeId' => 'emp-1',
				'startDate' => '2026-12-10',
				'endDate' => '2026-12-10',
				'reason' => 'appointment',
			],
			],
			'LeaveRequest' => [
				['employeeId' => 'emp-1', 'status' => 'approved', 'startDate' => '2026-12-14', 'endDate' => '2026-12-16'],
				['employeeId' => 'emp-1', 'status' => 'submitted', 'startDate' => '2026-12-21', 'endDate' => '2026-12-21'],
			],
		];
	}//end rows()

	/**
	 * Weekdays and hours come from the pattern in force today.
	 *
	 * @return void
	 */
	public function testWeekdaysAndHoursComeFromThePatternInForce(): void {
		$answer = $this->provider(rows: $this->rows())->patternFor(userId: 'sanne');

		$this->assertNotNull(actual: $answer);
		$this->assertSame(expected: [1, 2, 4, 5], actual: $answer['workingWeekdays']);
		$this->assertSame(expected: 7.5, actual: $answer['hoursPerWorkingDay']);
	}//end testWeekdaysAndHoursComeFromThePatternInForce()

	/**
	 * Approved leave and a whole-day non-working time are absences; pending leave and a day off by pattern are not.
	 *
	 * @return void
	 */
	public function testAbsencesAreApprovedLeaveAndWholeDayNonWorkingTime(): void {
		$answer = $this->provider(rows: $this->rows())->patternFor(userId: 'sanne');
		$byDate = array_column(array: $answer['absences'], column_key: 'name', index_key: 'date');

		$this->assertSame(expected: 'non-working-time', actual: ($byDate['2026-12-10'] ?? null));
		$this->assertSame(expected: 'leave', actual: ($byDate['2026-12-14'] ?? null));
		$this->assertSame(expected: 'leave', actual: ($byDate['2026-12-15'] ?? null));
		// Wednesday is not a working day, so leave on it is no absence.
		$this->assertArrayNotHasKey(key: '2026-12-16', array: $byDate);
		$this->assertArrayNotHasKey(key: '2026-12-21', array: $byDate);
		$this->assertArrayNotHasKey(key: '2026-12-08', array: $byDate);
	}//end testAbsencesAreApprovedLeaveAndWholeDayNonWorkingTime()

	/**
	 * A user with no employee, or an employee with no pattern in force, gets no answer.
	 *
	 * @return void
	 */
	public function testNoEmployeeOrNoPatternIsNoAnswer(): void {
		$this->assertNull(actual: $this->provider(rows: $this->rows())->patternFor(userId: 'someone-else'));

		$rows = $this->rows();
		$rows['WorkingPattern'][0]['validFrom'] = '2027-01-01';
		$this->assertNull(actual: $this->provider(rows: $rows)->patternFor(userId: 'sanne'));
	}//end testNoEmployeeOrNoPatternIsNoAnswer()

	/**
	 * The listener puts the provider on OpenRegister's registry.
	 *
	 * @return void
	 */
	public function testTheListenerRegistersTheProvider(): void {
		$provider = $this->provider(rows: []);
		$registry = new WorkingPatternProviders();

		(new RegisterWorkingPatternProviderListener(provider: $provider))->handle(event: new RegisterWorkingPatternProvidersEvent(registry: $registry));

		$this->assertSame(expected: [$provider], actual: $registry->providers);
		$this->assertSame(expected: 'humaniq', actual: $provider->appId());
	}//end testTheListenerRegistersTheProvider()

	/**
	 * Another event registers nothing.
	 *
	 * @return void
	 */
	public function testTheListenerIgnoresOtherEvents(): void {
		$provider = $this->provider(rows: []);
		$registry = new WorkingPatternProviders();
		$listener = new RegisterWorkingPatternProviderListener(provider: $provider);

		$listener->handle(event: new \OCP\EventDispatcher\Event());

		$this->assertSame(expected: [], actual: $registry->providers);
	}//end testTheListenerIgnoresOtherEvents()

	/**
	 * A blank user id is no answer without a lookup, and a store that fails
	 * is no answer, logged.
	 *
	 * @return void
	 */
	public function testABlankUserOrAFailingStoreIsNoAnswer(): void {
		$store = $this->createMock(originalClassName: RecordStoreInterface::class);
		$store->expects($this->once())->method('findFiltered')->willThrowException(new \RuntimeException('register down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('humaniq: no working pattern for sanne: register down');
		$provider = new HumaniqWorkingPatternProvider(
			store: $store,
			answer: new WorkingPatternAnswer(workingHours: new WorkingHoursService()),
			timeFactory: $this->createMock(originalClassName: ITimeFactory::class),
			logger: $logger
		);

		$this->assertNull(actual: $provider->patternFor(userId: '  '));
		$this->assertNull(actual: $provider->patternFor(userId: 'sanne'));
	}//end testABlankUserOrAFailingStoreIsNoAnswer()
}//end class
