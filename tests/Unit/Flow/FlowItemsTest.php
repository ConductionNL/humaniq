<?php

/**
 * Unit tests for FlowItems, the item helpers of the flow nodes.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Flow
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
 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Flow;

use OCA\Humaniq\Flow\FlowItems;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FlowItems.
 */
class FlowItemsTest extends TestCase {

	/**
	 * Every item gets the fields in its json, overwriting a field of the same name and keeping the rest.
	 *
	 * @return void
	 */
	public function testEveryItemIsStamped(): void {
		$items = (new FlowItems())->stampEach(
			[['json' => ['a' => 1, 'status' => 'old'], 'binary' => 'x'], (object)['json' => ['b' => 2]], ['other' => true]],
			['status' => 'done', 'count' => 3]
		);

		self::assertSame(
			[
				['json' => ['a' => 1, 'status' => 'done', 'count' => 3], 'binary' => 'x'],
				['json' => ['b' => 2, 'status' => 'done', 'count' => 3]],
				['other' => true, 'json' => ['status' => 'done', 'count' => 3]],
			],
			$items
		);
	}//end testEveryItemIsStamped()

	/**
	 * No incoming items still yields one stamped item, so the flow continues.
	 *
	 * @return void
	 */
	public function testNoItemsYieldsOneStampedItem(): void {
		self::assertSame([['json' => ['status' => 'done']]], (new FlowItems())->stampEach([], ['status' => 'done']));
	}//end testNoItemsYieldsOneStampedItem()

	/**
	 * The ids travel with their count.
	 *
	 * @return void
	 */
	public function testIdsTravelWithTheirCount(): void {
		self::assertSame(['ids' => ['a', 'b'], 'count' => 2], (new FlowItems())->idsAndCount(['a', 'b']));
		self::assertSame(['ids' => [], 'count' => 0], (new FlowItems())->idsAndCount([]));
	}//end testIdsTravelWithTheirCount()
}//end class
