<?php

/**
 * AWF hours review figures tests
 *
 * Pins AwfHoursReview::figures directly: paid and contracted hours over the
 * year to date, the average contracted week of the low periods over the days
 * employed (overlapping contracts counted once), and the overrun.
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

use OCA\Humaniq\Payroll\AwfDayRange;
use OCA\Humaniq\Payroll\AwfHoursReview;
use PHPUnit\Framework\TestCase;

/**
 * The review figures of one employee.
 */
class AwfHoursReviewTest extends TestCase {

	/**
	 * Two overlapping contracts starting mid-month, a contract before the year
	 * and a period charged high: the figures as a whole.
	 *
	 * @return void
	 */
	public function testTheFiguresOfOverlappingContracts(): void {
		$contracts = [
			['hoursPerWeek' => 20, 'startDate' => '2026-02-16', 'endDate' => '2026-04-30'],
			['hoursPerWeek' => 8, 'startDate' => '2026-03-01'],
			['hoursPerWeek' => 40, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31'],
			['hoursPerWeek' => 0, 'startDate' => '2026-01-01'],
		];
		$slips = [
			['period' => '2026-02', 'hours' => 50.0, 'low' => true],
			['period' => '2026-03', 'hours' => 130.0, 'low' => true],
			['period' => '2026-04', 'hours' => 120.5, 'low' => false],
		];

		self::assertSame(
			['paid' => 300.5, 'contract' => 279.82, 'averageHoursPerWeek' => 10, 'overrunPercent' => 7],
			AwfHoursReview::figures(contracts: $contracts, slips: $slips, lastPeriod: '2026-04')
		);
		self::assertSame(['paid' => 0.0, 'contract' => 0.0, 'averageHoursPerWeek' => 0, 'overrunPercent' => 0], AwfHoursReview::figures(contracts: [], slips: [], lastPeriod: '2026-03'));
	}

	/**
	 * A four-weekly administration: the year runs from the Monday of ISO week
	 * 1, each period counts four contracted weeks, and a period 13 that takes
	 * in week 53 runs to the Sunday of week 53 (2026 has one: 53 weeks).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-002
	 */
	public function testTheFiguresOfAFourWeeklyYear(): void {
		$contracts = [['hoursPerWeek' => 36, 'startDate' => '2025-01-06']];

		self::assertSame(
			['paid' => 144.0, 'contract' => 1872.0, 'averageHoursPerWeek' => 3, 'overrunPercent' => -93],
			AwfHoursReview::figures(contracts: $contracts, slips: [['period' => '2026-P13', 'hours' => 144.0, 'low' => true]], lastPeriod: '2026-P13')
		);

		// 2025 has no week 53. P01 starts on Monday 30 December 2024, P03 ends
		// on Sunday 23 March 2025; the contract runs from 15 January: 68 days.
		$slips = [
			['period' => '2025-P02', 'hours' => 90.0, 'low' => true],
			['period' => '2025-P03', 'hours' => 85.0, 'low' => true],
		];
		self::assertSame(
			['paid' => 175.0, 'contract' => 240.0, 'averageHoursPerWeek' => 17, 'overrunPercent' => -28],
			AwfHoursReview::figures(contracts: [['hoursPerWeek' => 20, 'startDate' => '2025-01-15']], slips: $slips, lastPeriod: '2025-P03')
		);
	}

	/**
	 * The days a contract runs in a range, inclusive, open ends running on.
	 *
	 * @return void
	 */
	public function testOverlapDays(): void {
		$from = new \DateTimeImmutable('2026-05-01');
		$until = new \DateTimeImmutable('2026-05-31');

		self::assertSame(31, AwfHoursReview::overlapDays(contract: [], range: AwfDayRange::between(from: $from, until: $until)));
		self::assertSame(12, AwfHoursReview::overlapDays(contract: ['startDate' => '2026-05-20'], range: AwfDayRange::between(from: $from, until: $until)));
		self::assertSame(0, AwfHoursReview::overlapDays(contract: ['endDate' => '2026-04-30'], range: AwfDayRange::between(from: $from, until: $until)));
	}

	/**
	 * A period that is not a calendar month has no contract hours and covers nothing.
	 *
	 * @return void
	 */
	public function testAnImpossibleMonthHasNoHours(): void {
		$contract = ['startDate' => '2026-01-01', 'hoursPerWeek' => 24];

		self::assertSame(0.0, AwfHoursReview::contractHoursIn($contract, '2026-13'));
		self::assertFalse(AwfHoursReview::coversPeriod($contract, '2026-13'));
		self::assertTrue(AwfHoursReview::coversPeriod($contract, '2026-01'));
	}//end testAnImpossibleMonthHasNoHours()

	/**
	 * A weekly year counts no contract periods, so its figures carry no contract hours.
	 *
	 * @return void
	 */
	public function testAWeeklyYearCountsNoContractPeriods(): void {
		$figures = AwfHoursReview::figures(
			[['startDate' => '2026-01-01', 'hoursPerWeek' => 24]],
			[['period' => '2026-W10', 'hours' => 40.0, 'low' => true]],
			'2026-W10'
		);

		self::assertSame(40.0, $figures['paid']);
		self::assertSame(0.0, $figures['contract']);
		self::assertSame(0, $figures['overrunPercent']);
		self::assertFalse(AwfHoursReview::exceeds($figures));
	}//end testAWeeklyYearCountsNoContractPeriods()

	/**
	 * Without a recorded basis a slip is reviewable when its engine snapshot ran the low tariff.
	 *
	 * @return void
	 */
	public function testReviewableFallsBackToTheSnapshot(): void {
		self::assertTrue(AwfHoursReview::reviewable(['engineInputSnapshot' => ['awfTariff' => 'low']]));
		self::assertFalse(AwfHoursReview::reviewable(['engineInputSnapshot' => ['awfTariff' => 'high']]));
		self::assertFalse(AwfHoursReview::reviewable(['engineInputSnapshot' => '{"awfTariff":"low"}']));
		self::assertFalse(AwfHoursReview::reviewable([]));
	}//end testReviewableFallsBackToTheSnapshot()
}//end class
