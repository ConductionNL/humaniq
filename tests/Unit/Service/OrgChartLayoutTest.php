<?php

/**
 * Unit tests for OrgChartLayout.
 *
 * A cycle in the unit tree places each unit once and draws no edge back.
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
 * @spec openspec/specs/org-chart-view/spec.md#REQ-OCV-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\OrgChartLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Cycles.
 */
#[CoversClass(\OCA\Humaniq\Service\OrgChartLayout::class)]
class OrgChartLayoutTest extends TestCase {

	/**
	 * Two units that name each other as child are each placed once, with
	 * one edge; placing a unit again answers null.
	 *
	 * @return void
	 */
	public function testACycleIsPlacedOnce(): void {
		$layout = new OrgChartLayout();
		$layout->units = [
			'dir' => ['name' => 'Directie'],
			'bz' => ['name' => 'Burgerzaken', 'parentUnitId' => 'dir'],
		];
		$layout->children = ['dir' => ['bz'], 'bz' => ['dir']];

		$root = $layout->node('dir', 0);

		$this->assertSame('Directie', $root['label']);
		$this->assertSame(['bz'], array_column($root['children'], 'id'));
		$this->assertSame([], $root['children'][0]['children']);
		$this->assertSame([['source' => 'dir', 'target' => 'bz']], $layout->edges);
		$this->assertSame(['bz', 'dir'], array_column($layout->nodes, 'id'));
		$this->assertSame(2, $layout->depth);
		$this->assertNull($layout->node('bz', 0));
	}//end testACycleIsPlacedOnce()
}//end class
