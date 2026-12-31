<?php

/**
 * Month end window test
 *
 * Which months a pay period admits: up to and including the month its last
 * day falls in, by calendar for real periods and by plain string order when
 * either side is not a month.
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\MonthEndWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The months a pay period admits.
 */
#[CoversClass(\OCA\Humaniq\Payroll\MonthEndWindow::class)]
#[UsesClass(\OCA\Humaniq\Payroll\PayPeriod::class)]
class MonthEndWindowTest extends TestCase {

	/**
	 * A four-weekly period admits the months that end on or before its last day.
	 *
	 * @return void
	 */
	public function testAPeriodAdmitsMonthsEndingByItsLastDay(): void {
		$window = new MonthEndWindow('2026-P05');

		self::assertTrue($window->admits('2026-04'));
		self::assertFalse($window->admits('2026-05'));
		self::assertTrue((new MonthEndWindow('2026-05'))->admits('2026-05'));
	}//end testAPeriodAdmitsMonthsEndingByItsLastDay()

	/**
	 * A period that is not a pay period, or a month that is not a month, falls back to string order.
	 *
	 * @return void
	 */
	public function testNonPeriodsFallBackToStringOrder(): void {
		$window = new MonthEndWindow('mei');

		self::assertTrue($window->admits('2026-05'));
		self::assertTrue($window->admits('mei'));
		self::assertFalse($window->admits('okt'));

		$month = new MonthEndWindow('2026-05');
		self::assertTrue($month->admits('2026-04-30'));
		self::assertFalse($month->admits('2026-13'));
	}//end testNonPeriodsFallBackToStringOrder()
}//end class
