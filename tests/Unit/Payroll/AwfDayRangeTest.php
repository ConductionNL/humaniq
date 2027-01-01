<?php

/**
 * Unit tests for AwfDayRange.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll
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
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use DateTimeImmutable;
use OCA\Humaniq\Payroll\AwfDayRange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The range keeps the first and the last day it was given.
 */
#[CoversClass(AwfDayRange::class)]
final class AwfDayRangeTest extends TestCase {

	/**
	 * Between keeps both days, from first and until last.
	 *
	 * @return void
	 */
	public function testBetweenKeepsTheFirstAndTheLastDay(): void {
		$from = new DateTimeImmutable('2026-01-01');
		$until = new DateTimeImmutable('2026-03-31');

		$range = AwfDayRange::between($from, $until);

		$this->assertSame($from, $range->from);
		$this->assertSame($until, $range->until);
		$this->assertSame('2026-01-01', $range->from->format('Y-m-d'));
		$this->assertSame('2026-03-31', $range->until->format('Y-m-d'));
	}//end testBetweenKeepsTheFirstAndTheLastDay()

	/**
	 * Every call builds its own range.
	 *
	 * @return void
	 */
	public function testEachCallBuildsAnIndependentRange(): void {
		$day = new DateTimeImmutable('2026-06-15');

		$first = AwfDayRange::between($day, $day);
		$second = AwfDayRange::between($day->modify('+1 day'), $day->modify('+2 days'));

		$this->assertNotSame($first, $second);
		$this->assertSame('2026-06-15', $first->until->format('Y-m-d'));
		$this->assertSame('2026-06-16', $second->from->format('Y-m-d'));
	}//end testEachCallBuildsAnIndependentRange()
}//end class
