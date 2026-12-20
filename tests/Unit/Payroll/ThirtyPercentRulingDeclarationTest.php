<?php

/**
 * Declaration and engine checks for the 30%-ruling that no other test pins.
 *
 * The flat-rate table group, the six ruling fields on Employee, the net-pay
 * rise against the same gross without the ruling, and the exemption being
 * declared in the pack rather than in PHP (30-procent-regeling).
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll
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
 * @spec openspec/specs/30-procent-regeling/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use DateTimeImmutable;
use OCA\Humaniq\Payroll\CalculationInput;
use OCA\Humaniq\Payroll\CalculationLevies;
use OCA\Humaniq\Payroll\CalculationWage;
use OCA\Humaniq\Payroll\InsuranceTariffs;
use OCA\Humaniq\Payroll\PackValidator;
use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Payroll\TaxTables;
use OCA\Humaniq\Payroll\WageTaxElection;
use OCA\Humaniq\Standards\Checks\NlThirtyPercentRulingChecks;
use OCA\Humaniq\Standards\RuleEngine;
use PHPUnit\Framework\TestCase;

/**
 * The 30%-ruling's table, schema, pack and net-pay guarantees.
 *
 * @spec openspec/specs/30-procent-regeling/spec.md
 */
class ThirtyPercentRulingDeclarationTest extends TestCase {

	private const ROOT = __DIR__ . '/../../../lib/';

	/**
	 * Decode one shipped JSON file.
	 *
	 * @param string $relative Path under lib/.
	 *
	 * @return array<string, mixed>
	 */
	private function json(string $relative): array {
		$data = json_decode((string)file_get_contents(self::ROOT . $relative), true);
		$this->assertIsArray($data, $relative . ' must parse');

		return $data;

	}//end json()

	/**
	 * The 2026 group holds one flat percentage and no stepped (fase) rates.
	 *
	 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-001
	 *
	 * @return void
	 */
	public function testTheTableHoldsOneFlatRateAndNoSteps(): void {
		$group = $this->json('Standards/tables/nl-2026.json')['parameters']['dertigProcentRegeling'];

		$this->assertSame(
			['aftoppingsgrens', 'maxDurationMonths', 'percent', 'salarisnormAlgemeen', 'salarisnormMasterOnder30'],
			(function (array $keys): array {
				sort($keys);
				return $keys;
			})(array_keys($group))
		);
		$this->assertSame(30, $group['percent']['value'], 'percent is one flat scalar, not a schedule');
		foreach (array_keys($group) as $key) {
			$this->assertDoesNotMatchRegularExpression('/fase|step|stap/i', (string)$key);
		}

		$encoded = (string)json_encode($group);
		$this->assertDoesNotMatchRegularExpression('/"fase\d/i', $encoded);

	}//end testTheTableHoldsOneFlatRateAndNoSteps()

	/**
	 * Employee declares the six ruling fields, and a 2024-03-01 start with a
	 * 2029-02-28 end is a full 60-month term the term check accepts.
	 *
	 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-002
	 *
	 * @return void
	 */
	public function testEmployeeCarriesTheFullRulingLifecycleMarker(): void {
		$properties = $this->json('Settings/register.d/hr-objects.json')['components']['schemas']['Employee']['properties'];

		$expected = [
			'thirtyPercentRulingGranted' => 'boolean',
			'thirtyPercentRulingRate' => 'number',
			'thirtyPercentCappedAtWntNorm' => 'boolean',
			'thirtyPercentRulingStartDate' => 'string',
			'thirtyPercentRulingEndDate' => 'string',
			'thirtyPercentRulingReducedNormApplies' => 'boolean',
		];
		foreach ($expected as $field => $type) {
			$this->assertArrayHasKey($field, $properties);
			$this->assertSame($type, $properties[$field]['type'], $field);
			$this->assertNotSame('', trim((string)($properties[$field]['title'] ?? '')), $field . ' needs a title');
			$this->assertNotSame('', trim((string)($properties[$field]['description'] ?? '')), $field . ' needs a description');
		}

		$this->assertSame('date', $properties['thirtyPercentRulingStartDate']['format']);
		$this->assertSame('date', $properties['thirtyPercentRulingEndDate']['format']);
		$this->assertFalse($properties['thirtyPercentRulingReducedNormApplies']['default']);

		$start = new DateTimeImmutable('2024-03-01');
		$end = new DateTimeImmutable('2029-02-28');
		$this->assertSame($end->format('Y-m-d'), $start->modify('+60 months')->modify('-1 day')->format('Y-m-d'));

		RuleEngine::reset();
		$check = NlThirtyPercentRulingChecks::legacyChecks()['Employee']['nl-30-regeling-looptijd-5jaar'];
		$this->assertTrue(
			$check(
				[
					'thirtyPercentRulingGranted' => true,
					'thirtyPercentRulingRate' => 30.0,
					'thirtyPercentRulingStartDate' => '2024-03-01',
					'thirtyPercentRulingEndDate' => '2029-02-28',
					'thirtyPercentRulingReducedNormApplies' => false,
				]
			)
		);
		RuleEngine::reset();

	}//end testEmployeeCarriesTheFullRulingLifecycleMarker()

