<?php

/**
 * PayTransparencyYear unit tests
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
 @spec openspec/specs/pay-transparency/spec.md#REQ-PTR-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayTransparencyYear;
use PHPUnit\Framework\TestCase;

/**
 * One reporting year starts empty and keeps its own rows and lookups.
 *
 * @covers \OCA\Humaniq\Service\PayTransparencyYear
 */
class PayTransparencyYearTest extends TestCase {

	/**
	 * A new year has year zero and no rows, categories or slips.
	 *
	 * @return void
	 */
	public function testANewYearStartsEmpty(): void {
		$year = new PayTransparencyYear();

		$this->assertSame(0, $year->year);
		$this->assertSame([], $year->rows);
		$this->assertSame([], $year->categoryOf);
		$this->assertSame([], $year->slipsOf);
	}//end testANewYearStartsEmpty()

	/**
	 * What is set on a year is read back and does not leak into another year.
	 *
	 * @return void
	 */
	public function testEachYearKeepsItsOwnLookups(): void {
		$year = new PayTransparencyYear();
		$year->year       = 2026;
		$year->rows       = [['employee' => 'emp-1']];
		$year->categoryOf = ['emp-1' => 'engineer'];
		$year->slipsOf    = ['emp-1' => [['gross' => 3000]]];

		$other = new PayTransparencyYear();

		$this->assertSame(2026, $year->year);
		$this->assertSame([['employee' => 'emp-1']], $year->rows);
		$this->assertSame(['emp-1' => 'engineer'], $year->categoryOf);
		$this->assertSame(['emp-1' => [['gross' => 3000]]], $year->slipsOf);
		$this->assertSame(0, $other->year);
		$this->assertSame([], $other->categoryOf);
		$this->assertSame([], $other->slipsOf);
	}//end testEachYearKeepsItsOwnLookups()
}//end class
