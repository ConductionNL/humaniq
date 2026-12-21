<?php

/**
 * Declaration tests for the Roster, Shift and RosterAssignment schemas.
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
 * @spec openspec/specs/rostering/spec.md#REQ-ROST-001
 * @spec openspec/specs/rostering/spec.md#REQ-ROST-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the rostering register and manifest declarations.
 */
class RosterDeclarationTest extends TestCase {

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
	 * The shift supplies the times once: an assignment references it by id and carries no shift definition.
	 *
	 * @return void
	 */
	public function testAShiftIsDefinedOnceAndAssignmentsReferenceIt(): void {
		$schemas = $this->load('lib/Settings/register.d/hr-roster.json')['components']['schemas'];

		foreach (['name', 'startTime', 'endTime'] as $field) {
			self::assertContains($field, $schemas['Shift']['required']);
		}
		self::assertArrayHasKey('breakMinutes', $schemas['Shift']['properties']);
		self::assertContains('shiftId', $schemas['RosterAssignment']['required']);
		foreach (['name', 'startTime', 'endTime', 'breakMinutes'] as $field) {
			self::assertArrayNotHasKey($field, $schemas['RosterAssignment']['properties'], 'shift data is not duplicated on the assignment');
		}
	}//end testAShiftIsDefinedOnceAndAssignmentsReferenceIt()

	/**
	 * The competence set lives on the shift only, so an assignment inherits it through shiftId.
	 *
	 * @return void
	 */
	public function testTheRequiredCompetencesTravelWithTheShiftAndAreNotRestatedOnAssignments(): void {
		$schemas = $this->load('lib/Settings/register.d/hr-roster.json')['components']['schemas'];

		self::assertSame('array', $schemas['Shift']['properties']['requiredCompetences']['type']);
		self::assertArrayNotHasKey('requiredCompetences', $schemas['RosterAssignment']['properties'], 'an assignment inherits the shift competences');
		self::assertContains('shiftId', $schemas['RosterAssignment']['required']);
	}//end testTheRequiredCompetencesTravelWithTheShiftAndAreNotRestatedOnAssignments()

	/**
	 * RosterDetail offers exactly the two edges the Roster lifecycle defines.
	 *
	 * @return void
	 */
	public function testRosterDetailOffersOnlyTheModelledTransitions(): void {
		$schemas = $this->load('lib/Settings/register.d/hr-roster.json')['components']['schemas'];
		$edges   = $schemas['Roster']['configuration']['x-openregister-lifecycle']['transitions'];
		self::assertSame(['publiceren', 'intrekken'], array_keys($edges));

		$config = null;
		foreach ($this->load('src/manifest.d/hr-roster.json')['pages'] as $page) {
			if ($page['id'] === 'RosterDetail') {
				$config = $page['config'];
			}
		}
		self::assertNotNull($config);

		$actions = $config['lifecycleActions']['transitions'];
		self::assertSame(['publiceren', 'intrekken'], array_column($actions, 'action'));
		foreach ($actions as $action) {
			self::assertSame($edges[$action['action']]['from'], $action['from']);
			self::assertSame($edges[$action['action']]['to'], $action['to']);
		}
	}//end testRosterDetailOffersOnlyTheModelledTransitions()

	/**
	 * The README states the delivered MVP scope and the deeper-WFM non-goal that goes through openconnector.
	 *
	 * @return void
	 */
	public function testTheReadmeStatesTheMvpScopeAndTheWfmNonGoal(): void {
		$readme  = (string) file_get_contents(dirname(__DIR__, 3) . '/README.md');
		$section = substr($readme, (int) strpos($readme, '## Rostering (MVP)'));
		$section = substr($section, 0, (int) strpos($section, "\n## ", 5));

		foreach (['Define shifts', 'Assign employees per period', 'Publish a roster', 'Check against the Arbeidstijdenwet'] as $delivered) {
			self::assertStringContainsString($delivered, $section);
		}

		self::assertStringContainsString('**Non-goals', $section);
		self::assertStringContainsString('integrated via **openconnector**', $section);
	}//end testTheReadmeStatesTheMvpScopeAndTheWfmNonGoal()
}//end class
