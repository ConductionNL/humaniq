<?php

/**
 * TimeEntryView unit tests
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\TimeEntryView;
use PHPUnit\Framework\TestCase;

/**
 * The flat time entry shape returned to callers.
 */
class TimeEntryViewTest extends TestCase {

	/**
	 * A row id wins over the fallback id.
	 *
	 * @return void
	 */
	public function testOwnIdWinsOverFallback(): void {
		$entry = (new TimeEntryView())->entryOf(row: ['id' => 'abc', 'hours' => '7.5'], id: 'zzz');
		$this->assertSame('abc', $entry['id']);
		$this->assertSame(7.5, $entry['hours']);
	}

	/**
	 * Without an own id the fallback id is used.
	 *
	 * @return void
	 */
	public function testFallbackIdWhenRowHasNone(): void {
		$entry = (new TimeEntryView())->entryOf(row: ['date' => '2026-01-05'], id: 'zzz');
		$this->assertSame('zzz', $entry['id']);
		$this->assertSame('2026-01-05', $entry['date']);
	}

	/**
	 * Absent hours stay null, and every field is present.
	 *
	 * @return void
	 */
	public function testMissingHoursStayNullAndAllFieldsPresent(): void {
		$entry = (new TimeEntryView())->entryOf(row: []);
		$this->assertNull($entry['hours']);
		$this->assertSame(array_merge(['id'], TimeEntryView::FIELDS), array_keys($entry));
	}

	/**
	 * Unknown row keys are not leaked into the entry.
	 *
	 * @return void
	 */
	public function testUnknownKeysAreDropped(): void {
		$entry = (new TimeEntryView())->entryOf(row: ['secret' => 'x', 'hours' => 0]);
		$this->assertArrayNotHasKey('secret', $entry);
		$this->assertSame(0.0, $entry['hours']);
	}

	/**
	 * The id is read from the @self block and trimmed.
	 *
	 * @return void
	 */
	public function testIdOfReadsSelfBlockAndTrims(): void {
		$view = new TimeEntryView();
		$this->assertSame('s1', $view->idOf(row: ['@self' => ['id' => ' s1 ']]));
		$this->assertSame('top', $view->idOf(row: ['id' => 'top', '@self' => ['id' => 's1']]));
		$this->assertSame('', $view->idOf(row: ['@self' => 'nope']));
		$this->assertSame('', $view->idOf(row: []));
	}
}
