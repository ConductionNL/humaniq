<?php

/**
 * NL Reiskosten (Mileage) Check Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Executable check for the Dutch onbelaste kilometervergoeding rule of the
 * payroll corpus (lib/Standards/rules/payroll.json), mapped onto the Expense
 * object type: a mileage claim (category travel, travelType business or
 * commute, a positive distanceKm) reimbursed at more than the corpus's
 * rateEurPerKm per kilometer is flagged (nl-reiskosten-onbelast-tarief). The
 * rate is read from RuleCatalogue::all() at evaluation time, never hardcoded
 * here (mileage-rules design.md D1) -- an annual re-issue (or a same-year
 * correction, e.g. the Belastingdienst's real EUR 0,23 to EUR 0,25 mid-2026
 * change) is a one-number JSON edit, no code change. Every other combination
 * -- wrong category, missing/invalid travelType, absent or non-positive
 * distanceKm, non-numeric amount, or an unreadable catalogue parameter -- is
 * vacuously satisfied, never a false violation, mirroring the
 * nl-cao-minimumloon-schaal precedent (NlCaoChecks).
 *
 * This is an audit-time compliance signal only (occ humaniq:rules:audit /
 * RuleAuditService); it does not guard any Expense lifecycle transition
 * (mileage-rules REQ-MILE-004) and does not compute or gross up the
 * loonheffing on the bovenmatige (excess) vergoeding -- named as a follow-up
 * in design.md.
 *
 * Converted to the table-backed check form (rules-onto-or-decision-tables,
 * next conversion wave): the onbelaste-kilometervergoeding rule is declared as an OpenRegister decision table via
 * the ProvidesTables capability. The derivations stay here; the shared
 * Dmn\DecisionTableEvaluator decides. The closure predicate remains
 * available as legacyChecks() -- the parity oracle, NOT registered in the
 * engine -- until staged retirement (REQ-RULE-009).
 *
 * @category Standards
 * @package  OCA\Humaniq\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/mileage-rules/specs/mileage-rules/spec.md#REQ-MILE-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use OCA\Humaniq\Standards\RuleCatalogue;
use Override;

/**
 * Dutch onbelaste-kilometervergoeding executable check for Expense.
 *
 * @spec openspec/changes/mileage-rules/specs/mileage-rules/spec.md#REQ-MILE-003
 */
final class NlTravelExpenseChecks implements CheckProvider, ProvidesTables {

	use BuildsSatisfiedTables;

	/**
	 * The corpus rule id this provider enforces.
	 *
	 * @var string
	 */
	private const RULE_ID = 'nl-reiskosten-onbelast-tarief';

	/**
	 * {@inheritDoc}
	 *
	 * Empty: the check this provider owns is table-declared (see tables()).
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	#[Override]
	public static function checks(): array {
		return [];

	}//end checks()

	/**
	 * {@inheritDoc}
	 *
	 * The mileage rule as derivation + FIRST-hit decision table: a business
	 * or commute travel claim paid tax-free above the per-km rate fails. A
	 * claim without a usable distance and amount, or with no readable rate,
	 * derives null and passes, as before.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 * @spec openspec/changes/mileage-rules/specs/mileage-rules/spec.md#REQ-MILE-003
	 */
	#[Override]
	public static function tables(): array {
		return [
			'Expense' => [
				// Wet LB 1964 art. 31a lid 2 -- a mileage claim reimbursed at more
				// than the onbelaste kilometervergoeding per km is a violation.
				self::RULE_ID => [
					'derive' => static fn (array $object): ?array => self::mileageInputs($object),
					'table' => self::satisfiedTable(
						[['name' => 'mileageClaim', 'type' => 'boolean'], ['name' => 'withinRate', 'type' => 'boolean']],
						[['id' => 'mileage-above-rate', 'inputEntries' => ['true', 'false'], 'outputEntries' => [false]]]
					),
				],
			],
		];

	}//end tables()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/mileage-rules/specs/mileage-rules/spec.md#REQ-MILE-003
	 */
	#[Override]
	public static function seedSpec(): array {
		return [];
	}//end seedSpec()

	/**
	 * True when the Expense is outside the mileage scope of this rule, or --
	 * when in scope -- its per-km reimbursement is at or under the corpus's
	 * onbelast rate.
	 *
	 * @param array<string, mixed> $object The Expense.
	 *
	 * @return bool
	 */
	private static function onbelastTariefSatisfied(array $object): bool {
		if (self::isMileageClaim(object: $object) === false || self::hasDistanceAndAmount(object: $object) === false) {
			return true;
		}

		$rateEurPerKm = self::rateEurPerKm();
		if ($rateEurPerKm === null) {
			return true;
		}

		$perKm = (self::taxFreePaid(object: $object) / (float)$object['distanceKm']);

		return self::perKmWithinRate($perKm, $rateEurPerKm);
	}//end onbelastTariefSatisfied()

