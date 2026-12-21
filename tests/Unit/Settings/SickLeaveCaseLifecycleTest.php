<?php

/**
 * Declaration tests for the SickLeaveCase lifecycle and its detail page.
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
 * @spec openspec/specs/verzuim-wvp/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the sick-leave case lifecycle declaration.
 */
class SickLeaveCaseLifecycleTest extends TestCase {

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
	 * The lifecycle transitions of the case.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function edges(): array {
		return $this->load('lib/Settings/register.d/hr-verzuim.json')['components']['schemas']['SickLeaveCase']['configuration']['x-openregister-lifecycle']['transitions'];
	}//end edges()

	/**
	 * A case recovers from gemeld and a recovered case can be reopened, back to gemeld.
	 *
	 * @return void
	 */
	public function testACaseWalksRecoveryAndRelapse(): void {
		$lifecycle = $this->load('lib/Settings/register.d/hr-verzuim.json')['components']['schemas']['SickLeaveCase']['configuration']['x-openregister-lifecycle'];
		$edges     = $lifecycle['transitions'];

		self::assertSame('gemeld', $lifecycle['initial']);
		self::assertSame(['gemeld'], $edges['herstellen']['from']);
		self::assertSame('hersteld', $edges['herstellen']['to']);
		self::assertSame(['hersteld'], $edges['heropenen']['from']);
		self::assertSame('gemeld', $edges['heropenen']['to']);
	}//end testACaseWalksRecoveryAndRelapse()

	/**
	 * The carrying write of herstellen stamps recoveredDate and the one of heropenen clears it, so a relapse keeps one case.
	 *
	 * @return void
	 */
	public function testTheCarryingWritesStampAndClearTheRecoveryDate(): void {
		$schema = $this->load('lib/Settings/register.d/hr-verzuim.json')['components']['schemas']['SickLeaveCase'];
		$edges  = $schema['configuration']['x-openregister-lifecycle']['transitions'];

		self::assertStringContainsString('recoveredDate is stamped on the carrying write', $edges['herstellen']['description']);
		self::assertStringContainsString('recoveredDate is cleared on the carrying write', $edges['heropenen']['description']);
		self::assertStringContainsString('within 4 weeks', $edges['heropenen']['description']);
		self::assertSame('date', $schema['properties']['recoveredDate']['format']);
		self::assertNotContains('recoveredDate', $schema['required']);
	}//end testTheCarryingWritesStampAndClearTheRecoveryDate()

	/**
	 * Heropenen is declared only from hersteld, so it cannot be attempted on a gemeld case.
	 *
	 * @return void
	 */
	public function testHeropenenIsOnlyDeclaredFromHersteld(): void {
		self::assertNotContains('gemeld', $this->edges()['heropenen']['from']);
	}//end testHeropenenIsOnlyDeclaredFromHersteld()

	/**
	 * The detail page offers Herstellen on an open case and Heropenen once recovered.
	 *
	 * @return void
	 */
	public function testTheDetailPageDrivesRecovery(): void {
		$actions = null;
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] === 'SickLeaveCaseDetail') {
				$actions = $page['config']['lifecycleActions']['transitions'];
			}
		}
		self::assertNotNull($actions);

		$edges = $this->edges();
		self::assertSame(array_keys($edges), array_column($actions, 'action'));
		foreach ($actions as $action) {
			self::assertSame($edges[$action['action']]['from'], $action['from']);
			self::assertSame($edges[$action['action']]['to'], $action['to']);
		}
	}//end testTheDetailPageDrivesRecovery()
}//end class
