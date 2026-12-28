<?php

/**
 * Unit tests for IkbBudgets: what a spend request changes.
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
 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-individual-choice-budget-shall-accrue-and-be-spent-by-approved-request-req-rsp-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\IkbBudgets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A request without employee, year or a positive amount spends nothing.
 */
#[CoversClass(\OCA\Humaniq\Service\IkbBudgets::class)]
class IkbBudgetsTest extends TestCase {

	/**
	 * An incomplete request changes no budget; a complete one adds to the spent amount.
	 *
	 * @return void
	 */
	public function testOnlyACompleteRequestSpends(): void {
		$budgets = new IkbBudgets([['id' => 'ikb-1', 'employeeId' => 'emp-1', 'year' => 2026, 'spent' => 100.0]]);

		$budgets->spend(['employeeId' => '', 'year' => 2026, 'amount' => 50.0]);
		$budgets->spend(['employeeId' => 'emp-1', 'year' => 0, 'amount' => 50.0]);
		$budgets->spend(['employeeId' => 'emp-1', 'year' => 2026, 'amount' => 0]);
		self::assertSame(100.0, $budgets->get('emp-1', 2026)['spent']);
		self::assertSame([], $budgets->changed());

		$budgets->spend(['employeeId' => 'emp-1', 'year' => 2026, 'amount' => 25.5]);
		self::assertSame(125.5, $budgets->get('emp-1', 2026)['spent']);
	}//end testOnlyACompleteRequestSpends()

}//end class
