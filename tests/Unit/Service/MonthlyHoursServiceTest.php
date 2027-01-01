<?php

/**
 * MonthlyHoursService tests
 *
 * Pins what the endpoint reads: an employee the caller cannot read answers
 * null, booked hours of the year are summed per month without rejected or
 * absence lines, and approved leave is costed per day into the month.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Kernel\Contracts\LeaveCostServiceInterface;
use OCA\Humaniq\Service\MonthlyHoursBalance;
use OCA\Humaniq\Service\MonthlyHoursService;
use OCA\Humaniq\Service\RbacObjectReader;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\Humaniq\Service\WorkingCalendarReader;
use OCA\Humaniq\Service\WorkingHoursService;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for MonthlyHoursService.
 */
class MonthlyHoursServiceTest extends TestCase {

	/**
	 * The service over the given records.
	 *
	 * @param bool                           $readable Whether the caller may read the employee.
	 * @param array<string, array<int, mixed>> $records  Records per schema.
	 *
	 * @return MonthlyHoursService
	 */
	private function service(bool $readable, array $records=[]): MonthlyHoursService {
		$rbac = $this->createMock(RbacObjectReader::class);
		$rbac->method('findOrNull')->willReturn(($readable === true) ? ['id' => 'emp-1'] : null);

		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->method('findFiltered')->willReturnCallback(static fn (string $schema): array => ($records[$schema] ?? []));

		$calendar = $this->createMock(WorkingCalendarReader::class);
		$calendar->method('nonWorkingDates')->willReturn(['dates' => ['2027-08-02'], 'resolved' => true, 'reason' => null]);

		$leave = $this->createMock(LeaveCostServiceInterface::class);
		$leave->method('costOf')->willReturn(['days' => [['date' => '2027-08-10', 'hours' => 8.0, 'reason' => 'pattern'], ['date' => '2027-08-11', 'hours' => 8.0, 'reason' => 'pattern']]]);

		return new MonthlyHoursService(gateway: $gateway, rbac: $rbac, calendar: $calendar, leave: $leave, balance: new MonthlyHoursBalance(workingHours: new WorkingHoursService()));
	}//end service()

	/**
	 * An employee the caller cannot read answers null, with no figures.
	 *
	 * @return void
	 */
	public function testUnreadableEmployeeAnswersNull(): void {
		$this->assertNull($this->service(readable: false)->forYear(employeeId: 'emp-1', year: 2027));
	}//end testUnreadableEmployeeAnswersNull()

	/**
	 * Booked hours are summed per month, leaving out rejected entries, absence lines and other years.
	 *
	 * @return void
	 */
	public function testBookedHoursSumPerMonthWithoutRejectedOrAbsenceLines(): void {
		$pattern = ['employeeId' => 'emp-1', 'validFrom' => '2026-01-01', 'validUntil' => null, 'hoursMonday' => 8, 'hoursTuesday' => 8, 'hoursWednesday' => 8, 'hoursThursday' => 8, 'hoursFriday' => 8, 'hoursSaturday' => 0, 'hoursSunday' => 0];
		$entries = [
			['date' => '2027-08-03', 'hours' => 100, 'approvalState' => 'approved'],
			['date' => '2027-08-04', 'hours' => 60, 'approvalState' => 'submitted'],
			['date' => '2027-08-05', 'hours' => 40, 'approvalState' => 'rejected'],
			['date' => '2027-08-06', 'hours' => 8, 'approvalState' => 'approved', 'activityCode' => 'verlof'],
			['date' => '2026-08-06', 'hours' => 9, 'approvalState' => 'approved'],
		];
		$answer  = $this->service(readable: true, records: ['WorkingPattern' => [$pattern], 'TimeEntry' => $entries, 'LeaveRequest' => [['id' => 'l1']]])->forYear(employeeId: 'emp-1', year: 2027);

		$august = $answer['months'][7];
		$this->assertSame(176.0, $august['norm']);
		// 160 booked, credited 16 leave + 8 public holiday on Monday 2 August.
		$this->assertSame(160.0, $august['worked']);
		$this->assertSame(24.0, $august['credited']);
		$this->assertSame(8.0, $august['overtime']);
		$this->assertSame('emp-1', $answer['employeeId']);
	}//end testBookedHoursSumPerMonthWithoutRejectedOrAbsenceLines()
}//end class
