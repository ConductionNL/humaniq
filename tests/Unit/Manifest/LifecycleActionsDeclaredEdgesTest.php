<?php

/**
 * Detail-page lifecycle buttons only offer edges the schema declares.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Manifest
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
 * @spec openspec/specs/performance-reviews/spec.md
 * @spec openspec/specs/leave-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Every `lifecycleActions` transition in the effective manifest is a
 * transition of the page schema's `x-openregister-lifecycle`, with the same
 * from-states and to-state, so no page offers a button the register refuses.
 */
class LifecycleActionsDeclaredEdgesTest extends TestCase {

	private const ROOT = __DIR__ . '/../../../';

	/**
	 * The declared transitions per schema, as action => [sorted from, to].
	 *
	 * @return array<string, array<string, array{0: list<string>, 1: string}>>
	 */
	private function schemaEdges(): array {
		$edges = [];
		foreach (glob(self::ROOT . 'lib/Settings/register.d/*.json') as $file) {
			$fragment = json_decode((string)file_get_contents($file), true);
			foreach (($fragment['components']['schemas'] ?? []) as $name => $schema) {
				$lifecycle = ($schema['configuration']['x-openregister-lifecycle'] ?? $schema['x-openregister-lifecycle'] ?? null);
				if (is_array($lifecycle) === false) {
					continue;
				}

				foreach (($lifecycle['transitions'] ?? []) as $action => $edge) {
					$from = (array)$edge['from'];
					sort($from);
					$edges[$name][$action] = [$from, (string)$edge['to']];
				}
			}
		}

		return $edges;

	}//end schemaEdges()

	/**
	 * The lifecycle buttons per detail page, as page id => [schema, action => [sorted from, to]].
	 *
	 * @return array<string, array{0: string, 1: array<string, array{0: list<string>, 1: string}>}>
	 */
	private function pageEdges(): array {
		$manifest = json_decode((string)file_get_contents(self::ROOT . 'src/manifest.effective.json'), true);
		$pages = [];
		foreach ($manifest['pages'] as $page) {
			$actions = ($page['config']['lifecycleActions'] ?? null);
			if (is_array($actions) === false) {
				continue;
			}

			$edges = [];
			foreach ($actions['transitions'] as $transition) {
				$from = (array)$transition['from'];
				sort($from);
				$edges[(string)$transition['action']] = [$from, (string)$transition['to']];
			}

			$pages[(string)$page['id']] = [(string)$page['config']['schema'], $edges];
		}

		return $pages;

	}//end pageEdges()

	/**
	 * No detail page anywhere offers an edge its schema does not declare.
	 *
	 * @return void
	 */
	public function testNoPageOffersAnUndeclaredEdge(): void {
		$declared = $this->schemaEdges();
		$pages = $this->pageEdges();
		$this->assertGreaterThan(20, count($pages), 'the walk must see the detail pages');

		foreach ($pages as $pageId => [$schema, $edges]) {
			$this->assertArrayHasKey($schema, $declared, $pageId . ' offers lifecycle buttons on a schema without a lifecycle');
			foreach ($edges as $action => $edge) {
				$this->assertSame($declared[$schema][$action] ?? null, $edge, $pageId . ' offers ' . $action . ' differently from ' . $schema);
			}
		}

	}//end testNoPageOffersAnUndeclaredEdge()

	/**
	 * The performance review and leave request pages offer exactly their
	 * schema's edges, action for action.
	 *
	 * @return void
	 */
	public function testReviewAndLeavePagesMatchTheirLifecycleExactly(): void {
		$declared = $this->schemaEdges();
		$pages = $this->pageEdges();

		foreach (['PerformanceReviewDetail' => 'PerformanceReview', 'LeaveRequestDetail' => 'LeaveRequest'] as $pageId => $schema) {
			$this->assertSame($schema, $pages[$pageId][0]);
			$expected = $declared[$schema];
			$actual = $pages[$pageId][1];
			ksort($expected);
			ksort($actual);
			$this->assertSame($expected, $actual, $pageId);
		}

	}//end testReviewAndLeavePagesMatchTheirLifecycleExactly()
}//end class
