<?php

/**
 * The Expense schema as the register declares it for the mileage rule.
 *
 * Both scenarios read the register fragment: the two mileage fields are
 * optional, and the lifecycle carries no mileage check, so a claim above the
 * onbelast rate still moves through it.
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
 * @spec openspec/specs/mileage-rules/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the declared Expense mileage fields and lifecycle.
 *
 * @spec openspec/specs/mileage-rules/spec.md
 */
class ExpenseMileageDeclarationTest extends TestCase {

	/**
	 * The Expense schema from the register fragment.
	 *
	 * @return array<string, mixed>
	 */
	private function expense(): array {
		$doc = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-expense.json'), true);
		$schema = ($doc['components']['schemas']['Expense'] ?? null);
		$this->assertIsArray($schema, 'the fragment declares no Expense schema');

		return $schema;
	}//end expense()

	/**
	 * The mileage fields are nullable, typed and never required.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#scenario-the-mileage-fields-are-optional
	 */
	public function testTheMileageFieldsAreOptional(): void {
		$schema = $this->expense();
		$travelType = $schema['properties']['travelType'];
		$distance = $schema['properties']['distanceKm'];

		$this->assertSame('string', $travelType['type']);
		$this->assertTrue($travelType['nullable']);
		$this->assertSame(['business', 'commute'], $travelType['enum']);
		$this->assertSame('number', $distance['type']);
		$this->assertTrue($distance['nullable']);
		$this->assertSame(0, $distance['minimum']);
		$this->assertNotContains('travelType', $schema['required']);
		$this->assertNotContains('distanceKm', $schema['required']);
	}//end testTheMileageFieldsAreOptional()

	/**
	 * The four claim transitions are declared and none is gated by the mileage rule.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#scenario-an-over-rate-claim-still-moves-through-its-lifecycle
	 */
	public function testAnOverRateClaimStillMovesThroughItsLifecycle(): void {
		$lifecycle = $this->expense()['configuration']['x-openregister-lifecycle'];
		$transitions = $lifecycle['transitions'];

		$this->assertSame('submitted', $transitions['submit']['to']);
		$this->assertSame(['submitted'], $transitions['approve']['from']);
		$this->assertSame('approved', $transitions['approve']['to']);
		$this->assertSame('rejected', $transitions['reject']['to']);
		$this->assertSame(['approved'], $transitions['reimburse']['from']);
		$this->assertSame('reimbursed', $transitions['reimburse']['to']);
		$this->assertSame(['reimbursed'], $lifecycle['terminal']);
		foreach ($transitions as $name => $transition) {
			$this->assertStringNotContainsString('nl-reiskosten', json_encode($transition), $name . ' must not check the mileage rule');
			$this->assertStringNotContainsString('Travel', (string)($transition['requires'] ?? ''), $name . ' must not require a travel check');
		}
	}//end testAnOverRateClaimStillMovesThroughItsLifecycle()
}//end class
