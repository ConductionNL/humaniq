<?php

/**
 * NL Leave Balance Check Provider
 *
 * Executable checks for the Dutch statutory-leave rules of the labour corpus
 * (lib/Standards/rules/labour.json, framework bw7-10), mapped onto the
 * LeaveBalance object type (leave-verzuim-mvp): the yearly entitlement must be
 * at least 4x the contractual weekly hours (nl-verlof-wettelijk-minimum,
 * evaluated against the contractHoursPerWeek snapshot — RuleEngine predicates
 * are single-object, see design D3), used hours must never exceed the total
 * entitlement (nl-verlof-saldo-niet-negatief), and a balance carrying
 * statutory hours must record the correct 1-July-following-year vervaltermijn
 * (nl-verlof-vervaltermijn, BW art. 7:640a). All checks are single-object and
 * side-effect free; the seed LeaveBalance objects live in
 * lib/Settings/register.d/hr-seed.json (ADR-001), not via SeedsObjects — the
 * seeds are deliberately chosen to exercise each rule (compliant / over-used /
 * under-granted), which a single self-contained "always compliant" sample
 * could not demonstrate.
 *
 * @category Standards
 * @package  OCA\Humaniq\Standards\Checks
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
 * Converted to the table-backed check form (rules-onto-or-decision-tables):
 * the four rules are declared as OpenRegister decision tables via the
 * ProvidesTables capability, so matching is the shared
 * Dmn\DecisionTableEvaluator's job and only the domain derivations (statutory
 * formulas, the 1-July lapse date, decidability) stay here. The pre-conversion
 * closure predicates were retired once an OpenRegister-backed audit over seeded
 * balances gave the same verdicts through both paths (REQ-RULE-009, tasks 6.1
 * and 6.2); NlLeaveTableBehaviourTest pins the table verdicts instead.
 *
 * @spec openspec/specs/leave-management/spec.md
 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-003
 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use Override;

/**
 * Dutch statutory-leave (verlofsaldo) executable checks.
 */
final class NlLeaveChecks implements CheckProvider, ProvidesTables {

	/**
	 * A boolean satisfied/violated gate in OpenRegister's inline grammar:
	 * FIRST hit policy, one input, `satisfied` output, catch-all last row so
	 * every derivable input row decides (no `no_rule_matched`).
	 *
	 * @param string $inputName The single declared input's name.
	 * @param string $inputType The input's type (`number`/`boolean`).
	 * @param string $passCell The unary-test cell that means satisfied.
	 *
	 * @return array<string, mixed> The decision table.
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function gateTable(string $inputName, string $inputType, string $passCell): array {
		return [
			'hitPolicy' => 'FIRST',
			'inputs' => [
				['name' => $inputName, 'type' => $inputType],
			],
			'outputs' => [
				['name' => 'satisfied', 'type' => 'boolean'],
			],
			'rules' => [
				['id' => 'satisfied', 'inputEntries' => [$passCell], 'outputEntries' => [true]],
				['id' => 'violated', 'inputEntries' => ['-'], 'outputEntries' => [false]],
			],
		];
	}//end gateTable()

	/**
	 * {@inheritDoc}
	 *
	 * Empty: every check this provider owns is table-declared (see tables()).
	 *
	 * @return array<string, array<string, callable>>
	 */
	#[Override]
	public static function checks(): array {
		return [];
	}//end checks()

