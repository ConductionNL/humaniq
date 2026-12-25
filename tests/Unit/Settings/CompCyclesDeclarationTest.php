<?php

/**
 * Declaration tests for salary bands, review cycles and compensation adjustments.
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
 * @spec openspec/specs/comp-cycles/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the compensation register declaration.
 */
class CompCyclesDeclarationTest extends TestCase {

	/**
	 * A schema from the compensation fragment.
	 *
	 * @param string $name Schema name.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(string $name): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-comp.json');
		return json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['components']['schemas'][$name];
	}//end schema()

	/**
	 * The adjustment lifecycle edges.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function edges(): array {
		return $this->schema('CompAdjustment')['configuration']['x-openregister-lifecycle']['transitions'];
	}//end edges()

	/**
	 * The band range is integer cents, with no market benchmark field.
	 *
	 * @return void
	 */
	public function testABandCarriesAnOrderedRangeInIntegerCents(): void {
		$properties = $this->schema('SalaryBand')['properties'];

		foreach (['minSalary', 'referenceSalary', 'maxSalary'] as $field) {
			self::assertSame('integer', $properties[$field]['type'], $field . ' is integer cents');
		}
		self::assertStringContainsString('in cents', $properties['minSalary']['description']);
		self::assertStringContainsString('SHOULD sit between minSalary and maxSalary', $properties['referenceSalary']['description']);
		foreach (array_keys($properties) as $name) {
			self::assertDoesNotMatchRegularExpression('/benchmark|market/i', (string) $name);
		}
	}//end testABandCarriesAnOrderedRangeInIntegerCents()

	/**
	 * A band can name a CAO and a scale, both optional.
	 *
	 * @return void
	 */
	public function testABandMayReferenceACaoScale(): void {
		$band = $this->schema('SalaryBand');

		self::assertTrue($band['properties']['cao']['nullable']);
		self::assertTrue($band['properties']['caoSchaal']['nullable']);
		self::assertNotContains('cao', $band['required']);
		self::assertNotContains('caoSchaal', $band['required']);
	}//end testABandMayReferenceACaoScale()

	/**
	 * An adjustment belongs to a cycle by reference, and the cycle's own lifecycle is independent of the adjustment's.
	 *
	 * @return void
	 */
	public function testACycleGroupsAdjustmentsWithoutBeingDrivenByThem(): void {
		$adjustment = $this->schema('CompAdjustment');
		$cycle      = $this->schema('CompReviewCycle')['configuration']['x-openregister-lifecycle'];

		self::assertSame('CompReviewCycle', $adjustment['properties']['cycleId']['$ref']);
		self::assertContains('cycleId', $adjustment['required']);
		self::assertSame('open', $cycle['initial']);
		self::assertSame(['sluiten'], array_keys($cycle['transitions']));
	}//end testACycleGroupsAdjustmentsWithoutBeingDrivenByThem()

	/**
	 * A proposal walks draft, proposed, approved, effective, and effective is terminal.
	 *
	 * @return void
	 */
	public function testAProposalAdvancesThroughTheReviewRoundStates(): void {
		$lifecycle = $this->schema('CompAdjustment')['configuration']['x-openregister-lifecycle'];
		$edges     = $lifecycle['transitions'];

		self::assertSame('draft', $lifecycle['initial']);
		$state = 'draft';
		foreach (['propose' => 'proposed', 'approve' => 'approved', 'effectuate' => 'effective'] as $action => $to) {
			self::assertContains($state, $edges[$action]['from'], $action . ' must leave ' . $state);
			self::assertSame($to, $edges[$action]['to']);
			$state = $to;
		}
		self::assertContains('effective', $lifecycle['terminal']);
		foreach ($edges as $edge) {
			self::assertNotContains('effective', $edge['from']);
		}
	}//end testAProposalAdvancesThroughTheReviewRoundStates()

	/**
	 * A rejected proposal returns to draft, from where it can be proposed again.
	 *
	 * @return void
	 */
	public function testARejectedProposalReturnsToDraft(): void {
		$edges = $this->edges();

		self::assertSame(['proposed'], $edges['reject']['from']);
		self::assertSame('draft', $edges['reject']['to']);
		self::assertContains('draft', $edges['propose']['from']);
	}//end testARejectedProposalReturnsToDraft()
}//end class
