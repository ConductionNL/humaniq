<?php

/**
 * Unit tests for ProcessFieldRepairScope: the scope is active only while a
 * repair write runs, and ends when the write throws.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-never-invents-an-approval-req-lvm-h02
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use OCA\Humaniq\Support\ProcessFieldRepairScope;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for ProcessFieldRepairScope.
 */
class ProcessFieldRepairScopeTest extends TestCase {

	/**
	 * Outside a repair the scope is not active.
	 *
	 * @return void
	 */
	public function testTheScopeStartsInactive(): void {
		$this->assertFalse((new ProcessFieldRepairScope())->isActive());
	}//end testTheScopeStartsInactive()

	/**
	 * The scope is active while the write runs, the write's result is returned, and the scope ends after it.
	 *
	 * @return void
	 */
	public function testTheScopeIsActiveOnlyWhileTheWriteRuns(): void {
		$scope  = new ProcessFieldRepairScope();
		$during = null;

		$result = $scope->run(function () use ($scope, &$during): string {
			$during = $scope->isActive();

			return 'written';
		});

		$this->assertTrue($during);
		$this->assertSame('written', $result);
		$this->assertFalse($scope->isActive());
	}//end testTheScopeIsActiveOnlyWhileTheWriteRuns()

	/**
	 * A write that throws still ends the scope, and the exception reaches the caller.
	 *
	 * @return void
	 */
	public function testTheScopeEndsWhenTheWriteThrows(): void {
		$scope = new ProcessFieldRepairScope();

		try {
			$scope->run(static function (): void {
				throw new RuntimeException('the write failed');
			});
			$this->fail('The exception must reach the caller.');
		} catch (RuntimeException $e) {
			$this->assertSame('the write failed', $e->getMessage());
		}

		$this->assertFalse($scope->isActive());
	}//end testTheScopeEndsWhenTheWriteThrows()

}//end class
