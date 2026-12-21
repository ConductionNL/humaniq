<?php

/**
 * Declaration tests for the ReviewCycle schema, lifecycle and detail page.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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
 * @spec openspec/specs/performance-review-cycles/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the review cycle declaration.
 */
class ReviewCycleDeclarationTest extends TestCase {

	/**
	 * Decode a JSON file relative to the app root.
	 *
	 * @param string $relative Path under the app root.
	 *
	 * @return array<string, mixed>
	 */
	private function load(string $relative): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/' . $relative);
		self::assertNotFalse($raw);
		return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
	}//end load()

	/**
	 * The ReviewCycle schema.
	 *
	 * @return array<string, mixed>
	 */
	private function cycle(): array {
		return $this->load('lib/Settings/register.d/hr-performance.json')['components']['schemas']['ReviewCycle'];
	}//end cycle()

	/**
	 * A cycle opens from concept and closes from open; gesloten is terminal.
	 *
	 * @return void
	 */
	public function testACycleWalksOpenAndClose(): void {
		$lifecycle = $this->cycle()['configuration']['x-openregister-lifecycle'];
		$edges     = $lifecycle['transitions'];

		self::assertSame('concept', $lifecycle['initial']);
		self::assertSame(['concept'], $edges['openen']['from']);
		self::assertSame('open', $edges['openen']['to']);
		self::assertSame(['open'], $edges['sluiten']['from']);
		self::assertSame('gesloten', $edges['sluiten']['to']);
		self::assertSame(['gesloten'], $lifecycle['terminal']);
	}//end testACycleWalksOpenAndClose()

	/**
	 * Sluiten is declared only from open, so closing a concept cycle is refused.
	 *
	 * @return void
	 */
	public function testSluitenIsOnlyDeclaredFromOpen(): void {
		self::assertNotContains('concept', $this->cycle()['configuration']['x-openregister-lifecycle']['transitions']['sluiten']['from']);
	}//end testSluitenIsOnlyDeclaredFromOpen()

	/**
	 * A cycle needs a name, a year and a type.
	 *
	 * @return void
	 */
	public function testAnIncompleteCycleIsRejected(): void {
		$required = $this->cycle()['required'];

		foreach (['name', 'year', 'type'] as $field) {
			self::assertContains($field, $required);
		}
	}//end testAnIncompleteCycleIsRejected()

	/**
	 * The cycle pages sit under the existing Personeel group and the detail offers exactly the declared edges.
	 *
	 * @return void
	 */
	public function testTheDetailPageDrivesTheCycleWorkflowFromTheExistingGroup(): void {
		$manifest = $this->load('src/manifest.effective.json');

		$group = null;
		foreach ($manifest['menu'] as $candidate) {
			if (in_array('ReviewCycles', array_column($candidate['children'] ?? [], 'id'), true)) {
				$group = $candidate['id'];
			}
		}
		self::assertSame('EmployeesGroup', $group);

		$edges  = $this->cycle()['configuration']['x-openregister-lifecycle']['transitions'];
		$config = null;
		foreach ($manifest['pages'] as $page) {
			if ($page['id'] === 'ReviewCycleDetail') {
				$config = $page['config'];
			}
		}
		self::assertNotNull($config);

		$actions = $config['lifecycleActions']['transitions'];
		self::assertSame(['openen', 'sluiten'], array_column($actions, 'action'));
		foreach ($actions as $action) {
			self::assertSame($edges[$action['action']]['from'], $action['from']);
			self::assertSame($edges[$action['action']]['to'], $action['to']);
		}

		$lists = [];
		foreach ($config['widgets'] as $widget) {
			if ($widget['type'] === 'object-list') {
				$lists[$widget['content']['schema']] = $widget['content']['filter'];
			}
		}
		self::assertSame(['cycleId' => '@objectId'], $lists['PerformanceReview']);
	}//end testTheDetailPageDrivesTheCycleWorkflowFromTheExistingGroup()
}//end class
