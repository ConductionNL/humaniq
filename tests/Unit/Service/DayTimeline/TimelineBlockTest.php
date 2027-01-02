<?php

/**
 * Humaniq TimelineBlockTest
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service\DayTimeline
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

namespace OCA\Humaniq\Tests\Unit\Service\DayTimeline;

use OCA\Humaniq\Service\DayTimeline\TimelineBlock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A block is shown on a close-day row as its span and its clock times.
 */
#[CoversClass(TimelineBlock::class)]
final class TimelineBlockTest extends TestCase {

	/**
	 * The row array keeps the timestamps and adds the clock times of start and end.
	 *
	 * @return void
	 */
	public function testTheRowArrayCarriesTheSpanAndItsClockTimes(): void {
		$start = mktime(9, 5, 0, 1, 2, 2027);
		$end   = mktime(10, 40, 0, 1, 2, 2027);
		$block = new TimelineBlock(object: '1/2/a', title: 'A', app: 'dossiq', start: $start, end: $end);

		self::assertSame(['start' => $start, 'end' => $end, 'from' => '09:05', 'to' => '10:40'], $block->toRowArray());
	}//end testTheRowArrayCarriesTheSpanAndItsClockTimes()
}//end class
