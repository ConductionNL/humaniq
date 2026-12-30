<?php

/**
 * CostRateRequest unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Controller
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
 * @spec openspec/specs/employer-hourly-cost-rate/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use OCA\Humaniq\Controller\CostRateRequest;
use PHPUnit\Framework\TestCase;

/**
 * One cost-rate request as the controller resolves it.
 */
class CostRateRequestTest extends TestCase {

	/**
	 * A new request names no employee, no period and no additions.
	 *
	 * @return void
	 */
	public function testANewRequestIsEmpty(): void {
		$request = new CostRateRequest();

		$this->assertSame('', $request->employeeId);
		$this->assertSame('', $request->period);
		$this->assertSame([], $request->additions);
	}//end testANewRequestIsEmpty()

	/**
	 * The employee, the period and the caller's additions are kept as set.
	 *
	 * @return void
	 */
	public function testTheResolvedValuesAreKept(): void {
		$request             = new CostRateRequest();
		$request->employeeId = 'emp-7';
		$request->period     = '2026-11';
		$request->additions  = [['kind' => 'lease-car', 'monthlyCents' => 45000]];

		$this->assertSame('emp-7', $request->employeeId);
		$this->assertSame('2026-11', $request->period);
		$this->assertSame([['kind' => 'lease-car', 'monthlyCents' => 45000]], $request->additions);
	}//end testTheResolvedValuesAreKept()

	/**
	 * Two requests never share additions.
	 *
	 * @return void
	 */
	public function testRequestsDoNotShareAdditions(): void {
		$first            = new CostRateRequest();
		$first->additions = [['kind' => 'bonus']];

		$second = new CostRateRequest();

		$this->assertSame([], $second->additions);
	}//end testRequestsDoNotShareAdditions()
}//end class
