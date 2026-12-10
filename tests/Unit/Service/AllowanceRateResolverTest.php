<?php

/**
 * Tests for AllowanceRateResolver.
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
 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-an-end-of-year-payment-shall-be-reserved-and-paid-when-a-rate-applies-req-rsp-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AllowanceRateResolver;
use PHPUnit\Framework\TestCase;

/**
 * The contract's own rate wins; otherwise a confirmed CAO leaf answers.
 */
final class AllowanceRateResolverTest extends TestCase {

	/**
	 * A contract under CAO Rijk without its own rate gets the CAO's IKB
	 * percentage, read from the leaf entry's `pct`.
	 *
	 * @return void
	 */
	public function testAConfirmedCaoLeafGivesTheRate(): void {
		self::assertSame(16.5, (new AllowanceRateResolver())->rate(['cao' => 'cao-rijk'], 'ikb'));
	}//end testAConfirmedCaoLeafGivesTheRate()

	/**
	 * The contract's own rate wins over the CAO.
	 *
	 * @return void
	 */
	public function testTheContractsOwnRateWins(): void {
		self::assertSame(8.0, (new AllowanceRateResolver())->rate(['cao' => 'cao-rijk', 'ikbRate' => '8'], 'ikb'));
	}//end testTheContractsOwnRateWins()

	/**
	 * A confirmed CAO that names no such allowance, an unconfirmed CAO, no
	 * CAO and an unknown allowance all have no rate.
	 *
	 * @return void
	 */
	public function testWithoutAConfirmedEntryThereIsNoRate(): void {
		$resolver = new AllowanceRateResolver();

		self::assertNull($resolver->rate(['cao' => 'cao-rijk'], 'endOfYear'));
		self::assertNull($resolver->rate(['cao' => 'cao-onderwijs-vo'], 'endOfYear'));
		self::assertNull($resolver->rate([], 'ikb'));
		self::assertNull($resolver->rate(['ikbRate' => 5], 'holiday'));
	}//end testWithoutAConfirmedEntryThereIsNoRate()

}//end class
