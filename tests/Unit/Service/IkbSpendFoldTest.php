<?php

/**
 * IkbSpendFold unit tests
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

use OCA\Humaniq\Service\IkbSpendFold;
use PHPUnit\Framework\TestCase;

/**
 * Approved choice-budget requests become payout lines, and the remainder is paid when due.
 */
class IkbSpendFoldTest extends TestCase {

	/**
	 * The inputs of one employee's run, with the given overrides.
	 *
	 * @param array<string, mixed> $overrides Fields that replace the defaults.
	 *
	 * @return array<string, mixed>
	 */
	private function inputs(array $overrides=[]): array {
		return array_merge(
			[
				'period'     => '2026-06',
				'employeeId' => 'emp-1',
				'leaving'    => false,
				'schedule'   => ['ikbPayOutRemainder' => false],
				'budgets'    => ['emp-1|2026' => ['balance' => 100.00]],
				'requests'   => [],
				'goals'      => [],
			],
			$overrides
		);
	}//end inputs()

	/**
	 * An empty fold for one employee with the given accrual.
	 *
	 * @param int $accruedCents The choice budget accrued this run.
	 *
	 * @return array<string, mixed>
	 */
	private function fold(int $accruedCents=0): array {
		return ['lines' => [], 'wkr' => [], 'ikbAccruedCents' => $accruedCents];
	}//end fold()

	/**
	 * A taxed request becomes a special-rate line; no remainder is paid mid-year.
	 *
	 * @return void
	 */
	public function testTaxedRequestBecomesASpecialRateLine(): void {
		$inputs = $this->inputs(['requests' => ['emp-1' => [['id' => 'req-1', 'amount' => 40.25, 'goal' => 'cash']]]]);

		$fold = (new IkbSpendFold())->withIkb($this->fold(), $inputs);

		$this->assertSame(
			[
				[
					'kind'              => 'ikb',
					'reason'            => 'ikb-request',
					'basisFrom'         => '2026-06',
					'basisTo'           => '2026-06',
					'amount'            => 4025,
					'ikbSpendRequestId' => 'req-1',
					'specialRate'       => true,
				],
			],
			$fold['lines']
		);
		$this->assertSame([], $fold['wkr']);
	}//end testTaxedRequestBecomesASpecialRateLine()

	/**
	 * A request for a tax-exempt goal is paid at the normal rate and books a WKR row.
	 *
	 * @return void
	 */
	public function testExemptGoalBooksAWkrRow(): void {
		$inputs = $this->inputs(
			[
				'requests' => ['emp-1' => [['@self' => ['id' => 'req-2'], 'employeeId' => 'emp-1', 'amount' => 250, 'goal' => 'goal', 'ikbGoalId' => 'g-1']]],
				'goals'    => ['g-1' => ['name' => 'Opleiding', 'taxTreatment' => 'exempt', 'wkrCategory' => 'gerichte-vrijstelling']],
			]
		);

		$fold = (new IkbSpendFold())->withIkb($this->fold(), $inputs);

		$this->assertFalse($fold['lines'][0]['specialRate']);
		$this->assertSame('req-2', $fold['lines'][0]['ikbSpendRequestId']);
		$this->assertSame(
			[
				[
					'year'            => 2026,
					'date'            => '2026-06-01',
					'description'     => 'Keuzebudget: Opleiding',
					'amount'          => 250.0,
					'wkrCategory'     => 'gerichte-vrijstelling',
					'employeeId'      => 'emp-1',
					'sourceReference' => 'ikb:req-2',
				],
			],
			$fold['wkr']
		);
	}//end testExemptGoalBooksAWkrRow()

	/**
	 * Leave purchases, zero amounts and other employees' requests are not paid.
	 *
	 * @return void
	 */
	public function testSkippedRequests(): void {
		$inputs = $this->inputs(
			[
				'requests' => [
					'emp-1' => [['id' => 'a', 'amount' => 80, 'goal' => 'leave'], ['id' => 'b', 'amount' => 0]],
					'emp-2' => [['id' => 'c', 'amount' => 50]],
				],
			]
		);

		$this->assertSame($this->fold(), (new IkbSpendFold())->withIkb($this->fold(), $inputs));
	}//end testSkippedRequests()

	/**
	 * On leaving, the remainder is balance plus accrual minus what is spent now.
	 *
	 * @return void
	 */
	public function testLeavingPaysTheRemainder(): void {
		$inputs = $this->inputs(['leaving' => true, 'requests' => ['emp-1' => [['id' => 'r', 'amount' => 30]]]]);

		$fold = (new IkbSpendFold())->withIkb($this->fold(2000), $inputs);

		$this->assertCount(2, $fold['lines']);
		$this->assertSame(
			['kind' => 'ikb', 'reason' => 'leaving', 'basisFrom' => '2026-01', 'basisTo' => '2026-06', 'amount' => 9000, 'specialRate' => true],
			$fold['lines'][1]
		);
	}//end testLeavingPaysTheRemainder()

	/**
	 * In December with remainder payout on, the remainder is paid; otherwise not.
	 *
	 * @return void
	 */
	public function testDecemberRemainderFollowsTheSchedule(): void {
		$subject = new IkbSpendFold();
		$on      = $this->inputs(['period' => '2026-12', 'schedule' => ['ikbPayOutRemainder' => true]]);
		$off     = $this->inputs(['period' => '2026-12']);
		$june    = $this->inputs(['schedule' => ['ikbPayOutRemainder' => true]]);

		$this->assertSame('ikb-remainder', $subject->withIkb($this->fold(), $on)['lines'][0]['reason']);
		$this->assertSame(10000, $subject->withIkb($this->fold(), $on)['lines'][0]['amount']);
		$this->assertSame([], $subject->withIkb($this->fold(), $off)['lines']);
		$this->assertSame([], $subject->withIkb($this->fold(), $june)['lines']);
	}//end testDecemberRemainderFollowsTheSchedule()

	/**
	 * No remainder line is written when nothing is left.
	 *
	 * @return void
	 */
	public function testNoRemainderWhenNothingLeft(): void {
		$inputs = $this->inputs(['leaving' => true, 'budgets' => [], 'requests' => ['emp-1' => [['id' => 'r', 'amount' => 10]]]]);

		$fold = (new IkbSpendFold())->withIkb($this->fold(1000), $inputs);

		$this->assertCount(1, $fold['lines']);
		$this->assertSame('ikb-request', $fold['lines'][0]['reason']);
	}//end testNoRemainderWhenNothingLeft()
}//end class