	/**
	 * Whether an expense is a business or commute travel claim.
	 *
	 * @param array<string, mixed> $object The Expense.
	 *
	 * @return bool
	 */
	private static function isMileageClaim(array $object): bool {
		return (string)($object['category'] ?? '') === 'travel' && in_array(($object['travelType'] ?? null), ['business', 'commute'], true) === true;
	}//end isMileageClaim()

	/**
	 * Whether a claim states a positive distance and a numeric amount.
	 *
	 * @param array<string, mixed> $object The Expense.
	 *
	 * @return bool
	 */
	private static function hasDistanceAndAmount(array $object): bool {
		$distanceKm = ($object['distanceKm'] ?? null);

		return is_numeric($distanceKm) === true && (float)$distanceKm > 0.0 && is_numeric($object['amount'] ?? null) === true;
	}//end hasDistanceAndAmount()

	/**
	 * The part of the amount paid as a tax-free reimbursement.
	 *
	 * expenses-travel-calculation: the part of the amount recorded as
	 * taxable is not a tax-free reimbursement, so only the rest is held
	 * to the rate. A claim without the split is held whole, as before.
	 *
	 * @param array<string, mixed> $object The Expense, with a numeric amount.
	 *
	 * @return float
	 */
	private static function taxFreePaid(array $object): float {
		$taxable = ($object['taxableAmount'] ?? null);
		if (is_numeric($taxable) === true && (float)$taxable > 0.0) {
			return ((float)$object['amount'] - (float)$taxable);
		}

		return (float)$object['amount'];
	}//end taxFreePaid()

	/**
	 * The tax-free rate per kilometre from the rule corpus, or null when the
	 * rule cannot be read. The one place the rate lives: the claim and
	 * allowance calculation of expenses-travel-calculation reads it here too.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/expenses-travel-calculation/spec.md#REQ-TRV-001
	 */
	public static function taxFreeRatePerKm(): ?float {
		return self::rateEurPerKm();
	}//end taxFreeRatePerKm()

	/**
	 * The nl-reiskosten-onbelast-tarief rule's parameters.rateEurPerKm, read
	 * fresh from the catalogue, or null when the rule or its parameters
	 * cannot be read (vacuous-scope discipline, never a hardcoded literal).
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RuleCatalogue::all() is the rule corpus, loaded once per process; every check provider reads its rule parameters from it statically.
	 *
	 * @return float|null
	 */
	private static function rateEurPerKm(): float|null {
		foreach (RuleCatalogue::all() as $rule) {
			if ((string)($rule['id'] ?? '') !== self::RULE_ID) {
				continue;
			}

			$parameters = ($rule['parameters'] ?? null);
			if (is_array($parameters) === false || is_numeric($parameters['rateEurPerKm'] ?? null) === false) {
				return null;
			}

			return (float)$parameters['rateEurPerKm'];
		}

		return null;
	}//end rateEurPerKm()

	/**
	 * True when the per-km reimbursement is at or under the onbelast rate, at
	 * cent-per-km precision (avoids float-equality issues at the boundary,
	 * mirroring NlPayrollChecks::centsEqual/ratesEqual).
	 *
	 * @param float $perKm The claim's amount divided by its distanceKm.
	 * @param float $rate The catalogue's rateEurPerKm.
	 *
	 * @return bool
	 */
	private static function perKmWithinRate(float $perKm, float $rate): bool {
		return (int)round($perKm * 100) <= (int)round($rate * 100);
	}//end perKmWithinRate()

	/**
	 * The mileage table's inputs, or null when the claim has no usable
	 * distance and amount or the rate cannot be read.
	 *
	 * @param array<string, mixed> $object The Expense.
	 *
	 * @return array{mileageClaim: bool, withinRate: bool}|null
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function mileageInputs(array $object): ?array {
		$rateEurPerKm = self::rateEurPerKm();
		if (self::hasDistanceAndAmount(object: $object) === false || $rateEurPerKm === null) {
			return null;
		}

		return [
			'mileageClaim' => self::isMileageClaim(object: $object),
			'withinRate' => self::perKmWithinRate((self::taxFreePaid(object: $object) / (float)$object['distanceKm']), $rateEurPerKm),
		];

	}//end mileageInputs()

	/**
	 * The mileage closure from before its table, held as the reference
	 * NlTravelExpenseTableParityTest compares with; never registered, and
	 * dropped after the OpenRegister audit run.
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 * @spec openspec/changes/mileage-rules/specs/mileage-rules/spec.md#REQ-MILE-003
	 */
	public static function legacyChecks(): array {
		return [
			'Expense' => [
				// Wet LB 1964 art. 31a lid 2 -- a mileage claim reimbursed at more
				// than the onbelaste kilometervergoeding per km is a violation;
				// vacuous outside the mileage scope or when the rate is unreadable.
				self::RULE_ID => static fn (array $object): bool => self::onbelastTariefSatisfied($object),
			],
		];

	}//end legacyChecks()

}//end class