	/**
	 * The €3.800,00 employee: net pay rises from €3.081,17 to €3.548,83 with
	 * the ruling, and the rise equals the drop in loonheffing exactly.
	 *
	 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-003
	 *
	 * @return void
	 */
	public function testNetPayRisesByExactlyTheLoonheffingDrop(): void {
		$tables = TaxTables::load('nl-2026');
		$without = (new PayrollCalculator())->calculate($this->anchor(0.0), $tables);
		$with = (new PayrollCalculator())->calculate($this->anchor(30.0), $tables);

		$this->assertSame(308117, $without->nettoPayCents);
		$this->assertSame(354883, $with->nettoPayCents);
		$this->assertSame(71883, $without->loonheffingCents);
		$this->assertSame(25117, $with->loonheffingCents);
		$this->assertSame(46766, $with->nettoPayCents - $without->nettoPayCents);
		$this->assertSame(
			$without->loonheffingCents - $with->loonheffingCents,
			$with->nettoPayCents - $without->nettoPayCents
		);

	}//end testNetPayRisesByExactlyTheLoonheffingDrop()

	/**
	 * The exemption is a declared pack binding: no phpStep anywhere in the
	 * pack, and its DSL version is the one the interpreter speaks.
	 *
	 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-003
	 *
	 * @return void
	 */
	public function testThePackComputesTheExemptionAsDataOnly(): void {
		$pack = $this->json('Standards/packs/nl-2026.pack.json');

		$this->assertSame(PackValidator::DSL_VERSION, $pack['dslVersion']);
		foreach ($pack['steps'] as $step) {
			$this->assertNotSame('phpStep', $step['op'] ?? null, (string)$step['id']);
		}

		$bindings = array_column($pack['bindings'], null, 'id');
		$this->assertArrayHasKey('thirtyPercentExemption', $bindings);
		$this->assertSame('cappedRate', $bindings['thirtyPercentExemption']['using']['op']);
		$this->assertSame('@input.thirtyPercentRulingRate', $bindings['thirtyPercentExemption']['using']['rate']);
		$this->assertStringContainsString(
			'dertigProcentRegeling.aftoppingsgrens',
			$bindings['thirtyPercentExemption']['using']['cap']
		);

	}//end testThePackComputesTheExemptionAsDataOnly()

	/**
	 * The design.md D4 anchor input with a given ruling rate.
	 *
	 * @param float $rate The applied ruling percentage.
	 *
	 * @return CalculationInput
	 */
	private function anchor(float $rate): CalculationInput {
		return new CalculationInput(
			wage: new CalculationWage(
				grossMonthlySalaryCents: 380000,
				dateOfBirth: '1990-04-12',
				period: '2026-02'
			),
			levies: new CalculationLevies(
				wageTax: new WageTaxElection(
					taxTableColor: 'wit',
					loonheffingskortingToegepast: true,
					thirtyPercentRulingRate: $rate
				),
				insurance: new InsuranceTariffs(
					awfTariff: 'low',
					aofTariff: 'laag',
					whkPercentage: 1.52
				)
			)
		);

	}//end anchor()
}//end class
