<?php

/**
 * Declaration tests for the PensionFiling schema and its lifecycle.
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
 * @spec openspec/specs/pension-filing-upa-mvp/spec.md#REQ-PFU-001
 * @spec openspec/specs/pension-filing-upa-mvp/spec.md#REQ-PFU-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Lifecycle\PensionMessageGuard;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the PensionFiling register and manifest declarations.
 */
class PensionFilingDeclarationTest extends TestCase {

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
	 * The PensionFiling schema.
	 *
	 * @return array<string, mixed>
	 */
	private function filing(): array {
		return $this->load('lib/Settings/register.d/hr-pension.json')['components']['schemas']['PensionFiling'];
	}//end filing()

	/**
	 * The lifecycle transitions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function edges(): array {
		return $this->filing()['configuration']['x-openregister-lifecycle']['transitions'];
	}//end edges()

	/**
	 * Four fields make a filing, and status and response default to concept and geen.
	 *
	 * @return void
	 */
	public function testACompleteFilingNeedsFourFieldsAndDefaultsItsStatus(): void {
		$filing = $this->filing();

		foreach (['payrollRunId', 'period', 'fund', 'deadline'] as $field) {
			self::assertContains($field, $filing['required']);
		}
		self::assertSame('concept', $filing['properties']['status']['default']);
		self::assertSame('geen', $filing['properties']['responseStatus']['default']);
		self::assertSame('date', $filing['properties']['deadline']['format']);
	}//end testACompleteFilingNeedsFourFieldsAndDefaultsItsStatus()

	/**
	 * The fund is a closed enum, so an unknown fund fails schema validation.
	 *
	 * @return void
	 */
	public function testTheFundIsAClosedEnum(): void {
		$fund = $this->filing()['properties']['fund'];

		self::assertContains('abp', $fund['enum']);
		self::assertNotContains('not-a-fund', $fund['enum']);
	}//end testTheFundIsAClosedEnum()

	/**
	 * Controleren, bevestigen and verzenden walk concept to verzonden.
	 *
	 * @return void
	 */
	public function testTheHappyPathReachesVerzonden(): void {
		$edges = $this->edges();
		$state = 'concept';

		foreach (['controleren' => 'gecontroleerd', 'bevestigen' => 'bevestigd', 'verzenden' => 'verzonden'] as $action => $to) {
			self::assertContains($state, $edges[$action]['from'], $action . ' must leave ' . $state);
			self::assertSame($to, $edges[$action]['to']);
			$state = $to;
		}
		self::assertSame('verzonden', $state);
		self::assertStringContainsString('submittedDate and verzondenDoor are stamped', $edges['verzenden']['description']);
	}//end testTheHappyPathReachesVerzonden()

	/**
	 * No edge jumps from concept to verzonden.
	 *
	 * @return void
	 */
	public function testThereIsNoJumpFromConceptToVerzonden(): void {
		foreach ($this->edges() as $action => $edge) {
			if ($edge['to'] === 'verzonden') {
				self::assertNotContains('concept', $edge['from'], $action . ' must not leave concept');
			}
		}
	}//end testThereIsNoJumpFromConceptToVerzonden()

	/**
	 * A sent filing returns to concept only through corrigeren.
	 *
	 * @return void
	 */
	public function testASentFilingIsReopenedOnlyThroughCorrigeren(): void {
		$edges = $this->edges();

		self::assertSame(['verzonden'], $edges['corrigeren']['from']);
		self::assertSame('concept', $edges['corrigeren']['to']);
		self::assertNotContains('verzonden', $edges['heropenen']['from']);
	}//end testASentFilingIsReopenedOnlyThroughCorrigeren()

	/**
	 * Controleren is guarded by the pension message guard, which exists.
	 *
	 * @return void
	 */
	public function testControlerenIsGuarded(): void {
		self::assertSame(PensionMessageGuard::class, $this->edges()['controleren']['requires']);
		self::assertTrue(class_exists(PensionMessageGuard::class));
	}//end testControlerenIsGuarded()

	/**
	 * PensionFilingDetail offers exactly the declared lifecycle edges, so Bevestigen follows Controleren.
	 *
	 * @return void
	 */
	public function testTheDetailPageOffersTheDeclaredEdges(): void {
		$actions = null;
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] === 'PensionFilingDetail') {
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
	}//end testTheDetailPageOffersTheDeclaredEdges()
}//end class
