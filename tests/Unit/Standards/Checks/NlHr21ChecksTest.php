<?php

/**
 * Unit tests for the NL HR21 checks (schaal consistency, retired function).
 *
 * Pins the legacy predicates and the derive callbacks of the decision tables:
 * a verified mapping that differs from the contract's scale violates, every
 * unverified, unresolvable or empty case stays vacuous, and a live contract on
 * a retired function violates while an ended or future one does not.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Standards\Checks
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
 * @spec openspec/specs/functiehuis-hr21/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards\Checks;

use OCA\Humaniq\Standards\Checks\NlHr21Checks;
use PHPUnit\Framework\TestCase;

/**
 * Tests for NlHr21Checks.
 *
 * @spec openspec/specs/functiehuis-hr21/spec.md
 */
class NlHr21ChecksTest extends TestCase {

	/**
	 * Build a context holding one normfunctie under the id "nf".
	 *
	 * @param array<string, mixed> $normfunctie The normfunctie row.
	 *
	 * @return array<string, mixed>
	 */
	private function context(array $normfunctie): array {
		return ['hr21' => ['normfunctiesById' => ['nf' => $normfunctie]]];

	}//end context()

	/**
	 * The legacy predicate with the given rule id.
	 *
	 * @param string $ruleId The rule id.
	 *
	 * @return callable
	 */
	private function legacy(string $ruleId): callable {
		return NlHr21Checks::legacyChecks()['EmploymentContract'][$ruleId];

	}//end legacy()

	/**
	 * The derive callback of the table with the given rule id.
	 *
	 * @param string $ruleId The rule id.
	 *
	 * @return callable
	 */
	private function derive(string $ruleId): callable {
		return NlHr21Checks::tables()['EmploymentContract'][$ruleId]['derive'];

	}//end derive()

	/**
	 * @return void
	 */
	public function testBothRulesAreRegisteredOnEmploymentContract(): void {
		$this->assertSame([], NlHr21Checks::checks());
		$this->assertSame(
			['nl-hr21-schaal-consistentie', 'nl-hr21-vervallen-functie'],
			array_keys(NlHr21Checks::legacyChecks()['EmploymentContract'])
		);
		$this->assertSame(
			['nl-hr21-schaal-consistentie', 'nl-hr21-vervallen-functie'],
			array_keys(NlHr21Checks::tables()['EmploymentContract'])
		);

	}//end testBothRulesAreRegisteredOnEmploymentContract()

	/**
	 * @return void
	 */
	public function testSchaalViolatesOnlyWhenVerifiedMappingDiffers(): void {
		$check = $this->legacy('nl-hr21-schaal-consistentie');
		$context = $this->context(['caoSchaalVerified' => true, 'caoSchaal' => '10']);

		$this->assertFalse($check(['normfunctieId' => 'nf', 'caoSchaal' => '9'], $context));
		$this->assertTrue($check(['normfunctieId' => 'nf', 'caoSchaal' => ' 10 '], $context));

	}//end testSchaalViolatesOnlyWhenVerifiedMappingDiffers()

	/**
	 * @return void
	 */
	public function testSchaalIsVacuousWhenNothingIsDecidable(): void {
		$check = $this->legacy('nl-hr21-schaal-consistentie');
		$contract = ['normfunctieId' => 'nf', 'caoSchaal' => '9'];

		$this->assertTrue($check(['caoSchaal' => '9'], $this->context(['caoSchaalVerified' => true, 'caoSchaal' => '10'])), 'no normfunctie assigned');
		$this->assertTrue($check(['normfunctieId' => 'other', 'caoSchaal' => '9'], $this->context(['caoSchaalVerified' => true, 'caoSchaal' => '10'])), 'unresolvable normfunctie');
		$this->assertTrue($check($contract, $this->context(['caoSchaalVerified' => false, 'caoSchaal' => '10'])), 'unverified mapping');
		$this->assertTrue($check($contract, $this->context(['caoSchaalVerified' => true, 'caoSchaal' => ' '])), 'empty mapped scale');

	}//end testSchaalIsVacuousWhenNothingIsDecidable()

