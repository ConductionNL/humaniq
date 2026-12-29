<?php

/**
 * Unit tests for the onbelaste-kilometervergoeding check (NlTravelExpenseChecks).
 *
 * Drives the nl-reiskosten-onbelast-tarief predicate through the REAL
 * RuleEngine + RuleCatalogue corpus (not the raw closure) so the test also
 * proves the corpus rule exists, is machine-checkable, and is reachable --
 * i.e. NOT an orphaned capability (mileage-rules REQ-MILE-002 / REQ-MILE-003):
 * an over-rate mileage Expense raises a mandatory violation, an at-or-under
 * rate claim passes, and every out-of-scope shape (non-travel category,
 * missing/invalid travelType, absent or non-positive distanceKm, non-numeric
 * amount) is vacuously satisfied.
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
 * @spec openspec/specs/mileage-rules/spec.md#requirement-the-rule-corpus-shall-carry-the-onbelast-per-km-rate-as-versioned-data-req-mile-002
 * @spec openspec/specs/mileage-rules/spec.md#requirement-a-check-provider-shall-flag-a-per-km-reimbursement-above-the-onbelast-rate-req-mile-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards\Checks;

use OCA\Humaniq\Standards\Checks\NlTravelExpenseChecks;
use OCA\Humaniq\Standards\TableCheckRegistry;
use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use PHPUnit\Framework\TestCase;

/**
 * Tests for NlTravelExpenseChecks, driven through the real RuleEngine.
 *
 * @spec openspec/specs/mileage-rules/spec.md#requirement-a-check-provider-shall-flag-a-per-km-reimbursement-above-the-onbelast-rate-req-mile-003
 */
class NlTravelExpenseChecksTest extends TestCase {

	private const RULE_ID = 'nl-reiskosten-onbelast-tarief';


	/**
	 * The rule as the engine runs it (the table path), with the context
	 * optional as it was for the object-local closure.
	 *
	 * @return callable
	 */
	private static function tablePredicate(): callable {
		$predicate = TableCheckRegistry::checks([NlTravelExpenseChecks::class])['Expense'][self::RULE_ID];

		return static fn (array $o, array $c = []): bool => $predicate($o, $c);

	}//end tablePredicate()
	/**
	 * Reset every statically-memoised layer so each test loads the real
	 * catalogue/corpus fresh.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		RuleEngine::reset();
		RuleCatalogue::reset();

	}//end setUp()

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		RuleEngine::reset();
		RuleCatalogue::reset();

	}//end tearDown()

	/**
	 * The check's verdict for every shape of expense, around the rate.
	 *
	 * @return void
	 */
	public function testTheVerdictForEveryShapeOfExpense(): void {
		$check = self::tablePredicate();
		$trip = ['category' => 'travel', 'travelType' => 'business', 'distanceKm' => 100, 'amount' => 23];
		$cases = [
			'at-rate' => $trip,
			'over-rate' => array_merge($trip, ['amount' => 23.5]),
			'commute-over' => array_merge($trip, ['travelType' => 'commute', 'amount' => '40']),
			'other-category' => array_merge($trip, ['category' => 'meal', 'amount' => 999]),
			'private-trip' => array_merge($trip, ['travelType' => 'private', 'amount' => 999]),
			'no-type' => array_merge($trip, ['travelType' => null, 'amount' => 999]),
			'zero-distance' => array_merge($trip, ['distanceKm' => 0, 'amount' => 999]),
			'text-distance' => array_merge($trip, ['distanceKm' => 'ver', 'amount' => 999]),
			'no-amount' => array_merge($trip, ['amount' => null]),
			'taxable-part' => array_merge($trip, ['amount' => 40, 'taxableAmount' => 17]),
			'taxable-short' => array_merge($trip, ['amount' => 40, 'taxableAmount' => '16.5']),
			'taxable-zero' => array_merge($trip, ['amount' => 40, 'taxableAmount' => 0]),
			'taxable-text' => array_merge($trip, ['amount' => 40, 'taxableAmount' => 'x']),
			'taxable-negative' => array_merge($trip, ['amount' => 20, 'taxableAmount' => -5]),
			'empty' => [],
		];
		$got = [];
		foreach ($cases as $name => $expense) {
			$got[$name] = $check($expense);
		}

		$this->assertSame(
			[
				'at-rate' => true,
				'over-rate' => false,
				'commute-over' => false,
				'other-category' => true,
				'private-trip' => true,
				'no-type' => true,
				'zero-distance' => true,
				'text-distance' => true,
				'no-amount' => true,
				'taxable-part' => true,
				'taxable-short' => false,
				'taxable-zero' => false,
				'taxable-text' => false,
				'taxable-negative' => true,
				'empty' => true,
			],
			$got
		);
	}//end testTheVerdictForEveryShapeOfExpense()

