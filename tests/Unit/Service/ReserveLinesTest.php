<?php

/**
 * Unit tests for the reserve payout line builder.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-holiday-allowance-shall-be-paid-out-on-the-administrations-schedule-and-on-leaving-req-rsp-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ReservationPayoutService;
use OCA\Humaniq\Service\ReservationPeriods;
use OCA\Humaniq\Service\ReserveLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * When a reserve is paid out, for how much and over which basis period.
 *
 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-holiday-allowance-shall-be-paid-out-on-the-administrations-schedule-and-on-leaving-req-rsp-002
 */
#[CoversClass(ReserveLines::class)]
#[UsesClass(ReservationPeriods::class)]
class ReserveLinesTest extends TestCase {

	private ReservationPayoutService&Stub $math;

	private ReserveLines $lines;

	protected function setUp(): void {
		$this->math  = $this->createStub(ReservationPayoutService::class);
		$this->lines = new ReserveLines($this->math);
	}

	/**
	 * Swap the stub for a mock, for a test that checks how the arithmetic is called.
	 *
	 * @return ReservationPayoutService&MockObject
	 */
	private function expectingMath(): ReservationPayoutService&MockObject {
		$mock        = $this->createMock(ReservationPayoutService::class);
		$this->math  = $mock;
		$this->lines = new ReserveLines($mock);

		return $mock;
	}

	/**
	 * @param array<string, mixed> $overrides Values replacing the defaults.
	 *
	 * @return array<string, mixed>
	 */
	private function due(array $overrides = []): array {
		return ($overrides + [
			'schedule'     => ['holidayAllowancePayout' => 'yearly', 'holidayAllowanceMonth' => 5, 'endOfYearMonth' => 12],
			'period'       => '2026-05',
			'leaving'      => false,
			'history'      => ['payslips' => [], 'payouts' => []],
			'currentCents' => 1000,
		]);
	}

	public function testHolidayAllowancePaidPerPeriodPaysThePeriodsOwnReserve(): void {
		$due  = $this->due(['schedule' => ['holidayAllowancePayout' => 'per-period', 'holidayAllowanceMonth' => 5, 'endOfYearMonth' => 12], 'period' => '2026-03']);
		$line = $this->lines->reserveLine(ReservationPayoutService::KIND_HOLIDAY_ALLOWANCE, $due);

		self::assertSame(
			[
				'kind'        => ReservationPayoutService::KIND_HOLIDAY_ALLOWANCE,
				'reason'      => 'per-period',
				'basisFrom'   => '2026-03',
				'basisTo'     => '2026-03',
				'amount'      => 1000,
				'specialRate' => true,
			],
			$line
		);
	}

	public function testPerPeriodWithNothingReservedPaysNothing(): void {
		$due = $this->due(['schedule' => ['holidayAllowancePayout' => 'per-period', 'holidayAllowanceMonth' => 5, 'endOfYearMonth' => 12], 'currentCents' => 0]);

		self::assertNull($this->lines->reserveLine(ReservationPayoutService::KIND_HOLIDAY_ALLOWANCE, $due));
	}

	public function testOutsideThePayoutMonthAndNotLeavingPaysNothing(): void {
		$math = $this->expectingMath();
		$math->expects(self::never())->method('openBalance');

		self::assertNull($this->lines->reserveLine(ReservationPayoutService::KIND_HOLIDAY_ALLOWANCE, $this->due(['period' => '2026-03'])));
	}

	public function testPayoutMonthAddsTheOpenBalanceToThePeriodsOwnReserve(): void {
		$math = $this->expectingMath();
		$math->method('basisPeriod')->willReturn(['from' => '2025-06', 'to' => '2026-05']);
		$math->expects(self::once())->method('openBalance')
			->with(
				ReservationPayoutService::KIND_HOLIDAY_ALLOWANCE,
				['from' => '2025-06', 'to' => '2026-04', 'payslips' => [], 'payouts' => []]
			)
			->willReturn(5000);

		$line = $this->lines->reserveLine(ReservationPayoutService::KIND_HOLIDAY_ALLOWANCE, $this->due());

		self::assertSame('scheduled', $line['reason']);
		self::assertSame(6000, $line['amount']);
		self::assertSame('2025-06', $line['basisFrom']);
		self::assertSame('2026-05', $line['basisTo']);
		self::assertTrue($line['specialRate']);
	}

	public function testBasisStartsTheMonthAfterTheLastPayoutOfTheKind(): void {
		$math = $this->expectingMath();
		$math->method('basisPeriod')->willReturn(['from' => '2025-06', 'to' => '2026-05']);
		$math->expects(self::once())->method('openBalance')
			->with(
				ReservationPayoutService::KIND_HOLIDAY_ALLOWANCE,
				self::callback(static fn (array $basis): bool => $basis['from'] === '2026-02')
			)
			->willReturn(200);
		$history = ['payslips' => [], 'payouts' => [['kind' => ReservationPayoutService::KIND_HOLIDAY_ALLOWANCE, 'basisTo' => '2026-01']]];

		$line = $this->lines->reserveLine(ReservationPayoutService::KIND_HOLIDAY_ALLOWANCE, $this->due(['history' => $history]));

		self::assertSame('2026-02', $line['basisFrom']);
		self::assertSame(1200, $line['amount']);
	}

	public function testLeavingOutsideThePayoutMonthIsPaidAsLeaving(): void {
		$this->math->method('basisPeriod')->willReturn(['from' => '2025-06', 'to' => '2026-03']);
		$this->math->method('openBalance')->willReturn(300);

		$line = $this->lines->reserveLine(ReservationPayoutService::KIND_HOLIDAY_ALLOWANCE, $this->due(['period' => '2026-03', 'leaving' => true]));

		self::assertSame('leaving', $line['reason']);
		self::assertSame(1300, $line['amount']);
		self::assertSame('2026-03', $line['basisTo']);
	}

	public function testNothingOwedGivesNoLine(): void {
		$this->math->method('basisPeriod')->willReturn(['from' => '2025-06', 'to' => '2026-05']);
		$this->math->method('openBalance')->willReturn(0);

		self::assertNull($this->lines->reserveLine(ReservationPayoutService::KIND_HOLIDAY_ALLOWANCE, $this->due(['currentCents' => 0])));
	}

	public function testEndOfYearUsesItsOwnPayoutMonth(): void {
		$math = $this->expectingMath();
		$math->expects(self::once())->method('basisPeriod')
			->with(ReservationPayoutService::KIND_END_OF_YEAR, '2026-12')
			->willReturn(['from' => '2026-01', 'to' => '2026-12']);
		$math->method('openBalance')->willReturn(900);

		$line = $this->lines->reserveLine(ReservationPayoutService::KIND_END_OF_YEAR, $this->due(['period' => '2026-12']));

		self::assertSame(ReservationPayoutService::KIND_END_OF_YEAR, $line['kind']);
		self::assertSame('scheduled', $line['reason']);
		self::assertSame(1900, $line['amount']);
	}
}
