<?php

/**
 * Unit tests for the small value carriers the payroll and review services pass around.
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
 * @spec exclude value carriers with no behaviour of their own
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use Error;
use OCA\Humaniq\Flow\ExpectedStatus;
use OCA\Humaniq\Payroll\SickPayAmounts;
use OCA\Humaniq\Payroll\SickPayBasis;
use OCA\Humaniq\Service\AwfReviewTarget;
use OCA\Humaniq\Service\CompProposal;
use OCA\Humaniq\Service\HandoffLookupFailed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each carrier hands back what it was built with and refuses to change afterwards.
 */
#[CoversClass(\OCA\Humaniq\Flow\ExpectedStatus::class)]
#[CoversClass(\OCA\Humaniq\Payroll\SickPayAmounts::class)]
#[CoversClass(\OCA\Humaniq\Payroll\SickPayBasis::class)]
#[CoversClass(\OCA\Humaniq\Service\AwfReviewTarget::class)]
#[CoversClass(\OCA\Humaniq\Service\CompProposal::class)]
#[CoversClass(\OCA\Humaniq\Service\HandoffLookupFailed::class)]
class ValueCarriersTest extends TestCase {

	/**
	 * The sick pay amounts keep the four cent figures apart.
	 *
	 * @return void
	 */
	public function testSickPayAmountsKeepTheirFourFigures(): void {
		$amounts = new SickPayAmounts(doorbetaaldLoonCents: 200000, wachtdagDeductionCents: 9000, payableGrossCents: 191000, minimumWageFloorCents: 180000);

		$this->assertSame(200000, $amounts->doorbetaaldLoonCents);
		$this->assertSame(9000, $amounts->wachtdagDeductionCents);
		$this->assertSame(191000, $amounts->payableGrossCents);
		$this->assertSame(180000, $amounts->minimumWageFloorCents);

		$this->expectException(Error::class);
		$amounts->payableGrossCents = 1;
	}//end testSickPayAmountsKeepTheirFourFigures()

	/**
	 * The sick pay basis keeps the floor flag, the percentage, the year flag and the reference wage.
	 *
	 * @return void
	 */
	public function testSickPayBasisKeepsItsFields(): void {
		$basis = new SickPayBasis(floorApplied: true, appliedPercentage: 70.0, yearOne: false, referenceWageCents: 250000);

		$this->assertTrue($basis->floorApplied);
		$this->assertSame(70.0, $basis->appliedPercentage);
		$this->assertFalse($basis->yearOne);
		$this->assertSame(250000, $basis->referenceWageCents);

		$this->expectException(Error::class);
		$basis->floorApplied = false;
	}//end testSickPayBasisKeepsItsFields()

	/**
	 * The expected status keeps the accepted statuses and the refusal text.
	 *
	 * @return void
	 */
	public function testExpectedStatusKeepsAcceptedAndRefusal(): void {
		$expected = new ExpectedStatus(accepted: ['draft', 'review'], refusal: 'The run is not open for review.');

		$this->assertSame(['draft', 'review'], $expected->accepted);
		$this->assertSame('The run is not open for review.', $expected->refusal);

		$this->expectException(Error::class);
		$expected->refusal = 'other';
	}//end testExpectedStatusKeepsAcceptedAndRefusal()

	/**
	 * The review target keeps its kind and slip, and the proposal keeps its employee and payload.
	 *
	 * @return void
	 */
	public function testReviewTargetAndProposalKeepTheirParts(): void {
		$target   = new AwfReviewTarget(kind: 'sickness', slip: ['id' => 's-1']);
		$proposal = new CompProposal(employee: ['id' => 'e-1'], payload: ['salary' => 3000]);

		$this->assertSame('sickness', $target->kind);
		$this->assertSame(['id' => 's-1'], $target->slip);
		$this->assertSame(['id' => 'e-1'], $proposal->employee);
		$this->assertSame(['salary' => 3000], $proposal->payload);

		$this->expectException(Error::class);
		$proposal->payload = [];
	}//end testReviewTargetAndProposalKeepTheirParts()

	/**
	 * A failed handoff lookup is a runtime exception that carries its message.
	 *
	 * @return void
	 */
	public function testHandoffLookupFailedIsARuntimeExceptionWithItsMessage(): void {
		$failure = new HandoffLookupFailed('lookup failed for run r-1');

		$this->assertInstanceOf(RuntimeException::class, $failure);
		$this->assertSame('lookup failed for run r-1', $failure->getMessage());
	}//end testHandoffLookupFailedIsARuntimeExceptionWithItsMessage()
}//end class