	/**
	 * Whether the evaluated violations contain a given rule id.
	 *
	 * @param array<int, \OCA\Humaniq\Standards\Violation> $violations The violations.
	 * @param string $ruleId The rule id to look for.
	 *
	 * @return bool
	 */
	private function hasViolation(array $violations, string $ruleId): bool {
		foreach ($violations as $violation) {
			if ($violation->ruleId === $ruleId) {
				return true;
			}
		}

		return false;
	}//end hasViolation()

	/**
	 * The single violation for a given rule id, or null.
	 *
	 * @param array<int, \OCA\Humaniq\Standards\Violation> $violations The violations.
	 * @param string $ruleId The rule id.
	 *
	 * @return \OCA\Humaniq\Standards\Violation|null
	 */
	private function violationFor(array $violations, string $ruleId): mixed {
		foreach ($violations as $violation) {
			if ($violation->ruleId === $ruleId) {
				return $violation;
			}
		}

		return null;
	}//end violationFor()

	/**
	 * The rule is registered against Expense AND wired to the corpus -- i.e.
	 * reachable through RuleEngine::providers()'s auto-discovery glob, not an
	 * orphaned predicate (REQ-MILE-003 "New provider needs no RuleEngine
	 * registration").
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#requirement-a-check-provider-shall-flag-a-per-km-reimbursement-above-the-onbelast-rate-req-mile-003
	 */
	public function testRuleIsReachableFromTheEngine(): void {
		$this->assertArrayHasKey(self::RULE_ID, (NlTravelExpenseChecks::tables()['Expense'] ?? []));
		$this->assertContains(self::RULE_ID, RuleEngine::checkedRuleIds());
		$this->assertContains('Expense', RuleEngine::supportedTypes());

	}//end testRuleIsReachableFromTheEngine()

	/**
	 * The rate is real, machine-checkable catalogue data, not a hardcoded
	 * literal in the predicate (REQ-MILE-002 "The rate is read from the
	 * catalogue, not hardcoded").
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#requirement-the-rule-corpus-shall-carry-the-onbelast-per-km-rate-as-versioned-data-req-mile-002
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#scenario-the-rate-is-read-from-the-corpus
	 */
	public function testRateIsVersionedCatalogueData(): void {
		$rule = null;
		foreach (RuleCatalogue::all() as $candidate) {
			if (($candidate['id'] ?? '') === self::RULE_ID) {
				$rule = $candidate;
				break;
			}
		}

		$this->assertNotNull($rule, 'nl-reiskosten-onbelast-tarief must exist in the corpus.');
		$this->assertTrue($rule['machineCheckable']);
		$this->assertSame('mandatory', $rule['severity']);
		$this->assertSame(0.23, $rule['parameters']['rateEurPerKm']);
		$this->assertContains(self::RULE_ID, array_column(RuleCatalogue::machineCheckable(), 'id'));

	}//end testRateIsVersionedCatalogueData()

	/**
	 * REQ-MILE-003 "Over-rate mileage claim violates": EUR 0,30/km on a
	 * business mileage claim raises a mandatory violation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#requirement-a-check-provider-shall-flag-a-per-km-reimbursement-above-the-onbelast-rate-req-mile-003
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#scenario-an-over-rate-mileage-claim-is-flagged
	 */
	public function testOverRateMileageClaimViolates(): void {
		$expense = [
			'category' => 'travel',
			'travelType' => 'business',
			'distanceKm' => 100,
			'amount' => 30.00,
		];
		$violations = RuleEngine::evaluate('Expense', $expense, ['jurisdiction' => 'NL']);

		$violation = $this->violationFor($violations, self::RULE_ID);
		$this->assertNotNull($violation, 'A per-km reimbursement above the onbelast rate must raise nl-reiskosten-onbelast-tarief.');
		$this->assertSame('mandatory', $violation->severity);

	}//end testOverRateMileageClaimViolates()

	/**
	 * expenses-travel-calculation: an employer may pay above the tax-free
	 * rate when the excess is recorded as taxable. The claim humaniq computed
	 * at 0,30/km carries a taxable part of 7,00 and passes; a taxable part that
	 * does not cover the excess still violates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/expenses-travel-calculation/spec.md#REQ-TRV-001
	 */
	public function testAnOverRateClaimWhoseExcessIsTaxedPasses(): void {
		$expense = [
			'category' => 'travel',
			'travelType' => 'business',
			'distanceKm' => 100,
			'amount' => 30.00,
			'taxFreeAmount' => 23.00,
			'taxableAmount' => 7.00,
		];
		$this->assertFalse($this->hasViolation(RuleEngine::evaluate('Expense', $expense, ['jurisdiction' => 'NL']), self::RULE_ID));

		$expense['taxableAmount'] = 2.00;
		$this->assertTrue($this->hasViolation(RuleEngine::evaluate('Expense', $expense, ['jurisdiction' => 'NL']), self::RULE_ID));

	}//end testAnOverRateClaimWhoseExcessIsTaxedPasses()

