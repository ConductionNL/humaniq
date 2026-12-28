<?php

/**
 * Confirming a CAO pay-scale leaf is a data-only edit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The sector CAOs ship their `payScales` leaf as `verified: false,
 * placeholder: true`, so the pay-scale check passes vacuously on them today.
 * The cao-library promise is that a maintainer who confirms a leaf against
 * the official loontabel only flips that flag in `lib/Standards/cao/<id>.json`
 * and the check enforces the scales on the next audit, with no PHP touched.
 *
 * These tests make exactly that edit, in memory: they load the REAL corpus
 * file, flip the one leaf to `verified: true, placeholder: false`, hand the
 * edited corpus to CaoRegistry's memo (the same array its loader builds from
 * the files), and drive the UNCHANGED RuleEngine + RuleCatalogue + NlCaoChecks.
 * The control in every test is the untouched corpus: the same contract passes.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-001
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards\Checks;

use OCA\Humaniq\Standards\CaoRegistry;
use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Tests that a confirmed corpus leaf is enforced with no code change.
 *
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-003
 */
class NlCaoConfirmedLeafTest extends TestCase {

	private const RULE = 'nl-cao-minimumloon-schaal';

	/**
	 * Fresh catalogue and corpus for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		RuleEngine::reset();
		RuleCatalogue::reset();
		CaoRegistry::reset();

	}//end setUp()

	/**
	 * Leave no edited corpus behind for the next test class.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		RuleEngine::reset();
		RuleCatalogue::reset();
		CaoRegistry::reset();

	}//end tearDown()

	/**
	 * Every corpus file as CaoRegistry loads it, keyed by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function corpus(): array {
		$caos = [];
		foreach (glob(__DIR__ . '/../../../../lib/Standards/cao/*.json') as $file) {
			$decoded = json_decode((string) file_get_contents($file), true);
			if (is_array($decoded) === true && isset($decoded['id']) === true) {
				$caos[(string) $decoded['id']] = $decoded;
			}
		}

		return $caos;

	}//end corpus()

	/**
	 * Confirm one CAO's `payScales` leaf: the maintainer's data-only edit.
	 *
	 * @param string $caoId The CAO whose leaf is confirmed.
	 *
	 * @return void
	 */
	private function confirmPayScales(string $caoId): void {
		$caos = $this->corpus();
		$this->assertArrayHasKey($caoId, $caos, $caoId . ' must exist in the corpus');
		$caos[$caoId]['payScales']['verified'] = true;
		$caos[$caoId]['payScales']['placeholder'] = false;

		$cache = new ReflectionProperty(CaoRegistry::class, 'cache');
		$cache->setValue(null, $caos);

	}//end confirmPayScales()

	/**
	 * The published minimum (cents) of one scale in the corpus file.
	 *
	 * @param string $caoId  The CAO id.
	 * @param string $schaal The scale.
	 *
	 * @return int
	 */
	private function fileMinimumCents(string $caoId, string $schaal): int {
		return (int) $this->corpus()[$caoId]['payScales']['value'][$schaal];

	}//end fileMinimumCents()

	/**
	 * Evaluate one contract on `$caoId` / `$schaal` for an employee paid `$salary` euro a month.
	 *
	 * @param string $caoId  The contract's CAO.
	 * @param string $schaal The contract's scale.
	 * @param float  $salary The employee's grossMonthlySalary (euro).
	 *
	 * @return array<int, \OCA\Humaniq\Standards\Violation>
	 */
	private function evaluate(string $caoId, string $schaal, float $salary): array {
		$contract = ['employeeId' => 'emp-1', 'cao' => $caoId, 'caoSchaal' => $schaal];
		$context = [
			'cao' => [
				'caosById' => CaoRegistry::availableCaos(),
				'employeesById' => ['emp-1' => ['id' => 'emp-1', 'grossMonthlySalary' => $salary]],
				'caoByEmployeeId' => ['emp-1' => $caoId],
			],
		];

		return RuleEngine::evaluate('EmploymentContract', $contract, $context);

	}//end evaluate()

	/**
	 * The pay-scale violation among `$violations`, or null.
	 *
	 * @param array<int, \OCA\Humaniq\Standards\Violation> $violations The violations.
	 *
	 * @return mixed
	 */
	private function scaleViolation(array $violations): mixed {
		foreach ($violations as $violation) {
			if ($violation->ruleId === self::RULE) {
				return $violation;
			}
		}

		return null;

	}//end scaleViolation()

	/**
	 * Data provider: the sector CAOs the specs name, with one scale each.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function sectorScales(): array {
		return [
			'cao-rijk (BBRA loontabel)' => ['cao-rijk', '4'],
			'cao-gemeenten (VNG salary table)' => ['cao-gemeenten', '4'],
			'cao-ziekenhuizen FWG-40' => ['cao-ziekenhuizen', 'FWG-40'],
			'cao-metaal-techniek B' => ['cao-metaal-techniek', 'B'],
		];

	}//end sectorScales()

	/**
	 * A contract paid one euro below its scale is a mandatory violation once
	 * the leaf is confirmed, and passes on the shipped (placeholder) corpus.
	 *
	 * @param string $caoId  The CAO.
	 * @param string $schaal The scale.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-003
	 */
	#[DataProvider('sectorScales')]
	public function testAConfirmedMinimumIsEnforcedWithNoCodeChange(string $caoId, string $schaal): void {
		$belowEuro = ($this->fileMinimumCents($caoId, $schaal) / 100) - 1.0;

		$this->assertNull(
			$this->scaleViolation($this->evaluate($caoId, $schaal, $belowEuro)),
			'control: the shipped placeholder leaf must not raise a violation'
		);

		$this->confirmPayScales($caoId);

		$violation = $this->scaleViolation($this->evaluate($caoId, $schaal, $belowEuro));
		$this->assertNotNull($violation, 'a confirmed minimum must be enforced on the next audit run');
		$this->assertSame('mandatory', $violation->severity);

		$this->assertNull(
			$this->scaleViolation($this->evaluate($caoId, $schaal, $belowEuro + 1.0)),
			'a contract paid exactly the confirmed minimum passes'
		);

	}//end testAConfirmedMinimumIsEnforcedWithNoCodeChange()

	/**
	 * `cao` resolves to its ruleset and `caoSchaal` selects that scale, not a
	 * neighbour: a salary between FWG-35 and FWG-40 fails on FWG-40 only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-001
	 */
	public function testTheContractScaleSelectsItsOwnMinimum(): void {
		$cao = CaoRegistry::get('cao-ziekenhuizen');
		$this->assertNotNull($cao, 'cao-ziekenhuizen must resolve through CaoRegistry::get()');
		$this->assertSame('cao-ziekenhuizen', $cao['id']);
		$this->assertArrayHasKey('FWG-40', $cao['payScales']['value']);

		$this->confirmPayScales('cao-ziekenhuizen');
		$this->assertSame(
			$this->fileMinimumCents('cao-ziekenhuizen', 'FWG-40'),
			CaoRegistry::minMaandloonCents('cao-ziekenhuizen', 'FWG-40')
		);

		$between = (($this->fileMinimumCents('cao-ziekenhuizen', 'FWG-35') + $this->fileMinimumCents('cao-ziekenhuizen', 'FWG-40')) / 2) / 100;

		$this->assertNotNull($this->scaleViolation($this->evaluate('cao-ziekenhuizen', 'FWG-40', $between)));
		$this->assertNull($this->scaleViolation($this->evaluate('cao-ziekenhuizen', 'FWG-35', $between)));

	}//end testTheContractScaleSelectsItsOwnMinimum()

}//end class
