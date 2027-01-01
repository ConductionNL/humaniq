<?php

/**
 * Unit tests for PensionPremium.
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
 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use InvalidArgumentException;
use OCA\Humaniq\Payroll\PensionPremium;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The pension part of a calculation refuses negatives and says when it is empty.
 */
#[CoversClass(PensionPremium::class)]
final class PensionPremiumTest extends TestCase {

	/**
	 * A premium made with no arguments carries nothing.
	 *
	 * @return void
	 */
	public function testTheDefaultPremiumIsEmpty(): void {
		$premium = new PensionPremium();

		$this->assertTrue($premium->isEmpty());
		$this->assertSame(0, $premium->pensionBaseCents);
		$this->assertSame(0.0, $premium->employeePercentage);
		$this->assertSame(0.0, $premium->employerPercentage);
	}//end testTheDefaultPremiumIsEmpty()

	/**
	 * The given base and percentages are kept.
	 *
	 * @return void
	 */
	public function testTheGivenFiguresAreKept(): void {
		$premium = new PensionPremium(250000, 6.5, 12.25);

		$this->assertFalse($premium->isEmpty());
		$this->assertSame(250000, $premium->pensionBaseCents);
		$this->assertSame(6.5, $premium->employeePercentage);
		$this->assertSame(12.25, $premium->employerPercentage);
	}//end testTheGivenFiguresAreKept()

	/**
	 * Any one figure above zero makes the premium non-empty.
	 *
	 * @param int   $base     The base in cents.
	 * @param float $employee The employee percentage.
	 * @param float $employer The employer percentage.
	 *
	 * @return void
	 */
	#[DataProvider('singleFigureProvider')]
	public function testOneFigureAloneMakesItNonEmpty(int $base, float $employee, float $employer): void {
		$this->assertFalse((new PensionPremium($base, $employee, $employer))->isEmpty());
	}//end testOneFigureAloneMakesItNonEmpty()

	/**
	 * Premiums where exactly one figure is set.
	 *
	 * @return array<string, array{int, float, float}>
	 */
	public static function singleFigureProvider(): array {
		return [
			'base only'     => [1, 0.0, 0.0],
			'employee only' => [0, 0.1, 0.0],
			'employer only' => [0, 0.0, 0.1],
		];
	}//end singleFigureProvider()

	/**
	 * A negative figure is refused.
	 *
	 * @param int   $base     The base in cents.
	 * @param float $employee The employee percentage.
	 * @param float $employer The employer percentage.
	 *
	 * @return void
	 */
	#[DataProvider('negativeFigureProvider')]
	public function testANegativeFigureIsRefused(int $base, float $employee, float $employer): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('cannot be negative');

		new PensionPremium($base, $employee, $employer);
	}//end testANegativeFigureIsRefused()

	/**
	 * Premiums where one figure is negative.
	 *
	 * @return array<string, array{int, float, float}>
	 */
	public static function negativeFigureProvider(): array {
		return [
			'negative base'     => [-1, 0.0, 0.0],
			'negative employee' => [0, -0.5, 0.0],
			'negative employer' => [0, 0.0, -0.5],
		];
	}//end negativeFigureProvider()
}//end class