	/**
	 * REQ-MILE-003 "At-or-under-rate mileage claim passes": the same claim at
	 * EUR 0,23/km (exactly the onbelast rate) raises no violation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#requirement-a-check-provider-shall-flag-a-per-km-reimbursement-above-the-onbelast-rate-req-mile-003
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#scenario-an-at-rate-mileage-claim-passes
	 */
	public function testAtRateMileageClaimPasses(): void {
		$expense = [
			'category' => 'travel',
			'travelType' => 'business',
			'distanceKm' => 100,
			'amount' => 23.00,
		];
		$violations = RuleEngine::evaluate('Expense', $expense, ['jurisdiction' => 'NL']);

		$this->assertFalse($this->hasViolation($violations, self::RULE_ID));

	}//end testAtRateMileageClaimPasses()

	/**
	 * A commute (woon-werkverkeer) claim under the rate also passes -- both
	 * travelType values are in scope of the same rate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#requirement-a-check-provider-shall-flag-a-per-km-reimbursement-above-the-onbelast-rate-req-mile-003
	 */
	public function testUnderRateCommuteClaimPasses(): void {
		$expense = [
			'category' => 'travel',
			'travelType' => 'commute',
			'distanceKm' => 200,
			'amount' => 20.00,
		];
		$violations = RuleEngine::evaluate('Expense', $expense, ['jurisdiction' => 'NL']);

		$this->assertFalse($this->hasViolation($violations, self::RULE_ID));

	}//end testUnderRateCommuteClaimPasses()

	/**
	 * REQ-MILE-003 "Non-mileage Expense is vacuously out of scope": a
	 * category meals expense with no travelType/distanceKm is never flagged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#requirement-a-check-provider-shall-flag-a-per-km-reimbursement-above-the-onbelast-rate-req-mile-003
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#scenario-a-claim-that-is-not-mileage-is-out-of-scope
	 */
	public function testNonTravelCategoryIsVacuous(): void {
		$expense = ['category' => 'meals', 'amount' => 500.00];
		$violations = RuleEngine::evaluate('Expense', $expense, ['jurisdiction' => 'NL']);

		$this->assertFalse($this->hasViolation($violations, self::RULE_ID));

	}//end testNonTravelCategoryIsVacuous()

	/**
	 * A travel-category claim with no travelType is vacuous (not every
	 * travel expense is a per-km mileage claim, e.g. train/hotel).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#requirement-a-check-provider-shall-flag-a-per-km-reimbursement-above-the-onbelast-rate-req-mile-003
	 */
	public function testMissingTravelTypeIsVacuous(): void {
		$expense = ['category' => 'travel', 'amount' => 999.00];
		$violations = RuleEngine::evaluate('Expense', $expense, ['jurisdiction' => 'NL']);

		$this->assertFalse($this->hasViolation($violations, self::RULE_ID));

	}//end testMissingTravelTypeIsVacuous()

	/**
	 * An invalid (not business/commute) travelType is vacuous, same as
	 * missing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#requirement-a-check-provider-shall-flag-a-per-km-reimbursement-above-the-onbelast-rate-req-mile-003
	 */
	public function testInvalidTravelTypeIsVacuous(): void {
		$expense = [
			'category' => 'travel',
			'travelType' => 'holiday',
			'distanceKm' => 100,
			'amount' => 999.00,
		];
		$violations = RuleEngine::evaluate('Expense', $expense, ['jurisdiction' => 'NL']);

		$this->assertFalse($this->hasViolation($violations, self::RULE_ID));

	}//end testInvalidTravelTypeIsVacuous()

	/**
	 * Absent or non-positive (zero/negative) distanceKm is vacuous -- a
	 * division by zero must never be attempted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#requirement-a-check-provider-shall-flag-a-per-km-reimbursement-above-the-onbelast-rate-req-mile-003
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#scenario-a-claim-that-is-not-mileage-is-out-of-scope
	 */
	public function testAbsentOrNonPositiveDistanceKmIsVacuous(): void {
		$missing = ['category' => 'travel', 'travelType' => 'business', 'amount' => 999.00];
		$zero = ['category' => 'travel', 'travelType' => 'business', 'distanceKm' => 0, 'amount' => 999.00];
		$negative = ['category' => 'travel', 'travelType' => 'business', 'distanceKm' => -5, 'amount' => 999.00];

		$this->assertFalse($this->hasViolation(RuleEngine::evaluate('Expense', $missing, ['jurisdiction' => 'NL']), self::RULE_ID));
		$this->assertFalse($this->hasViolation(RuleEngine::evaluate('Expense', $zero, ['jurisdiction' => 'NL']), self::RULE_ID));
		$this->assertFalse($this->hasViolation(RuleEngine::evaluate('Expense', $negative, ['jurisdiction' => 'NL']), self::RULE_ID));

	}//end testAbsentOrNonPositiveDistanceKmIsVacuous()

