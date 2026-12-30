<?php

/**
 * ChangePlacement unit tests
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
 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ChangePlacement;
use PHPUnit\Framework\TestCase;

/**
 * A change placement starts blank and each one keeps its own values.
 *
 * @covers \OCA\Humaniq\Service\ChangePlacement
 */
class ChangePlacementTest extends TestCase {

	/**
	 * A new placement has no request, requester, employee, changes or role.
	 *
	 * @return void
	 */
	public function testANewPlacementIsBlank(): void {
		$placement = new ChangePlacement();

		$this->assertSame([], $placement->request);
		$this->assertSame('', $placement->uid);
		$this->assertNull($placement->employee);
		$this->assertSame([], $placement->changes);
		$this->assertSame('', $placement->role);
	}//end testANewPlacementIsBlank()

	/**
	 * What is set on a placement is read back, and two placements do not share state.
	 *
	 * @return void
	 */
	public function testEachPlacementKeepsItsOwnValues(): void {
		$placed = new ChangePlacement();
		$placed->request  = ['status' => 'pending'];
		$placed->uid      = 'alice';
		$placed->employee = ['id' => 'emp-1'];
		$placed->changes  = ['iban' => 'NL00BANK0123456789'];
		$placed->role     = 'hr-admin';

		$other = new ChangePlacement();

		$this->assertSame(['status' => 'pending'], $placed->request);
		$this->assertSame('alice', $placed->uid);
		$this->assertSame(['id' => 'emp-1'], $placed->employee);
		$this->assertSame(['iban' => 'NL00BANK0123456789'], $placed->changes);
		$this->assertSame('hr-admin', $placed->role);
		$this->assertSame([], $other->request);
		$this->assertNull($other->employee);
		$this->assertSame([], $other->changes);
	}//end testEachPlacementKeepsItsOwnValues()
}//end class
