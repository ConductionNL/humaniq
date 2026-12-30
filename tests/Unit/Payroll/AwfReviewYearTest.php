<?php

/**
 * Unit tests for AwfReviewYear: the contracts, periods and premium sums of one employee's AWF review year.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\AwfReviewYear;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * AwfReviewYear starts empty and keeps what it is given.
 *
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
 */
#[CoversClass(AwfReviewYear::class)]
final class AwfReviewYearTest extends TestCase {

	/**
	 * A new year has no contracts, no periods and every sum at zero.
	 *
	 * @return void
	 */
	public function testANewOneIsEmpty(): void {
		$run = new AwfReviewYear();

		$this->assertSame(expected: [], actual: $run->contracts);
		$this->assertSame(expected: '', actual: $run->lastPeriod);
		$this->assertSame(expected: [], actual: $run->lowPeriods);
		$this->assertSame(expected: 0.0, actual: $run->paid);
		$this->assertSame(expected: 0.0, actual: $run->contractAll);
		$this->assertSame(expected: 0.0, actual: $run->contractLow);
	}//end testANewOneIsEmpty()

	/**
	 * The contracts, periods and sums are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesWhatItIsGiven(): void {
		$run = new AwfReviewYear();

		$run->contracts   = [['id' => 'contract-1', 'kind' => 'permanent']];
		$run->lastPeriod  = '2026-12';
		$run->lowPeriods  = ['2026-03' => true];
		$run->paid        = 812.5;
		$run->contractAll = 1650.0;
		$run->contractLow = 120.25;

		$this->assertSame(expected: [['id' => 'contract-1', 'kind' => 'permanent']], actual: $run->contracts);
		$this->assertSame(expected: '2026-12', actual: $run->lastPeriod);
		$this->assertSame(expected: ['2026-03' => true], actual: $run->lowPeriods);
		$this->assertSame(expected: 812.5, actual: $run->paid);
		$this->assertSame(expected: 1650.0, actual: $run->contractAll);
		$this->assertSame(expected: 120.25, actual: $run->contractLow);
	}//end testItCarriesWhatItIsGiven()
}//end class
