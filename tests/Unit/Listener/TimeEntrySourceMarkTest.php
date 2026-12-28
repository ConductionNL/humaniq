<?php

/**
 * TimeEntrySourceMark unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Listener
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
 * @spec openspec/changes/time-entry-source-status/specs/time-entry-capture/spec.md#Requirement:-An-importer-SHALL-mark-an-entry-whose-source-record-is-gone-(REQ-TEC-012)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\TimeEntrySourceMark;
use OCA\Humaniq\Listener\TimeEntryWrite;
use PHPUnit\Framework\TestCase;

/**
 * Detects a write that only changes the source status mark.
 */
class TimeEntrySourceMarkTest extends TestCase {

	/**
	 * Build a write.
	 *
	 * @param array      $incoming Incoming data
	 * @param array|null $stored   Stored data
	 *
	 * @return TimeEntryWrite
	 */
	private function write(array $incoming, ?array $stored): TimeEntryWrite {
		$write = new TimeEntryWrite();
		$write->incoming = $incoming;
		$write->stored = $stored;
		return $write;
	}

	/**
	 * No write context means the guard stands aside.
	 *
	 * @return void
	 */
	public function testNullWriteStandsAside(): void {
		$this->assertTrue((new TimeEntrySourceMark())->standsAside(write: null));
	}

	/**
	 * A create (nothing stored) does not stand aside.
	 *
	 * @return void
	 */
	public function testCreateDoesNotStandAside(): void {
		$this->assertFalse((new TimeEntrySourceMark())->standsAside(write: $this->write(['hours' => 8], null)));
	}

	/**
	 * Only the mark changed: stands aside, whatever the key order.
	 *
	 * @return void
	 */
	public function testOnlyMarkChangedStandsAside(): void {
		$stored = ['hours' => 8, 'date' => '2026-01-05', 'sourceStatus' => 'active', 'id' => '1'];
		$incoming = ['date' => '2026-01-05', 'hours' => 8, 'sourceStatus' => 'gone', '@self' => ['x' => 1]];
		$this->assertTrue((new TimeEntrySourceMark())->standsAside(write: $this->write($incoming, $stored)));
	}

	/**
	 * Another field changed together with the mark: does not stand aside.
	 *
	 * @return void
	 */
	public function testMarkPlusOtherChangeDoesNotStandAside(): void {
		$stored = ['hours' => 8, 'sourceStatus' => 'active'];
		$incoming = ['hours' => 9, 'sourceStatus' => 'gone'];
		$this->assertFalse((new TimeEntrySourceMark())->standsAside(write: $this->write($incoming, $stored)));
	}

	/**
	 * The mark unchanged (absent counts as active): does not stand aside.
	 *
	 * @return void
	 */
	public function testUnchangedMarkDoesNotStandAside(): void {
		$stored = ['hours' => 8];
		$incoming = ['hours' => 8, 'sourceStatus' => 'active'];
		$this->assertFalse((new TimeEntrySourceMark())->standsAside(write: $this->write($incoming, $stored)));
	}

	/**
	 * A sourceRef filled where none was stored, nothing else changed: stands aside.
	 *
	 * @return void
	 */
	public function testFillingAnEmptySourceRefStandsAside(): void {
		$stored = ['hours' => 8, 'sourceStatus' => 'active'];
		$incoming = ['hours' => 8, 'sourceStatus' => 'active', 'sourceRef' => '4711'];
		$this->assertTrue((new TimeEntrySourceMark())->standsAside(write: $this->write($incoming, $stored)));
	}

	/**
	 * A sourceRef that replaces another one: does not stand aside.
	 *
	 * @return void
	 */
	public function testReplacingASourceRefDoesNotStandAside(): void {
		$stored = ['hours' => 8, 'sourceRef' => '4711'];
		$incoming = ['hours' => 8, 'sourceRef' => '4712', 'sourceStatus' => 'removed-in-tempo'];
		$this->assertFalse((new TimeEntrySourceMark())->standsAside(write: $this->write($incoming, $stored)));
	}

	/**
	 * A sourceRef filled together with another change: does not stand aside.
	 *
	 * @return void
	 */
	public function testFillingASourceRefWithAnotherChangeDoesNotStandAside(): void {
		$stored = ['hours' => 8];
		$incoming = ['hours' => 9, 'sourceRef' => '4711'];
		$this->assertFalse((new TimeEntrySourceMark())->standsAside(write: $this->write($incoming, $stored)));
	}

	/**
	 * The mark changes while the stored sourceRef is kept: stands aside.
	 *
	 * @return void
	 */
	public function testMarkWithTheSameSourceRefStandsAside(): void {
		$stored = ['hours' => 8, 'sourceRef' => '4711', 'sourceStatus' => 'active'];
		$incoming = ['hours' => 8, 'sourceRef' => '4711', 'sourceStatus' => 'removed-in-tempo'];
		$this->assertTrue((new TimeEntrySourceMark())->standsAside(write: $this->write($incoming, $stored)));
	}

	/**
	 * A refusal reason set or cleared, nothing else changed: stands aside.
	 *
	 * @return void
	 */
	public function testWriteRefusalStandsAside(): void {
		$stored = ['hours' => 8, 'sourceRef' => '4711', 'sourceStatus' => 'active'];
		$set = $stored + ['writeRefusal' => 'Tempo refused the worklog'];
		$mark = new TimeEntrySourceMark();
		$this->assertTrue($mark->standsAside(write: $this->write($set, $stored)));
		$this->assertTrue($mark->standsAside(write: $this->write($stored, $set)));
	}

	/**
	 * A refusal reason together with another change: does not stand aside.
	 *
	 * @return void
	 */
	public function testWriteRefusalWithOtherChangeDoesNotStandAside(): void {
		$stored = ['hours' => 8, 'sourceRef' => '4711'];
		$incoming = ['hours' => 9, 'sourceRef' => '4711', 'writeRefusal' => 'Tempo refused the worklog'];
		$this->assertFalse((new TimeEntrySourceMark())->standsAside(write: $this->write($incoming, $stored)));
	}
}
