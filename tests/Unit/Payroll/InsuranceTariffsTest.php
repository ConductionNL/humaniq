<?php

/**
 * Tests for InsuranceTariffs, the insurance side of a payroll calculation.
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

use OCA\Humaniq\Payroll\InsuranceTariffs;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
 */
class InsuranceTariffsTest extends TestCase {

	/**
	 * Without the optional arguments the employee is insured and the Zvw levy is the employer's.
	 *
	 * @return void
	 */
	public function testDefaultsInsureTheEmployeeWithEmployerLevy(): void {
		$tariffs = new InsuranceTariffs(awfTariff: 'low', aofTariff: 'laag', whkPercentage: 1.52);

		$this->assertSame('low', $tariffs->awfTariff);
		$this->assertSame('laag', $tariffs->aofTariff);
		$this->assertSame(1.52, $tariffs->whkPercentage);
		$this->assertTrue($tariffs->verzekeringsplichtig);
		$this->assertSame('werkgeversheffing', $tariffs->zvwMode);
	}//end testDefaultsInsureTheEmployeeWithEmployerLevy()

	/**
	 * A DGA and a withheld Zvw contribution are carried as given.
	 *
	 * @return void
	 */
	public function testOverridesAreCarried(): void {
		$tariffs = new InsuranceTariffs(
			awfTariff: 'high',
			aofTariff: 'hoog',
			whkPercentage: 0.0,
			verzekeringsplichtig: false,
			zvwMode: 'inhouding',
		);

		$this->assertFalse($tariffs->verzekeringsplichtig);
		$this->assertSame('inhouding', $tariffs->zvwMode);
		$this->assertSame('high', $tariffs->awfTariff);
	}//end testOverridesAreCarried()

	/**
	 * The tariffs cannot be changed after construction.
	 *
	 * @return void
	 */
	public function testTariffsAreReadonly(): void {
		$tariffs = new InsuranceTariffs(awfTariff: 'low', aofTariff: 'laag', whkPercentage: 1.0);

		$this->expectException(exception: \Error::class);
		$tariffs->awfTariff = 'high';
	}//end testTariffsAreReadonly()
}//end class
