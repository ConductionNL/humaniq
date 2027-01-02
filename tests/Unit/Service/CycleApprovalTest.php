<?php

/**
 * Tests for CycleApproval, the state of one compensation cycle being approved.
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

use OCA\Humaniq\Service\CycleApproval;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-002
 */
class CycleApprovalTest extends TestCase {

	/**
	 * A fresh approval has no approver, inputs or outcome.
	 *
	 * @return void
	 */
	public function testFreshApprovalIsEmpty(): void {
		$approval = new CycleApproval();

		$this->assertSame('', $approval->callerUid);
		$this->assertSame([], $approval->data);
		$this->assertSame([], $approval->outcome);
	}//end testFreshApprovalIsEmpty()

	/**
	 * The approver, the transition inputs and the outcome are recorded as given.
	 *
	 * @return void
	 */
	public function testValuesAreRecorded(): void {
		$approval            = new CycleApproval();
		$approval->callerUid = 'hr-lead';
		$approval->data      = ['note' => 'ok'];
		$approval->outcome   = ['adjustments' => [['employee' => 'e1', 'percent' => 2.5]]];

		$this->assertSame('hr-lead', $approval->callerUid);
		$this->assertSame(['note' => 'ok'], $approval->data);
		$this->assertSame(2.5, $approval->outcome['adjustments'][0]['percent']);
	}//end testValuesAreRecorded()
}//end class
