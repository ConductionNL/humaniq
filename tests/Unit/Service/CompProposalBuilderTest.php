<?php

/**
 * Unit tests for CompProposalBuilder.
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
 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CompProposalBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The pure proposal arithmetic of a compensation cycle.
 */
#[CoversClass(\OCA\Humaniq\Service\CompProposalBuilder::class)]
final class CompProposalBuilderTest extends TestCase {

	/**
	 * One open contract from 2024.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function contracts(): array {
		return [['id' => 'c-1', 'startDate' => '2024-01-01', 'endDate' => '', 'hourlyWage' => 20]];
	}//end contracts()

	/**
	 * Without a positive current salary the raise is skipped.
	 *
	 * @return void
	 */
	public function testNoSalaryIsSkipped(): void {
		$builder = new CompProposalBuilder();
		$cycle   = ['effectiveDate' => '2026-07-01', 'raisePercentage' => 2];

		self::assertSame(['skip' => 'no-salary'], $builder->raiseProposal($cycle, $this->contracts(), null));
		self::assertSame(['skip' => 'no-salary'], $builder->raiseProposal($cycle, $this->contracts(), 0));
	}//end testNoSalaryIsSkipped()

	/**
	 * A fixed-amount raise adds the cents and states the euro amount.
	 *
	 * @return void
	 */
	public function testAFixedAmountRaiseAddsTheAmount(): void {
		$builder = new CompProposalBuilder();
		$cycle   = ['effectiveDate' => '2026-07-01', 'raisePercentage' => 0, 'raiseAmountCents' => '12550', 'name' => 'CAO 2026'];

		self::assertSame(
			[
				'contractId' => 'c-1',
				'effectiveDate' => '2026-07-01',
				'adjustmentKind' => 'collective',
				'proposedSalary' => 312550,
				'rationale' => 'Collectieve verhoging van 125,5 euro per maand (CAO 2026).',
			],
			$builder->raiseProposal($cycle, $this->contracts(), 300000)
		);
	}//end testAFixedAmountRaiseAddsTheAmount()

	/**
	 * raiseOf() prefers a non-zero percentage, then a non-zero amount, else null.
	 *
	 * @return void
	 */
	public function testRaiseOf(): void {
		$builder = new CompProposalBuilder();

		self::assertSame(['percentage' => 2.5, 'amount' => null], $builder->raiseOf(['raisePercentage' => '2.5', 'raiseAmountCents' => 100]));
		self::assertSame(['percentage' => null, 'amount' => 100], $builder->raiseOf(['raisePercentage' => 0, 'raiseAmountCents' => '100']));
		self::assertNull($builder->raiseOf(['raisePercentage' => 0, 'raiseAmountCents' => 0]));
		self::assertNull($builder->raiseOf(['raiseAmountCents' => 'x']));
	}//end testRaiseOf()

	/**
	 * A cycle without a valid period falls back to the effective date's year.
	 *
	 * @return void
	 */
	public function testStepDueFallsBackToTheEffectiveYear(): void {
		$builder  = new CompProposalBuilder();
		$contract = ['id' => 'c-1', 'startDate' => '2024-01-01', 'stepDate' => '2026-03-01'];

		self::assertTrue($builder->stepDue(['period' => 'next spring', 'effectiveDate' => '2026-07-01'], $contract));
		self::assertFalse($builder->stepDue(['period' => '', 'effectiveDate' => '2027-07-01'], $contract));
		self::assertFalse($builder->stepDue(['period' => '2026-04', 'effectiveDate' => '2026-07-01'], $contract));
		self::assertTrue($builder->stepDue(['period' => '2026-03', 'effectiveDate' => '2026-07-01'], $contract));
	}//end testStepDueFallsBackToTheEffectiveYear()

	/**
	 * The next step is the first band step above the contract's own, and a
	 * band step without a numeric step or salary is ignored.
	 *
	 * @return void
	 */
	public function testStepProposalSkipsMalformedBandSteps(): void {
		$builder  = new CompProposalBuilder();
		$contract = ['id' => 'c-1', 'salaryStep' => 1, 'stepDate' => ' 2026-03-01 ', 'salaryBandId' => 'b-1'];
		$band     = [
			'title' => 'Schaal 8',
			'steps' => [
				['step' => 3, 'monthlySalaryCents' => '350000'],
				['step' => 2, 'monthlySalaryCents' => 'x'],
				['step' => 'y', 'monthlySalaryCents' => 999],
				['step' => 1, 'monthlySalaryCents' => 300000],
			],
		];

		$proposal = $builder->stepProposal($contract, $band);

		self::assertSame(3, $proposal['toStep']);
		self::assertSame(350000, $proposal['proposedSalary']);
		self::assertSame(1, $proposal['fromStep']);
		self::assertSame('2026-03-01', $proposal['effectiveDate']);
		self::assertSame('step-increase', $proposal['adjustmentKind']);
		self::assertSame('Periodiek: van trede 1 naar trede 3 in Schaal 8.', $proposal['rationale']);
	}//end testStepProposalSkipsMalformedBandSteps()

	/**
	 * At the top of the band, or without a band, the contract is skipped.
	 *
	 * @return void
	 */
	public function testStepProposalSkipsAtTheTopOfTheBand(): void {
		$builder  = new CompProposalBuilder();
		$contract = ['id' => 'c-1', 'salaryStep' => 2, 'stepDate' => '2026-03-01', 'salaryBandId' => 'b-1'];

		self::assertSame(['skip' => 'top-of-band'], $builder->stepProposal($contract, ['steps' => [['step' => 2, 'monthlySalaryCents' => 1]]]));
		self::assertSame(['skip' => 'top-of-band'], $builder->stepProposal($contract, null));
		self::assertSame(['skip' => 'top-of-band'], $builder->stepProposal($contract, ['steps' => 'none']));
	}//end testStepProposalSkipsAtTheTopOfTheBand()
}//end class
