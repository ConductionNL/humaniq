<?php

/**
 * AgendaSubject unit tests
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
 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AgendaSubject;
use PHPUnit\Framework\TestCase;

/**
 * An agenda's subject stands for one employee, the members of an org unit, or nobody.
 *
 * @covers \OCA\Humaniq\Service\AgendaSubject
 */
class AgendaSubjectTest extends TestCase {

	/**
	 * An employee subject stands for that employee only, whatever members it was given.
	 *
	 * @return void
	 */
	public function testAnEmployeeStandsForItself(): void {
		$subject = new AgendaSubject(type: 'employee', id: 'emp-1', memberEmployeeIds: ['emp-2']);

		$this->assertSame(['emp-1'], $subject->employees());
		$this->assertSame('employee', $subject->type);
		$this->assertSame('emp-1', $subject->id);
	}//end testAnEmployeeStandsForItself()

	/**
	 * An org unit stands for its members once each, as strings, in a list.
	 *
	 * @return void
	 */
	public function testAnOrgUnitStandsForItsMembersOnceEach(): void {
		$subject = new AgendaSubject(type: 'orgUnit', id: 'unit-1', memberEmployeeIds: ['emp-1', 7, 'emp-1', '7', 'emp-3']);

		$this->assertSame(['emp-1', '7', 'emp-3'], $subject->employees());
	}//end testAnOrgUnitStandsForItsMembersOnceEach()

	/**
	 * An org unit without members stands for nobody.
	 *
	 * @return void
	 */
	public function testAnOrgUnitWithoutMembersStandsForNobody(): void {
		$this->assertSame([], (new AgendaSubject(type: 'orgUnit', id: 'unit-1'))->employees());
	}//end testAnOrgUnitWithoutMembersStandsForNobody()

	/**
	 * A resource stands for no employee.
	 *
	 * @return void
	 */
	public function testAResourceStandsForNobody(): void {
		$subject = new AgendaSubject(type: 'resource', id: 'room-1', memberEmployeeIds: ['emp-1']);

		$this->assertSame([], $subject->employees());
	}//end testAResourceStandsForNobody()
}//end class
