<?php

/**
 * HireRun: the state of turning one hired application into an employee.
 *
 * @category Tests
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

use OCA\Humaniq\Service\HireRun;
use PHPUnit\Framework\TestCase;

/**
 * A new hire starts empty and keeps what the hire step writes into it.
 *
 * @spec openspec/specs/hire-to-employee/spec.md#REQ-HTE-001
 */
class HireRunTest extends TestCase {

	/**
	 * A fresh run has no application, person or employee yet.
	 *
	 * @return void
	 */
	public function testStartsEmpty(): void {
		$run = new HireRun();

		self::assertSame('', $run->applicationId);
		self::assertSame([], $run->application);
		self::assertSame([], $run->person);
		self::assertSame('', $run->employeeId);
	}//end testStartsEmpty()

	/**
	 * The application, the confirmed person and the employee stay as written.
	 *
	 * @return void
	 */
	public function testKeepsTheHireItIsGiven(): void {
		$run = new HireRun();
		$run->applicationId = 'app-1';
		$run->application = ['status' => 'hired', 'firstName' => 'Sanne'];
		$run->person = ['firstName' => 'Sanne', 'lastName' => 'de Vries'];
		$run->employeeId = 'emp-9';

		self::assertSame('app-1', $run->applicationId);
		self::assertSame('hired', $run->application['status']);
		self::assertSame(['firstName' => 'Sanne', 'lastName' => 'de Vries'], $run->person);
		self::assertSame('emp-9', $run->employeeId);
	}//end testKeepsTheHireItIsGiven()
}//end class
