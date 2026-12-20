<?php

/**
 * The SickLeaveCase schema carries administrative case facts only, no medical data.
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
 * @spec openspec/specs/verzuim-wvp/spec.md#REQ-VWP-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Enumerates the SickLeaveCase properties in the verzuim fragment.
 */
class SickLeaveCaseNoMedicalDataTest extends TestCase {

	private const MEDICAL_WORDS = '/diagnos|symptom|medic|medisch|illness|ziektebeeld|aandoening|klacht|ailment|condition/i';

	/**
	 * The SickLeaveCase properties.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function properties(): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-verzuim.json');
		self::assertNotFalse($raw);
		$register = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		return $register['components']['schemas']['SickLeaveCase']['properties'];
	}//end properties()

	/**
	 * The administrative set of REQ-VWP-001 is present.
	 *
	 * @return void
	 */
	public function testTheAdministrativeFieldsArePresent(): void {
		$names = array_keys($this->properties());
		$milestones = ['probleemanalyse', 'planVanAanpak', 'uwv42WeekMelding', 'eerstejaarsevaluatie'];
		$expected   = ['employeeId', 'firstSickDay', 'recoveredDate', 'status', 'wachtdag', 'loondoorbetalingPercentage'];
		foreach ($milestones as $milestone) {
			$expected[] = $milestone . 'Due';
			$expected[] = $milestone . 'Done';
		}

		foreach ($expected as $name) {
			self::assertContains($name, $names);
		}
	}//end testTheAdministrativeFieldsArePresent()

	/**
	 * No property name or description denotes a diagnosis, the nature of the illness, symptoms or medical findings.
	 *
	 * @return void
	 */
	public function testNoPropertyDenotesMedicalData(): void {
		foreach ($this->properties() as $name => $property) {
			$text = $name . ' ' . ($property['title'] ?? '') . ' ' . ($property['description'] ?? '');
			self::assertDoesNotMatchRegularExpression(self::MEDICAL_WORDS, $text, $name . ' reads as medical data');
			foreach (($property['items']['properties'] ?? []) as $inner => $item) {
				$innerText = $inner . ' ' . ($item['title'] ?? '') . ' ' . ($item['description'] ?? '');
				self::assertDoesNotMatchRegularExpression(self::MEDICAL_WORDS, $innerText, $name . '.' . $inner . ' reads as medical data');
			}
		}
	}//end testNoPropertyDenotesMedicalData()

	/**
	 * Every string property is constrained (a date, a uuid, an enum) or an account or administration id: no free text.
	 *
	 * @return void
	 */
	public function testNoUnconstrainedFreeTextField(): void {
		foreach ($this->properties() as $name => $property) {
			$leaf = ($property['type'] ?? '') === 'array' ? ($property['items'] ?? []) : $property;
			if (($leaf['type'] ?? '') !== 'string') {
				continue;
			}

			$constrained = isset($leaf['format']) === true || isset($leaf['enum']) === true;
			self::assertTrue($constrained === true || preg_match('/(UserIds?|administrationId)$/', $name) === 1, $name . ' is unconstrained free text');
		}
	}//end testNoUnconstrainedFreeTextField()
}//end class