	/**
	 * @return void
	 */
	public function testSchaalDeriveFeedsTheTable(): void {
		$derive = $this->derive('nl-hr21-schaal-consistentie');
		$context = $this->context(['caoSchaalVerified' => true, 'caoSchaal' => '10']);

		$this->assertSame(
			['verifiedMapping' => true, 'schaalMatches' => false],
			$derive(['normfunctieId' => 'nf', 'caoSchaal' => '9'], $context)
		);
		$this->assertSame(
			['verifiedMapping' => true, 'schaalMatches' => true],
			$derive(['normfunctieId' => 'nf', 'caoSchaal' => '10'], $context)
		);
		$this->assertSame(
			['verifiedMapping' => false, 'schaalMatches' => false],
			$derive(['normfunctieId' => 'nf', 'caoSchaal' => '9'], $this->context(['caoSchaalVerified' => false, 'caoSchaal' => '10']))
		);
		$this->assertNull($derive(['caoSchaal' => '9'], $context));
		$this->assertNull($derive(['normfunctieId' => 'missing'], $context));

	}//end testSchaalDeriveFeedsTheTable()

	/**
	 * @return void
	 */
	public function testRetiredFunctionViolatesOnlyForALiveContract(): void {
		$check = $this->legacy('nl-hr21-vervallen-functie');
		$retired = $this->context(['status' => 'vervallen']);
		$yesterday = date('Y-m-d', strtotime('-1 day'));
		$tomorrow = date('Y-m-d', strtotime('+1 day'));

		$this->assertFalse($check(['normfunctieId' => 'nf'], $retired), 'open-ended contract is live');
		$this->assertFalse($check(['normfunctieId' => 'nf', 'startDate' => $yesterday . 'T09:00:00Z', 'endDate' => $tomorrow], $retired));
		$this->assertTrue($check(['normfunctieId' => 'nf', 'endDate' => $yesterday], $retired), 'ended contract');
		$this->assertTrue($check(['normfunctieId' => 'nf', 'startDate' => $tomorrow], $retired), 'future contract');

	}//end testRetiredFunctionViolatesOnlyForALiveContract()

	/**
	 * @return void
	 */
	public function testRetiredFunctionIsVacuousForActiveOrUnknownFunctions(): void {
		$check = $this->legacy('nl-hr21-vervallen-functie');

		$this->assertTrue($check(['normfunctieId' => 'nf'], $this->context(['status' => 'actief'])));
		$this->assertTrue($check(['normfunctieId' => 'unknown'], $this->context(['status' => 'vervallen'])));
		$this->assertTrue($check([], $this->context(['status' => 'vervallen'])));

	}//end testRetiredFunctionIsVacuousForActiveOrUnknownFunctions()

	/**
	 * @return void
	 */
	public function testRetiredFunctionDeriveReportsRetiredAndLive(): void {
		$derive = $this->derive('nl-hr21-vervallen-functie');
		$context = $this->context(['status' => 'vervallen']);
		$yesterday = date('Y-m-d', strtotime('-1 day'));

		$this->assertSame(
			['functionRetired' => true, 'contractLive' => true],
			$derive(['normfunctieId' => 'nf'], $context)
		);
		$this->assertSame(
			['functionRetired' => true, 'contractLive' => false],
			$derive(['normfunctieId' => 'nf', 'endDate' => $yesterday], $context)
		);
		$this->assertSame(
			['functionRetired' => false, 'contractLive' => true],
			$derive(['normfunctieId' => 'nf'], $this->context(['status' => 'actief']))
		);
		$this->assertSame(
			['functionRetired' => false, 'contractLive' => true],
			$derive([], $context)
		);

	}//end testRetiredFunctionDeriveReportsRetiredAndLive()

	/**
	 * @return void
	 */
	public function testTablesAreSatisfiedByDefaultWithOneViolatingRule(): void {
		foreach (NlHr21Checks::tables()['EmploymentContract'] as $rule) {
			$rules = $rule['table']['rules'];
			$last = end($rules);
			$this->assertSame('satisfied', $last['id']);
			$this->assertSame([false], $rules[0]['outputEntries']);
			$this->assertSame('FIRST', $rule['table']['hitPolicy']);
		}

	}//end testTablesAreSatisfiedByDefaultWithOneViolatingRule()

	/**
	 * @return void
	 */
	public function testSeedObjectsListFiveUnverifiedNormfunctiesExceptOne(): void {
		$seed = NlHr21Checks::seedObjects()['Normfunctie'];

		$this->assertCount(5, $seed);
		$verified = array_values(array_filter($seed, static fn (array $row): bool => $row['caoSchaalVerified'] === true));
		$this->assertCount(1, $verified);
		$this->assertSame('HR21-002', $verified[0]['functiecode']);
		foreach ($seed as $row) {
			$this->assertSame('hr21', $row['bron']);
			$this->assertSame('actief', $row['status']);
		}

		$this->assertSame([], NlHr21Checks::seedSpec());

	}//end testSeedObjectsListFiveUnverifiedNormfunctiesExceptOne()
}//end class
