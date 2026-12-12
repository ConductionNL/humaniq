<?php

/**
 * Time-entry command event unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Event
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

namespace OCA\Humaniq\Tests\Unit\Event;

use OCA\Humaniq\Event\TimeEntriesRequestedEvent;
use OCA\Humaniq\Event\TimeEntryRequestedEvent;
use PHPUnit\Framework\TestCase;

/**
 * The answer-or-refusal contract of the two time-entry commands.
 */
class TimeEntryRequestEventsTest extends TestCase {

	/**
	 * An unanswered event is not handled; an answer and a refusal replace
	 * each other.
	 *
	 * @return void
	 */
	public function testAnswerAndRefusalReplaceEachOther(): void {
		$event = new TimeEntryRequestedEvent('pipelinq', ['user' => 'alice']);
		$this->assertSame('pipelinq', $event->getSourceApp());
		$this->assertSame(['user' => 'alice'], $event->getRequest());
		$this->assertFalse($event->isHandled());

		$event->refuse('no-employee', 'Geen medewerker.');
		$this->assertTrue($event->isHandled());
		$this->assertNull($event->getResult());

		$event->setAnswer(['created' => true]);
		$this->assertNull($event->getRefusal());
		$this->assertSame(['created' => true], $event->getResult());
	}//end testAnswerAndRefusalReplaceEachOther()

	/**
	 * The read query trims its ids and drops blanks, repeats and non-scalars;
	 * entries are empty until answered.
	 *
	 * @return void
	 */
	public function testTheReadQueryCleansItsIds(): void {
		$event = new TimeEntriesRequestedEvent('pipelinq', [' a ', 'a', '', null, ['x'], 7]);
		$this->assertSame(['a', '7'], $event->getIds());
		$this->assertSame('pipelinq', $event->getSourceApp());
		$this->assertSame([], $event->getEntries());

		$event->setAnswer(['entries' => ['a' => ['id' => 'a']]]);
		$this->assertSame(['a' => ['id' => 'a']], $event->getEntries());

		$event->setAnswer(['entries' => 'broken']);
		$this->assertSame([], $event->getEntries());
	}//end testTheReadQueryCleansItsIds()
}//end class
