<?php

/**
 * The LoonaangifteFiling schema as the register declares it.
 *
 * OpenRegister executes exactly the transitions the lifecycle block declares
 * and validates writes against the declared property pattern, so a refused
 * jump and a refused tijdvakcode are properties of the declaration.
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
 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Pins the LoonaangifteFiling lifecycle edges and tijdvakcode pattern.
 */
class LoonaangifteFilingDeclarationTest extends TestCase {

	/**
	 * The LoonaangifteFiling schema from hr-objects.json.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$doc = json_decode((string)file_get_contents(dirname(__DIR__, 3).'/lib/Settings/register.d/hr-objects.json'), true);
		$schema = ($doc['components']['schemas']['LoonaangifteFiling'] ?? null);
		$this->assertIsArray($schema, 'hr-objects.json declares no LoonaangifteFiling schema');

		return $schema;
	}//end schema()

	/**
	 * Illegal jump is rejected: no declared transition leads from concept
	 * straight to verzonden, and verzenden itself only leaves bevestigd.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md
	 */
	public function testNoEdgeJumpsFromConceptToVerzonden(): void {
		$lifecycle = $this->schema()['configuration']['x-openregister-lifecycle'];
		$this->assertSame('concept', $lifecycle['initial']);
		$this->assertSame(['bevestigd'], $lifecycle['transitions']['verzenden']['from']);

		$jumps = [];
		foreach ($lifecycle['transitions'] as $action => $transition) {
			if ($transition['to'] === 'verzonden' && in_array('concept', $transition['from'], true) === true) {
				$jumps[] = $action;
			}
		}

		$this->assertSame([], $jumps);
	}//end testNoEdgeJumpsFromConceptToVerzonden()

	/**
	 * Malformed tijdvakcode rejected: the declared pattern refuses "ABC1"
	 * and accepts the official four-digit codes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md
	 */
	public function testTheTijdvakcodePatternRefusesAMalformedCode(): void {
		$pattern = (string)($this->schema()['properties']['tijdvakcode']['pattern'] ?? '');
		$this->assertNotSame('', $pattern, 'tijdvakcode declares no pattern');

		$regex = '/'.str_replace('/', '\/', $pattern).'/';
		$this->assertSame(0, preg_match($regex, 'ABC1'));
		$this->assertSame(1, preg_match($regex, '6060'));
		$this->assertSame(1, preg_match($regex, '7190'));
	}//end testTheTijdvakcodePatternRefusesAMalformedCode()
}//end class
