<?php

/**
 * ExpenseFold unit tests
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
 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ExpenseFold;
use PHPUnit\Framework\TestCase;

/**
 * One employee's expense fold in one run starts at zero and keeps what is added to it.
 */
class ExpenseFoldTest extends TestCase {

	/**
	 * A new fold has no employee, no run and nothing counted yet.
	 *
	 * @return void
	 */
	public function testANewFoldStartsAtZero(): void {
		$fold = new ExpenseFold();

		$this->assertSame([], $fold->inputs);
		$this->assertSame('', $fold->employeeId);
		$this->assertSame('', $fold->period);
		$this->assertSame('', $fold->runId);
		$this->assertSame('', $fold->lastDay);
		$this->assertSame(
			['claimCents' => 0, 'claimIds' => [], 'taxedCents' => 0, 'untaxedCents' => 0, 'lines' => [], 'wkr' => []],
			$fold->totals
		);
	}//end testANewFoldStartsAtZero()

	/**
	 * The totals keep what a fold adds to them, and the run's context stays as set.
	 *
	 * @return void
	 */
	public function testTheFoldKeepsWhatIsAddedToIt(): void {
		$fold             = new ExpenseFold();
		$fold->employeeId = 'emp-1';
		$fold->period     = '2026-11';
		$fold->runId      = 'run-9';
		$fold->lastDay    = '2026-11-30';

		$fold->totals['claimCents']  += 1250;
		$fold->totals['claimIds'][]   = 'claim-1';
		$fold->totals['untaxedCents'] += 1250;

		$this->assertSame('emp-1', $fold->employeeId);
		$this->assertSame('2026-11', $fold->period);
		$this->assertSame('run-9', $fold->runId);
		$this->assertSame('2026-11-30', $fold->lastDay);
		$this->assertSame(1250, $fold->totals['claimCents']);
		$this->assertSame(['claim-1'], $fold->totals['claimIds']);
		$this->assertSame(1250, $fold->totals['untaxedCents']);
		$this->assertSame(0, $fold->totals['taxedCents']);
	}//end testTheFoldKeepsWhatIsAddedToIt()

	/**
	 * Two folds never share totals, so one employee's claims cannot leak into another's.
	 *
	 * @return void
	 */
	public function testFoldsDoNotShareTotals(): void {
		$first                      = new ExpenseFold();
		$first->totals['claimCents'] = 900;

		$second = new ExpenseFold();

		$this->assertSame(0, $second->totals['claimCents']);
	}//end testFoldsDoNotShareTotals()
}//end class
