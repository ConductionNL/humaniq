<?php

/**
 * The SickLeaveCase schema holds administrative facts only, never a diagnosis.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/verzuim-wvp/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Privacy guard on the sickness case schema (AP beleidsregels "De zieke werknemer").
 *
 * @spec openspec/specs/verzuim-wvp/spec.md
 */
class SickLeaveCaseNoDiagnosisTest extends TestCase {

	private const MEDICAL_TERMS = '/diagnos|symptom|klacht|medisch|medical|illness|disease|aandoening|treatment|medicat|ziektebeeld/i';

	/**
	 * Every name, title and description under SickLeaveCase, nested step fields included.
	 *
	 * @param array<string, mixed> $properties The properties map.
	 * @param string               $path       The dotted path so far.
	 *
	 * @return array<string, string> Path of the field to the text it carries.
	 */
	private function labels(array $properties, string $path = ''): array {
		$labels = [];
		foreach ($properties as $name => $definition) {
			$here = $path . $name;
			$labels[$here] = (string)$name;
			foreach (['title', 'description'] as $key) {
				if (isset($definition[$key]) === true && is_string($definition[$key]) === true) {
					$labels[$here . '.' . $key] = $definition[$key];
				}
			}

			$nested = ($definition['properties'] ?? ($definition['items']['properties'] ?? null));
			if (is_array($nested) === true) {
				$labels += $this->labels($nested, $here . '.');
			}
		}

		return $labels;
	}//end labels()

	/**
	 * No property name, title or description denotes diagnosis, illness nature, symptoms or medical findings.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/verzuim-wvp/spec.md#scenario-no-diagnosis-field-exists
	 */
	public function testNoPropertyDenotesADiagnosis(): void {
		$doc = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-verzuim.json'), true);
		$properties = ($doc['components']['schemas']['SickLeaveCase']['properties'] ?? null);
		$this->assertIsArray($properties, 'the SickLeaveCase schema declares no properties');
		$this->assertArrayHasKey('firstSickDay', $properties);

		$labels = $this->labels($properties);
		$this->assertGreaterThan(20, count($labels));
		foreach ($labels as $path => $text) {
			$this->assertSame(0, preg_match(self::MEDICAL_TERMS, $text), $path . ' reads as medical data: ' . $text);
		}
	}//end testNoPropertyDenotesADiagnosis()

	/**
	 * The guard itself catches a medical field name.
	 *
	 * @return void
	 */
	public function testTheGuardRecognisesAMedicalFieldName(): void {
		$labels = $this->labels(['diagnosis' => ['title' => 'Reason'], 'steps' => ['items' => ['properties' => ['symptoms' => []]]]]);

		$hits = array_filter($labels, static fn (string $text): bool => preg_match(self::MEDICAL_TERMS, $text) === 1);
		$this->assertSame(['diagnosis', 'steps.symptoms'], array_keys($hits));
	}//end testTheGuardRecognisesAMedicalFieldName()
}//end class
