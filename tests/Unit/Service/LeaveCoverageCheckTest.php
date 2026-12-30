<?php

/**
 * Unit tests for LeaveCoverageCheck: the unit, requester, dates, members and schedule of one coverage check.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S02
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use Error;
use OCA\Humaniq\Service\LeaveCoverageCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A coverage check has no dates until they are set, and keeps the unit, members and schedule it is given.
 *
 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S02
 */
#[CoversClass(LeaveCoverageCheck::class)]
final class LeaveCoverageCheckTest extends TestCase {

	/**
	 * A new check has an empty unit, no requester, no members and no schedule.
	 *
	 * @return void
	 */
	public function testANewCheckIsEmpty(): void {
		$check = new LeaveCoverageCheck();

		$this->assertSame(expected: [], actual: $check->orgUnit);
		$this->assertSame(expected: '', actual: $check->requester);
		$this->assertSame(expected: [], actual: $check->memberEmployeeIds);
		$this->assertSame(expected: [], actual: $check->entries);
	}//end testANewCheckIsEmpty()

	/**
	 * The dates have no default, so a check whose dates were never set cannot be read as covering a day.
	 *
	 * @return void
	 */
	public function testTheDatesMustBeSetBeforeTheyAreRead(): void {
		$check = new LeaveCoverageCheck();

		$this->expectException(exception: Error::class);
		$check->from->format('Y-m-d');
	}//end testTheDatesMustBeSetBeforeTheyAreRead()

	/**
	 * The unit, requester, dates, members and schedule are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesTheRequestAndTheUnit(): void {
		$from = new DateTimeImmutable('2027-02-01');
		$to   = new DateTimeImmutable('2027-02-05');

		$check                    = new LeaveCoverageCheck();
		$check->orgUnit           = ['id' => 'unit-1', 'minimumPresence' => 2];
		$check->requester         = 'emp-1';
		$check->from              = $from;
		$check->to                = $to;
		$check->memberEmployeeIds = ['emp-1', 'emp-2', 'emp-3'];
		$check->entries           = [['employee' => 'emp-2', 'date' => '2027-02-02']];

		$this->assertSame(expected: ['id' => 'unit-1', 'minimumPresence' => 2], actual: $check->orgUnit);
		$this->assertSame(expected: 'emp-1', actual: $check->requester);
		$this->assertSame(expected: $from, actual: $check->from);
		$this->assertSame(expected: $to, actual: $check->to);
		$this->assertSame(expected: ['emp-1', 'emp-2', 'emp-3'], actual: $check->memberEmployeeIds);
		$this->assertSame(expected: [['employee' => 'emp-2', 'date' => '2027-02-02']], actual: $check->entries);
	}//end testItCarriesTheRequestAndTheUnit()
}//end class
