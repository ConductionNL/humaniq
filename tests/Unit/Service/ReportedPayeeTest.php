<?php

/**
 * ReportedPayee unit tests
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
 * The name a payee is reported under.
 */
class ReportedPayeeTest extends TestCase {

	/**
	 * A payee with a record is reported by initials and last name.
	 *
	 * @return void
	 */
	public function testAPayeeIsNamedByInitialsAndLastName(): void {
		$payee = new ReportedPayee(payeeId: 'emp-1', row: ['initials' => 'S.', 'lastName' => 'Visser']);

		self::assertSame(expected: 'S. Visser', actual: $payee->label());
	}//end testAPayeeIsNamedByInitialsAndLastName()

	/**
	 * Half a name is trimmed, not padded.
	 *
	 * @return void
	 */
	public function testHalfANameIsTrimmed(): void {
		self::assertSame(expected: 'Visser', actual: (new ReportedPayee(payeeId: 'emp-1', row: ['lastName' => 'Visser']))->label());
		self::assertSame(expected: 'S.', actual: (new ReportedPayee(payeeId: 'emp-1', row: ['initials' => 'S.']))->label());
	}//end testHalfANameIsTrimmed()

	/**
	 * A payee without a record or a name is reported by its id.
	 *
	 * @return void
	 */
	public function testWithoutANameThePayeeIdIsUsed(): void {
		self::assertSame(expected: 'emp-1', actual: (new ReportedPayee(payeeId: 'emp-1', row: null))->label());
		self::assertSame(expected: 'emp-2', actual: (new ReportedPayee(payeeId: 'emp-2', row: ['initials' => ' ', 'lastName' => '']))->label());
	}//end testWithoutANameThePayeeIdIsUsed()

}//end class
