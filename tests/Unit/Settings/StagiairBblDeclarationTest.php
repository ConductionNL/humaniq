<?php

/**
 * Declaration tests for the Stagiair record and the bbl contract type.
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
 * @spec openspec/specs/stagiair-bbl-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the Stagiair schema, the bbl type description and the menu entry.
 */
class StagiairBblDeclarationTest extends TestCase {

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
	 * The Stagiair schema.
	 *
	 * @return array<string, mixed>
	 */
	private function stagiair(): array {
		return $this->load('lib/Settings/register.d/hr-stagiair.json')['components']['schemas']['Stagiair'];
	}//end stagiair()

	/**
	 * A stagiair needs an institution, a course, a level and a start date, and starts as aangemeld.
	 *
	 * @return void
	 */
	public function testAStagiairValidatesAndDefaultsToAangemeld(): void {
		$stagiair = $this->stagiair();

		self::assertSame(['onderwijsinstelling', 'opleiding', 'niveau', 'startDate'], $stagiair['required']);
		self::assertContains('hbo', $stagiair['properties']['niveau']['enum']);
		self::assertSame('aangemeld', $stagiair['properties']['status']['default']);
		self::assertNotContains('endDate', $stagiair['required']);
	}//end testAStagiairValidatesAndDefaultsToAangemeld()

	/**
	 * No other schema references Stagiair, and the payroll calculator never reads it.
	 *
	 * @return void
	 */
	public function testAStagiairIsInvisibleToThePayrollEngine(): void {
		foreach (glob(dirname(__DIR__, 3) . '/lib/Settings/register.d/*.json') ?: [] as $file) {
			if (basename($file) === 'hr-stagiair.json') {
				continue;
			}
			$schemas = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['components']['schemas'] ?? [];
			self::assertStringNotContainsString('"$ref":"Stagiair"', (string) json_encode($schemas), basename($file) . ' references Stagiair');
		}

		$calculator = (string) file_get_contents(dirname(__DIR__, 3) . '/lib/Payroll/PayrollCalculator.php');
		self::assertStringContainsString('class PayrollCalculator', $calculator);
		self::assertStringNotContainsString('Stagiair', $calculator);
	}//end testAStagiairIsInvisibleToThePayrollEngine()

	/**
	 * Bbl is a contract type next to the others, and the calculator has no type-specific bbl branch.
	 *
	 * @return void
	 */
	public function testABblContractIsAnOrdinaryTypeWithNoSpecialBranch(): void {
		$type = $this->load('lib/Settings/register.d/hr-objects.json')['components']['schemas']['EmploymentContract']['properties']['type'];

		foreach (['permanent', 'temporary', 'agency', 'minijob', 'bbl'] as $value) {
			self::assertContains($value, $type['enum']);
		}

		$calculator = (string) file_get_contents(dirname(__DIR__, 3) . '/lib/Payroll/PayrollCalculator.php');
		self::assertStringNotContainsString("'bbl'", $calculator);
		self::assertStringNotContainsString('"bbl"', $calculator);
	}//end testABblContractIsAnOrdinaryTypeWithNoSpecialBranch()

	/**
	 * The bbl description cites the Handboek Loonheffingen and says the learner is an ordinary employee.
	 *
	 * @return void
	 */
	public function testTheBblTreatmentIsCitedAsOrdinaryEmployment(): void {
		$type = $this->load('lib/Settings/register.d/hr-objects.json')['components']['schemas']['EmploymentContract']['properties']['type'];

		self::assertStringContainsString('Handboek Loonheffingen', $type['x-notes']);
		self::assertStringContainsString('loonheffingplichtig as an ordinary werknemer', $type['x-notes']);
	}//end testTheBblTreatmentIsCitedAsOrdinaryEmployment()

	/**
	 * No stagevergoeding ceiling rule exists in the labour corpus.
	 *
	 * @return void
	 */
	public function testNoFabricatedStagevergoedingCeilingExists(): void {
		$corpus = (string) file_get_contents(dirname(__DIR__, 3) . '/lib/Standards/rules/labour.json');

		self::assertStringContainsString('"rules"', $corpus);
		self::assertStringNotContainsString('stagevergoeding', $corpus);
	}//end testNoFabricatedStagevergoedingCeilingExists()

	/**
	 * The placement agreement is a plain manual toggle: a boolean defaulting to false, with no signing call in the Stagiair code.
	 *
	 * @return void
	 */
	public function testThePlacementAgreementIsAPlainManualToggle(): void {
		$field = $this->stagiair()['properties']['bpvOvereenkomstOndertekend'];
		self::assertSame('boolean', $field['type']);
		self::assertFalse($field['default']);

		$checks = (string) file_get_contents(dirname(__DIR__, 3) . '/lib/Standards/Checks/NlStagiairChecks.php');
		self::assertStringContainsString('Stagiair', $checks);
		foreach (['SigningService', 'createRequest', 'docudesk'] as $needle) {
			self::assertStringNotContainsStringIgnoringCase($needle, $checks);
		}
	}//end testThePlacementAgreementIsAPlainManualToggle()

	/**
	 * Stagiairs sits under the Medewerkers group.
	 *
	 * @return void
	 */
	public function testStagiairsIsReachableUnderMedewerkers(): void {
		$menu = $this->load('src/manifest.effective.json')['menu'];

		$children = null;
		foreach ($menu as $group) {
			if ($group['id'] === 'EmployeesGroup') {
				$children = array_column($group['children'], 'id');
			}
		}
		self::assertNotNull($children);
		self::assertContains('Stagiairs', $children);
		self::assertContains('EmploymentContracts', $children);
	}//end testStagiairsIsReachableUnderMedewerkers()
}//end class
