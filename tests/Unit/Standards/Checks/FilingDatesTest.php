<?php

/**
 * Unit test for the filing deadline and retention date comparisons.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Standards\Checks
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
 * @spec openspec/specs/hrm-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards\Checks;

use OCA\Humaniq\Standards\Checks\FilingDates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the two date comparisons the payroll filing checks build on.
 */
#[CoversClass(FilingDates::class)]
class FilingDatesTest extends TestCase {

	/**
	 * A date on or before the deadline passes; one day after fails.
	 *
	 * @return void
	 */
	public function testADateOnOrBeforeTheDeadlinePasses(): void {
		$filing = ['deadline' => '2026-03-31', 'submittedDate' => '2026-03-31'];
		$this->assertTrue(FilingDates::onOrBeforeDeadline($filing, 'submittedDate'));

		$filing['submittedDate'] = '2026-03-30';
		$this->assertTrue(FilingDates::onOrBeforeDeadline($filing, 'submittedDate'));

		$filing['submittedDate'] = '2026-04-01';
		$this->assertFalse(FilingDates::onOrBeforeDeadline($filing, 'submittedDate'));
	}//end testADateOnOrBeforeTheDeadlinePasses()

	/**
	 * A missing or unreadable date or deadline never passes.
	 *
	 * @return void
	 */
	public function testAMissingDateOrDeadlineFails(): void {
		$this->assertFalse(FilingDates::onOrBeforeDeadline(['deadline' => '2026-03-31'], 'submittedDate'));
		$this->assertFalse(FilingDates::onOrBeforeDeadline(['submittedDate' => '2026-03-01'], 'submittedDate'));
		$this->assertFalse(FilingDates::onOrBeforeDeadline(['deadline' => 'not a date', 'submittedDate' => '2026-03-01'], 'submittedDate'));
	}//end testAMissingDateOrDeadlineFails()

	/**
	 * Retention must reach the end of the period's year plus the years asked.
	 *
	 * @return void
	 */
	public function testRetentionMustReachTheEndOfTheYearPlusTheYears(): void {
		$filing = ['period' => '2020-03', 'retainedUntil' => '2027-12-31'];
		$this->assertTrue(FilingDates::retainedYearsAfterPeriod($filing, 7));

		$filing['retainedUntil'] = '2027-12-30';
		$this->assertFalse(FilingDates::retainedYearsAfterPeriod($filing, 7));

		$this->assertTrue(FilingDates::retainedYearsAfterPeriod(['period' => '2020', 'retainedUntil' => '2025-12-31'], 5));
	}//end testRetentionMustReachTheEndOfTheYearPlusTheYears()

	/**
	 * A period that does not start with a year, or no retention date, fails.
	 *
	 * @return void
	 */
	public function testAnUnreadablePeriodOrRetentionFails(): void {
		$this->assertFalse(FilingDates::retainedYearsAfterPeriod(['period' => 'Q1', 'retainedUntil' => '2099-01-01'], 1));
		$this->assertFalse(FilingDates::retainedYearsAfterPeriod(['period' => '2020'], 1));
		$this->assertFalse(FilingDates::retainedYearsAfterPeriod(['period' => '2020', 'retainedUntil' => 'later'], 1));
	}//end testAnUnreadablePeriodOrRetentionFails()

}//end class
