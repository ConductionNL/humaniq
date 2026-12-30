<?php

/**
 * LeaveCalendarEvent unit tests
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
 * @spec openspec/specs/leave-calendar-nc/spec.md#REQ-LC-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\LeaveCalendarEvent;
use OCA\Humaniq\Service\LeaveCalendarEventRef;
use PHPUnit\Framework\TestCase;

/**
 * The desired state of one leave calendar event keeps its source, dates and summary.
 *
 * @covers \OCA\Humaniq\Service\LeaveCalendarEvent
 * @uses \OCA\Humaniq\Service\LeaveCalendarEventRef
 */
class LeaveCalendarEventTest extends TestCase {

	/**
	 * The event hands back exactly what it was built with.
	 *
	 * @return void
	 */
	public function testTheEventKeepsItsSourceDatesAndSummary(): void {
		$ref   = new LeaveCalendarEventRef(type: 'leave', sourceId: 'abc');
		$event = new LeaveCalendarEvent(
			ref: $ref,
			dtstart: '20260310',
			dtendExclusive: '20260313',
			summary: 'Afwezig'
		);

		self::assertSame($ref, $event->ref);
		self::assertSame('20260310', $event->dtstart);
		self::assertSame('20260313', $event->dtendExclusive);
		self::assertSame('Afwezig', $event->summary);
	}

	/**
	 * The event's identity comes from its source reference: the same leave always gives the same object URI.
	 *
	 * @return void
	 */
	public function testTheEventObjectUriFollowsItsReference(): void {
		$event = new LeaveCalendarEvent(
			ref: new LeaveCalendarEventRef(type: 'sick', sourceId: '42'),
			dtstart: '20260101',
			dtendExclusive: '20260102',
			summary: 'Afwezig'
		);

		self::assertSame('hrmq-sick-42.ics', $event->ref->objectUri());
	}

	/**
	 * The properties are read-only: writing one throws.
	 *
	 * @return void
	 */
	public function testAnEventCannotBeChangedAfterwards(): void {
		$event = new LeaveCalendarEvent(
			ref: new LeaveCalendarEventRef(type: 'leave', sourceId: '1'),
			dtstart: '20260101',
			dtendExclusive: '20260102',
			summary: 'Afwezig'
		);

		$this->expectException(\Error::class);
		$event->summary = 'Changed';
	}
}
