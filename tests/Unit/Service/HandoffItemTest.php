<?php

/**
 * HandoffItem unit tests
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
 * @spec openspec/specs/payroll-external-bureau-handoff/spec.md#REQ-PXB-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HandoffItem;
use PHPUnit\Framework\TestCase;

/**
 * A handoff item starts blank, never sent, and each one keeps its own values.
 *
 * @covers \OCA\Humaniq\Service\HandoffItem
 */
class HandoffItemTest extends TestCase {

	/**
	 * A new item has no kind, row, employee, period or key, and was never sent.
	 *
	 * @return void
	 */
	public function testANewItemIsBlankAndNeverSent(): void {
		$item = new HandoffItem();

		$this->assertSame('', $item->kind);
		$this->assertSame([], $item->row);
		$this->assertSame('', $item->employeeId);
		$this->assertSame('', $item->period);
		$this->assertSame('', $item->key);
		$this->assertNull($item->before);
	}//end testANewItemIsBlankAndNeverSent()

	/**
	 * What is set on an item is read back, and two items do not share state.
	 *
	 * @return void
	 */
	public function testEachItemKeepsItsOwnValues(): void {
		$sent = new HandoffItem();
		$sent->kind       = 'hours';
		$sent->row        = ['hours' => 8];
		$sent->employeeId = 'emp-1';
		$sent->period     = '2026-11';
		$sent->key        = 'hours:emp-1:2026-11';
		$sent->before     = ['hours' => 7];

		$other = new HandoffItem();

		$this->assertSame('hours', $sent->kind);
		$this->assertSame(['hours' => 8], $sent->row);
		$this->assertSame('emp-1', $sent->employeeId);
		$this->assertSame('2026-11', $sent->period);
		$this->assertSame('hours:emp-1:2026-11', $sent->key);
		$this->assertSame(['hours' => 7], $sent->before);
		$this->assertSame([], $other->row);
		$this->assertNull($other->before);
	}//end testEachItemKeepsItsOwnValues()
}//end class
