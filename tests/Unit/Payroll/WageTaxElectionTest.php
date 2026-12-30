<?php

/**
 * WageTaxElection unit tests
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\WageTaxElection;
use PHPUnit\Framework\TestCase;

/**
 * A wage tax election keeps the table colour, the tax credit choice and the 30% ruling rate it was given.
 *
 * @covers \OCA\Humaniq\Payroll\WageTaxElection
 */
class WageTaxElectionTest extends TestCase {

	/**
	 * Without a ruling rate the election applies none.
	 *
	 * @return void
	 */
	public function testWithoutARulingRateTheRateIsZero(): void {
		$election = new WageTaxElection(taxTableColor: 'white', loonheffingskortingToegepast: true);

		$this->assertSame('white', $election->taxTableColor);
		$this->assertTrue($election->loonheffingskortingToegepast);
		$this->assertSame(0.0, $election->thirtyPercentRulingRate);
	}//end testWithoutARulingRateTheRateIsZero()

	/**
	 * Every value given is read back unchanged, the tax credit choice included when it is off.
	 *
	 * @return void
	 */
	public function testTheGivenValuesAreReadBack(): void {
		$election = new WageTaxElection(taxTableColor: 'green', loonheffingskortingToegepast: false, thirtyPercentRulingRate: 0.27);

		$this->assertSame('green', $election->taxTableColor);
		$this->assertFalse($election->loonheffingskortingToegepast);
		$this->assertSame(0.27, $election->thirtyPercentRulingRate);
	}//end testTheGivenValuesAreReadBack()

	/**
	 * The election cannot be changed once made.
	 *
	 * @return void
	 */
	public function testTheElectionIsReadOnly(): void {
		$election = new WageTaxElection(taxTableColor: 'white', loonheffingskortingToegepast: true);

		$this->expectException(\Error::class);
		// @phpstan-ignore-next-line property.readOnlyAssignOutOfClass -- asserting the readonly guard.
		$election->taxTableColor = 'green';
	}//end testTheElectionIsReadOnly()
}//end class