	/**
	 * A non-numeric amount is vacuous -- never a fatal type error.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#requirement-a-check-provider-shall-flag-a-per-km-reimbursement-above-the-onbelast-rate-req-mile-003
	 */
	public function testNonNumericAmountIsVacuous(): void {
		$expense = [
			'category' => 'travel',
			'travelType' => 'business',
			'distanceKm' => 100,
			'amount' => null,
		];
		$violations = RuleEngine::evaluate('Expense', $expense, ['jurisdiction' => 'NL']);

		$this->assertFalse($this->hasViolation($violations, self::RULE_ID));

	}//end testNonNumericAmountIsVacuous()

	/**
	 * The predicate's own signature is `fn(array $o, array $context): bool`
	 * per the CheckProvider contract -- it tolerates an empty/missing
	 * $context (the same calling convention RuleEngine::evaluate() uses) and
	 * never throws, which is what lets a genuinely unreadable catalogue entry
	 * (rule id missing from the corpus, or a non-array/non-numeric
	 * `parameters.rateEurPerKm`) degrade to vacuous rather than a fatal error
	 * -- `rateEurPerKm()`'s own `is_array()`/`is_numeric()` guards return null
	 * for exactly that case, and `onbelastTariefSatisfied()` treats a null
	 * rate as vacuous, mirroring NlWageTaxFilingChecks::tijdvakcodeParameters().
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mileage-rules/spec.md#requirement-a-check-provider-shall-flag-a-per-km-reimbursement-above-the-onbelast-rate-req-mile-003
	 */
	public function testPredicateContractToleratesMissingContext(): void {
		$checks = self::tablePredicate();
		$expense = [
			'category' => 'travel',
			'travelType' => 'business',
			'distanceKm' => 100,
			'amount' => 30.00,
		];

		$this->assertIsBool($checks($expense, []));
		$this->assertFalse($checks($expense, []), 'EUR 0,30/km still violates when $context is empty -- the predicate does not depend on context.');

	}//end testPredicateContractToleratesMissingContext()
	/**
	 * The rate is read from the corpus on every call: taxFreeRatePerKm()
	 * returns it, and a corpus that raises it to EUR 0,30/km clears a claim
	 * the shipped EUR 0,23/km flags.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/expenses-travel-calculation/spec.md#REQ-TRV-001
	 */
	public function testTheRateIsReadFromTheCorpusOnEveryCall(): void {
		$check = self::tablePredicate();
		$claim = ['category' => 'travel', 'travelType' => 'business', 'distanceKm' => 100, 'amount' => 30];

		$this->assertSame(0.23, NlTravelExpenseChecks::taxFreeRatePerKm());
		$this->assertFalse($check($claim));

		CatalogueOverride::rewrite(
			self::RULE_ID,
			static function (array $rule): array {
				$rule['parameters']['rateEurPerKm'] = '0.30';
				return $rule;
			}
		);
		$this->assertSame(0.30, NlTravelExpenseChecks::taxFreeRatePerKm());
		$this->assertTrue($check($claim));
		$this->assertFalse($check(array_merge($claim, ['amount' => 31])));

	}//end testTheRateIsReadFromTheCorpusOnEveryCall()

	/**
	 * Without a readable corpus rate (rule missing, parameters not an object,
	 * or a non-numeric rate) there is no rate to hold a claim to: the rate is
	 * null and even a far over-rate claim passes vacuously.
	 *
	 * @return void
	 */
	public function testAnUnreadableCorpusRateMakesTheCheckVacuous(): void {
		$check = self::tablePredicate();
		$overRate = ['category' => 'travel', 'travelType' => 'commute', 'distanceKm' => 10, 'amount' => 50];
		$shapes = [
			'missing' => null,
			'no-parameters' => static fn (array $rule): array => array_merge($rule, ['parameters' => null]),
			'text-rate' => static fn (array $rule): array => array_merge($rule, ['parameters' => ['rateEurPerKm' => 'zie besluit']]),
		];

		foreach ($shapes as $shape => $rewrite) {
			if ($rewrite === null) {
				CatalogueOverride::without(self::RULE_ID);
			} else {
				CatalogueOverride::rewrite(self::RULE_ID, $rewrite);
			}

			$this->assertNull(NlTravelExpenseChecks::taxFreeRatePerKm(), $shape);
			$this->assertTrue($check($overRate), $shape);
		}

	}//end testAnUnreadableCorpusRateMakesTheCheckVacuous()

}//end class
