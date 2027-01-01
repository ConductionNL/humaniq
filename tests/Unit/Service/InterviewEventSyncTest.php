<?php

/**
 * Unit tests for InterviewEventSync: the interview, its times and the prepared calendar event of one sync.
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
 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\InterviewEventSync;
use OCA\Humaniq\Service\PreparedInterviewEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A sync starts with no times, no prepared event and no stored ICS, and keeps what it is given.
 *
 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-003
 */
#[CoversClass(InterviewEventSync::class)]
#[UsesClass(\OCA\Humaniq\Service\PreparedInterviewEvent::class)]
final class InterviewEventSyncTest extends TestCase {

	/**
	 * A new sync has no times, no prepared event and no stored calendar object.
	 *
	 * @return void
	 */
	public function testANewSyncHasNothingPrepared(): void {
		$sync = new InterviewEventSync();

		$this->assertSame(expected: [], actual: $sync->interview);
		$this->assertSame(expected: '', actual: $sync->id);
		$this->assertNull(actual: $sync->dtstart);
		$this->assertNull(actual: $sync->dtend);
		$this->assertNull(actual: $sync->prepared);
		$this->assertNull(actual: $sync->storedIcs);
	}//end testANewSyncHasNothingPrepared()

	/**
	 * The interview, its times, the stored ICS and the prepared event are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesTheInterviewAndThePreparedEvent(): void {
		$prepared = new PreparedInterviewEvent(
			storedUid: 'uid-old',
			uid: 'uid-new',
			objectUri: 'interview-1.ics',
			ics: "BEGIN:VCALENDAR\r\nEND:VCALENDAR",
			dtstart: '20270104T090000Z',
			dtend: '20270104T100000Z',
			summary: 'Interview',
			location: 'Room 2',
		);

		$sync            = new InterviewEventSync();
		$sync->interview = ['id' => 'interview-1', 'candidate' => 'cand-3'];
		$sync->id        = 'interview-1';
		$sync->dtstart   = '2027-01-04T09:00:00Z';
		$sync->dtend     = '2027-01-04T10:00:00Z';
		$sync->storedIcs = "BEGIN:VCALENDAR\r\nEND:VCALENDAR";
		$sync->prepared  = $prepared;

		$this->assertSame(expected: ['id' => 'interview-1', 'candidate' => 'cand-3'], actual: $sync->interview);
		$this->assertSame(expected: 'interview-1', actual: $sync->id);
		$this->assertSame(expected: '2027-01-04T09:00:00Z', actual: $sync->dtstart);
		$this->assertSame(expected: '2027-01-04T10:00:00Z', actual: $sync->dtend);
		$this->assertSame(expected: "BEGIN:VCALENDAR\r\nEND:VCALENDAR", actual: $sync->storedIcs);
		$this->assertSame(expected: $prepared, actual: $sync->prepared);
		$this->assertSame(expected: 'uid-new', actual: $sync->prepared->uid);
	}//end testItCarriesTheInterviewAndThePreparedEvent()
}//end class
