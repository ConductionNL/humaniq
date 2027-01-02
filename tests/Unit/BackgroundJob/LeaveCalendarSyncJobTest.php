<?php

/**
 * Leave calendar sync job test
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-a-daily-job-re-syncs-the-leave-calendar
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\BackgroundJob;

use OCA\Humaniq\BackgroundJob\DailyTimedJob;
use OCA\Humaniq\BackgroundJob\LeaveCalendarSyncJob;
use OCA\Humaniq\Kernel\Contracts\LeaveCalendarServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Scenarios "daily safety net" and "no calendar configured".
 */
#[CoversClass(LeaveCalendarSyncJob::class)]
#[CoversClass(DailyTimedJob::class)]
class LeaveCalendarSyncJobTest extends TestCase {

	/**
	 * The log lines written, as [level, message, context].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $logged = [];

	/**
	 * An approved request without an event: the job runs the full sync, exactly
	 * as `occ humaniq:calendar:sync` does without --from, and logs what it wrote.
	 *
	 * @return void
	 */
	public function testTheDailyRunWritesTheMissingEventLikeTheOccSync(): void {
		$calendar = $this->createMock(LeaveCalendarServiceInterface::class);
		$calendar->expects($this->once())->method('sync')->with(null)->willReturn(
			[
				['type' => 'leave', 'sourceId' => 'lr-1', 'status' => 'created', 'message' => 'Aangemaakt'],
				['type' => 'leave', 'sourceId' => 'lr-2', 'status' => 'unchanged', 'message' => ''],
			]
		);

		$this->runJob(job: $this->job(calendar: $calendar));

		self::assertSame([['info', 'LeaveCalendarSyncJob: run complete', ['outcomes' => ['created' => 1, 'unchanged' => 1]]]], $this->logged);
	}//end testTheDailyRunWritesTheMissingEventLikeTheOccSync()

	/**
	 * No leave calendar: the sync answers one skip row, nothing is written and no error is logged.
	 *
	 * @return void
	 */
	public function testWithoutACalendarTheJobWritesNothingAndEndsWithoutError(): void {
		$calendar = $this->createMock(LeaveCalendarServiceInterface::class);
		$calendar->expects($this->once())->method('sync')->willReturn(
			[['type' => null, 'sourceId' => null, 'status' => 'skipped-no-calendar', 'message' => 'niet geconfigureerd']]
		);

		$this->runJob(job: $this->job(calendar: $calendar));

		self::assertSame([['info', 'LeaveCalendarSyncJob: run complete', ['outcomes' => ['skipped-no-calendar' => 1]]]], $this->logged);
	}//end testWithoutACalendarTheJobWritesNothingAndEndsWithoutError()

	/**
	 * A sync that throws is logged as an error and does not escape the job.
	 *
	 * @return void
	 */
	public function testAFailingSyncIsLoggedNotThrown(): void {
		$calendar = $this->createStub(LeaveCalendarServiceInterface::class);
		$calendar->method('sync')->willThrowException(new RuntimeException('dav down'));

		$this->runJob(job: $this->job(calendar: $calendar));

		self::assertCount(1, $this->logged);
		self::assertSame('error', $this->logged[0][0]);
	}//end testAFailingSyncIsLoggedNotThrown()

	/**
	 * The job runs once a day, at no fixed time.
	 *
	 * @return void
	 */
	public function testTheJobRunsDaily(): void {
		$job = $this->job(calendar: $this->createStub(LeaveCalendarServiceInterface::class));

		self::assertSame(86400, $job->getInterval());
		self::assertFalse($job->isTimeSensitive());
	}//end testTheJobRunsDaily()

	/**
	 * The job with a logger that records into $this->logged.
	 *
	 * @param LeaveCalendarServiceInterface $calendar The sync.
	 *
	 * @return LeaveCalendarSyncJob
	 */
	private function job(LeaveCalendarServiceInterface $calendar): LeaveCalendarSyncJob {
		$logger = $this->createStub(LoggerInterface::class);
		foreach (['info', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					$this->logged[] = [$level, $message, $context];
				}
			);
		}

		return new LeaveCalendarSyncJob($this->createStub(ITimeFactory::class), $calendar, $logger);
	}//end job()

	/**
	 * Call the job's protected run().
	 *
	 * @param LeaveCalendarSyncJob $job The job.
	 *
	 * @return void
	 */
	private function runJob(LeaveCalendarSyncJob $job): void {
		(new ReflectionMethod($job, 'run'))->invoke($job, null);
	}//end runJob()
}//end class
