<?php

/**
 * Unit test for AdminSweepNode.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Flow;

use OCA\Humaniq\Flow\AdminSweepNode;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\TestCase;

/**
 * The scope and config rules shared by the sweep nodes only an administrator may use.
 */
class AdminSweepNodeTest extends TestCase {

	/**
	 * A concrete sweep node.
	 *
	 * @return AdminSweepNode
	 */
	private function node(): AdminSweepNode {
		return new class extends AdminSweepNode {
		};
	}//end node()

	/**
	 * Only the admin scope may offer the node.
	 *
	 * @return void
	 */
	public function testTheNodeIsOfferedInTheAdminScopeOnly(): void {
		$node = $this->node();

		$this->assertTrue($node->isAvailableForScope(IManager::SCOPE_ADMIN));
		$this->assertFalse($node->isAvailableForScope(IManager::SCOPE_USER));
		$this->assertFalse($node->isAvailableForScope(IManager::SCOPE_USER + 100));
	}//end testTheNodeIsOfferedInTheAdminScopeOnly()

	/**
	 * A sweep takes no configuration, so any config validates.
	 *
	 * @return void
	 */
	public function testAnyConfigIsAcceptedBecauseASweepHasNone(): void {
		$node = $this->node();

		$node->validateConfig([]);
		$node->validateConfig(['unexpected' => 'value']);

		$this->addToAssertionCount(1);
	}//end testAnyConfigIsAcceptedBecauseASweepHasNone()
}//end class
