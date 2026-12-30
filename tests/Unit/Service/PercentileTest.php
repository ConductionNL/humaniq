<?php

/**
 * Percentile unit tests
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
 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\Percentile;
use PHPUnit\Framework\TestCase;

/**
 * A percentile is read from sorted values by linear interpolation.
 */
class PercentileTest extends TestCase {

	/**
	 * The subject.
	 *
	 * @var Percentile
	 */
	private Percentile $percentile;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->percentile = new Percentile();
	}//end setUp()

	/**
	 * No values give no percentile.
	 *
	 * @return void
	 */
	public function testEmptyListHasNoPercentile(): void {
		$this->assertNull($this->percentile->value([], 50.0));
	}//end testEmptyListHasNoPercentile()

	/**
	 * One value is every percentile, rounded to two decimals.
	 *
	 * @return void
	 */
	public function testSingleValueIsEveryPercentile(): void {
		$this->assertSame(1234.57, $this->percentile->value([1234.567], 10.0));
		$this->assertSame(1234.57, $this->percentile->value([1234.567], 90.0));
	}//end testSingleValueIsEveryPercentile()

	/**
	 * A rank that lands on an index returns that value.
	 *
	 * @return void
	 */
	public function testRankOnAnIndexReturnsThatValue(): void {
		$values = [10.0, 20.0, 30.0, 40.0, 50.0];

		$this->assertSame(10.0, $this->percentile->value($values, 0.0));
		$this->assertSame(30.0, $this->percentile->value($values, 50.0));
		$this->assertSame(40.0, $this->percentile->value($values, 75.0));
		$this->assertSame(50.0, $this->percentile->value($values, 100.0));
	}//end testRankOnAnIndexReturnsThatValue()

	/**
	 * A rank between two indices interpolates between their values.
	 *
	 * @return void
	 */
	public function testRankBetweenIndicesInterpolates(): void {
		// Four values: the median sits halfway between the second and third.
		$this->assertSame(25.0, $this->percentile->value([10.0, 20.0, 30.0, 40.0], 50.0));
		// Index 0.9 * 3 = 2.7: 30 + 0.7 * (40 - 30).
		$this->assertSame(37.0, $this->percentile->value([10.0, 20.0, 30.0, 40.0], 90.0));
		// Index 0.1 * 1 = 0.1: 100 + 0.1 * (200 - 100).
		$this->assertSame(110.0, $this->percentile->value([100.0, 200.0], 10.0));
	}//end testRankBetweenIndicesInterpolates()

	/**
	 * An interpolated value is rounded to two decimals.
	 *
	 * @return void
	 */
	public function testInterpolatedValueIsRounded(): void {
		// Index 1/3 * 2 = 0.666...: 0 + 0.666... * 1 = 0.67.
		$this->assertSame(0.67, $this->percentile->value([0.0, 1.0, 2.0], (100.0 / 3.0)));
	}//end testInterpolatedValueIsRounded()

	/**
	 * Equal neighbours give that value whatever the fraction.
	 *
	 * @return void
	 */
	public function testEqualNeighboursGiveThatValue(): void {
		$this->assertSame(3000.0, $this->percentile->value([1000.0, 3000.0, 3000.0, 5000.0], 50.0));
	}//end testEqualNeighboursGiveThatValue()
}//end class