	/**
	 * {@inheritDoc}
	 *
	 * The four LeaveBalance rules as derivation + decision table. The
	 * derivations carry the domain half (BW art. 7:634/7:638/7:640a formulas
	 * and decidability); the tables carry the generic threshold/gate half in
	 * the exact grammar `openregister.decision-table` consumes.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	#[Override]
	public static function tables(): array {
		return [
			'LeaveBalance' => [
				// BW art. 7:634 — the yearly entitlement is at least 4x the
				// contractual weekly working time (vacuous pass when the
				// contractHoursPerWeek snapshot is absent).
				'nl-verlof-wettelijk-minimum' => self::tableCheck(self::statutoryShortfall(...), self::gateTable('shortfallHours', 'number', '<=0')),
				// BW art. 7:634 jo. 7:638 — used hours never exceed the total entitlement.
				'nl-verlof-saldo-niet-negatief' => self::tableCheck(self::overdraft(...), self::gateTable('overdraftHours', 'number', '<=0')),
				// BW art. 7:640a — statutory hours lapse 1 July of the following
				// year (vacuous pass when nothing can lapse or the required
				// year field is absent — the object shape is then invalid and
				// not this check's concern to flag).
				'nl-verlof-vervaltermijn' => self::tableCheck(self::expiryOnStatutoryDate(...), self::gateTable('expiryOnStatutoryDate', 'boolean', 'true')),
				// leave-buy-sell — audit-time backstop: bovenwettelijkHours may never go negative.
				'nl-verlof-bovenwettelijk-niet-negatief' => self::tableCheck(self::bovenwettelijkBalance(...), self::gateTable('bovenwettelijkHours', 'number', '>=0')),
			],
		];
	}//end tables()

	/**
	 * One table check: the derivation of its inputs and the gate table over them.
	 *
	 * @param \Closure            $derive The derivation, object to inputs (or null for a vacuous pass).
	 * @param array<string, mixed> $table  The gate table.
	 *
	 * @return array{derive: \Closure, table: array<string, mixed>}
	 */
	private static function tableCheck(\Closure $derive, array $table): array {
		return [
			'derive' => $derive,
			'table' => $table,
		];

	}//end tableCheck()

	/**
	 * How many hours the entitlement falls short of four contractual weeks; null without a weekly snapshot.
	 *
	 * @param array<string, mixed> $object The LeaveBalance.
	 *
	 * @return array<string, float>|null
	 */
	private static function statutoryShortfall(array $object): ?array {
		$contractHoursPerWeek = ($object['contractHoursPerWeek'] ?? null);
		if ($contractHoursPerWeek === null || $contractHoursPerWeek === '') {
			return null;
		}

		return ['shortfallHours' => ((4 * (float)$contractHoursPerWeek) - (float)($object['entitledHours'] ?? 0))];

	}//end statutoryShortfall()

	/**
	 * How many hours the used hours exceed the statutory and extra entitlement together.
	 *
	 * @param array<string, mixed> $object The LeaveBalance.
	 *
	 * @return array<string, float>
	 */
	private static function overdraft(array $object): array {
		return [
			'overdraftHours' => ((float)($object['usedHours'] ?? 0) - ((float)($object['entitledHours'] ?? 0) + (float)($object['bovenwettelijkHours'] ?? 0))),
		];

	}//end overdraft()

	/**
	 * Whether the expiry date is 1 July of the following year; null when nothing can lapse or the year is absent.
	 *
	 * @param array<string, mixed> $object The LeaveBalance.
	 *
	 * @return array<string, bool>|null
	 */
	private static function expiryOnStatutoryDate(array $object): ?array {
		$entitledHours = (float)($object['entitledHours'] ?? 0);
		if ($entitledHours <= 0) {
			return null;
		}

		$year = (int)($object['year'] ?? 0);
		if ($year <= 0) {
			return null;
		}

		$expected = sprintf('%04d-07-01', ($year + 1));
		return ['expiryOnStatutoryDate' => ((string)($object['expiryDate'] ?? '') === $expected)];

	}//end expiryOnStatutoryDate()

	/**
	 * The bovenwettelijk balance.
	 *
	 * @param array<string, mixed> $object The LeaveBalance.
	 *
	 * @return array<string, float>
	 */
	private static function bovenwettelijkBalance(array $object): array {
		return [
			'bovenwettelijkHours' => (float)($object['bovenwettelijkHours'] ?? 0),
		];

	}//end bovenwettelijkBalance()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, mixed>>
	 */
	#[Override]
	public static function seedSpec(): array {
		return [];
	}//end seedSpec()

}//end class
