<?php

/**
 * The CalDAV event reference of a leave or sick entry: its uid and object uri.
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
 * @spec openspec/specs/leave-calendar-nc/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\LeaveCalendarEventRef;
use PHPUnit\Framework\TestCase;

/**
 * The URI prefixes are frozen at the old app id: already-synced events carry them.
 */
class LeaveCalendarEventRefTest extends TestCase {

	/**
	 * A leave reference keeps the frozen hrmq-leave- prefix and the .ics object uri.
	 *
	 * @return void
	 */
	public function testALeaveEventKeepsTheFrozenPrefix(): void {
		$ref = new LeaveCalendarEventRef('leave', 'abc-123');

		self::assertSame('hrmq-leave-abc-123', $ref->uid());
		self::assertSame('hrmq-leave-abc-123.ics', $ref->objectUri());
	}//end testALeaveEventKeepsTheFrozenPrefix()

	/**
	 * Any other type is a sick entry with the frozen hrmq-sick- prefix.
	 *
	 * @return void
	 */
	public function testAnythingElseIsASickEvent(): void {
		self::assertSame('hrmq-sick-s-9', (new LeaveCalendarEventRef('sick', 's-9'))->uid());
		self::assertSame('hrmq-sick-x', (new LeaveCalendarEventRef('other', 'x'))->uid());
		self::assertSame('hrmq-sick-s-9.ics', (new LeaveCalendarEventRef('sick', 's-9'))->objectUri());
	}//end testAnythingElseIsASickEvent()

	/**
	 * The published prefix constants are the frozen values, so a rename fails here first.
	 *
	 * @return void
	 */
	public function testThePrefixConstantsAreFrozen(): void {
		self::assertSame('hrmq-leave-', LeaveCalendarEventRef::LEAVE_URI_PREFIX);
		self::assertSame('hrmq-sick-', LeaveCalendarEventRef::SICK_URI_PREFIX);
	}//end testThePrefixConstantsAreFrozen()

}//end class
