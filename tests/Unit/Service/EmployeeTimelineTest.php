<?php

/**
 * EmployeeTimeline unit tests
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
 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Humaniq\Service\EmployeeTimeline;
use PHPUnit\Framework\TestCase;

/**
 * Employees are placed on a timeline and counted over a window.
 */
class EmployeeTimelineTest extends TestCase {

	/**
	 * The subject.
	 *
	 * @var EmployeeTimeline
	 */
	private EmployeeTimeline $timeline;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->timeline = new EmployeeTimeline();

	}//end setUp()

	/**
	 * Rows with a readable start date are placed; the others are counted as excluded.
	 *
	 * @return void
	 */
	public function testPlaceKeepsRowsWithAStartDate(): void {
		$result = $this->timeline->place(
			[
				['startDate' => '2026-01-01', 'endDate' => '2026-06-30'],
				['startDate' => '2026-02-01'],
				['startDate' => '2026-03-01', 'endDate' => ''],
				['startDate' => ''],
				['startDate' => 'not a date'],
				['endDate' => '2026-01-01'],
				['startDate' => 20260101],
			]
		);

		self::assertSame(4, $result['excluded']);
		self::assertCount(3, $result['placed']);
		self::assertEquals(new DateTimeImmutable('2026-01-01'), $result['placed'][0]['start']);
		self::assertEquals(new DateTimeImmutable('2026-06-30'), $result['placed'][0]['end']);
		self::assertNull($result['placed'][1]['end']);
		self::assertNull($result['placed'][2]['end']);

	}//end testPlaceKeepsRowsWithAStartDate()

	/**
	 * Headcount is taken at the window's end; starters and leavers fall inside the window, ends included.
	 *
	 * @return void
	 */
	public function testCountOverAWindow(): void {
		$placed = $this->timeline->place(
			[
				['startDate' => '2025-01-01'],
				['startDate' => '2026-01-01'],
				['startDate' => '2026-03-31'],
				['startDate' => '2025-01-01', 'endDate' => '2026-02-15'],
				['startDate' => '2025-01-01', 'endDate' => '2026-03-31'],
				['startDate' => '2025-01-01', 'endDate' => '2026-04-01'],
				['startDate' => '2026-04-01'],
				['startDate' => '2024-01-01', 'endDate' => '2025-12-31'],
			]
		)['placed'];

		$counts = $this->timeline->countOver($placed, new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-03-31'));

		self::assertSame(['headcount' => 4, 'starters' => 2, 'leavers' => 2], $counts);

	}//end testCountOverAWindow()

	/**
	 * Nobody placed counts zero everywhere.
	 *
	 * @return void
	 */
	public function testCountOverNothing(): void {
		$counts = $this->timeline->countOver([], new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-12-31'));

		self::assertSame(['headcount' => 0, 'starters' => 0, 'leavers' => 0], $counts);

	}//end testCountOverNothing()
}//end class
