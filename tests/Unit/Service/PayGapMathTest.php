<?php

/**
 * Unit tests for the mean and gap arithmetic of the pay transparency report.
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
 * @spec openspec/specs/pay-transparency/spec.md#REQ-PTR-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayGapMath;
use PHPUnit\Framework\TestCase;

/**
 * Tests PayGapMath.
 */
class PayGapMathTest extends TestCase {

	/**
	 * The mean of a list, and null for an empty one.
	 *
	 * @return void
	 */
	public function testMeanOfAListAndOfNothing(): void {
		$math = new PayGapMath();

		$this->assertSame(20.0, $math->mean(values: [10.0, 20.0, 30.0]));
		$this->assertNull($math->mean(values: []));
	}//end testMeanOfAListAndOfNothing()

	/**
	 * The gap is the share of the men's figure the women earn less, rounded to one decimal.
	 *
	 * @return void
	 */
	public function testGapIsAPercentageOfTheMensFigure(): void {
		$math = new PayGapMath();

		$this->assertSame(20.0, $math->gap(men: 100.0, women: 80.0));
		$this->assertSame(-10.0, $math->gap(men: 100.0, women: 110.0));
		$this->assertSame(33.3, $math->gap(men: 30.0, women: 20.0));
	}//end testGapIsAPercentageOfTheMensFigure()

	/**
	 * A missing figure, or a men's figure of zero or less, has no gap.
	 *
	 * @return void
	 */
	public function testNoGapWithoutAUsableMensFigure(): void {
		$math = new PayGapMath();

		$this->assertNull($math->gap(men: null, women: 10.0));
		$this->assertNull($math->gap(men: 10.0, women: null));
		$this->assertNull($math->gap(men: 0.0, women: 10.0));
		$this->assertNull($math->gap(men: -5.0, women: 10.0));
	}//end testNoGapWithoutAUsableMensFigure()
}//end class
