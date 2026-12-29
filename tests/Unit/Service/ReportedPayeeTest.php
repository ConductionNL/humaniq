<?php

/**
 * Unit tests for ReportedPayee.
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ReportedPayee;
use PHPUnit\Framework\TestCase;

/**
 * A reported payee is labelled by name when known, by id otherwise.
 */
class ReportedPayeeTest extends TestCase {

	/**
	 * The label is the initials and last name.
	 *
	 * @return void
	 */
	public function testLabelIsInitialsAndLastName(): void {
		$payee = new ReportedPayee('p1', ['initials' => 'J.A.', 'lastName' => 'Jansen']);

		$this->assertSame('J.A. Jansen', $payee->label());
	}//end testLabelIsInitialsAndLastName()

	/**
	 * A payee without a row, or with a blank name, is labelled by its id.
	 *
	 * @return void
	 */
	public function testLabelFallsBackToTheId(): void {
		$this->assertSame('p2', (new ReportedPayee('p2', null))->label());
		$this->assertSame('p3', (new ReportedPayee('p3', ['initials' => ' ', 'lastName' => '']))->label());
	}//end testLabelFallsBackToTheId()

	/**
	 * Only a last name still gives a usable label.
	 *
	 * @return void
	 */
	public function testLabelWithOnlyALastName(): void {
		$this->assertSame('Jansen', (new ReportedPayee('p4', ['lastName' => 'Jansen']))->label());
	}//end testLabelWithOnlyALastName()
}//end class
