<?php

/**
 * NL Ambtenarenrecht (AOR) Check Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Executable checks for the two ambtenarenwet-2017 corpus rules
 * (lib/Standards/rules/labour.json, framework `ambtenarenwet-2017`), both
 * anchored on `Employee` -- the two obligations that survived Wnra
 * normalization for every ambtenaar (aor-ambtenarenrecht design.md D2/D3):
 *
 * - `nl-ambtenaar-eed-vereist` (Employee, mandatory): vacuous whenever
 *   `publicSectorRegime` is null (an ordinary private-sector employee, the
 *   overwhelming majority of the population); else violates when
 *   `ambtseedAfgelegdOp` is empty -- a presence-only check (the
 *   `gebruikelijkloonJustification` MVP precedent), the oath ceremony's
 *   content is never validated (Ambtenarenwet 2017 art. 5).
 * - `nl-ambtenaar-nevenwerkzaamheden-melding` (Employee, mandatory): vacuous
 *   whenever `publicSectorRegime` is null; else violates when
 *   `nevenwerkzaamhedenGemeld` is not `true` -- a presence-only attestation,
 *   the disclosed content is never validated (Ambtenarenwet 2017 art. 9).
 *
 * Both predicates are object-local -- no cross-object context needed, the
 * `hr-signals` object-local shape. This provider does NOT implement
 * SeedsObjects: the three demonstrating Employee seeds (one `genormaliseerd`
 * clean, one `ambtenarenwet` clean, one `ambtenarenwet` missing the eed) live
 * declaratively in lib/Settings/register.d/hr-seed.json (ADR-001), the same
 * pattern NlSignalChecks documents for an intentional-violation demonstration.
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
 * Converted to the table-backed check form (rules-onto-or-decision-tables,
 * next conversion wave): both rules are declared as OpenRegister decision
 * tables via the ProvidesTables capability, so the ambtenaar scope and the
 * two presence gates are matched by the shared Dmn\DecisionTableEvaluator and
 * only the derivations (trimmed regime and oath date, strict disclosure flag)
 * stay here. The closure predicates remain available as legacyChecks() -- the
 * parity oracle, NOT registered in the engine -- until staged retirement
 * (REQ-RULE-009).
 *
 * @spec openspec/specs/aor-ambtenarenrecht/spec.md
 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use Override;

/**
 * The two ambtenarenwet-2017 presence-only obligations that survived Wnra.
 */
final class NlAorChecks implements CheckProvider, ProvidesTables {

	use BuildsSatisfiedTables;


	/**
	 * {@inheritDoc}
	 *
	 * Empty: every check this provider owns is table-declared (see tables()).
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
	 * Both ambtenaar-scoped Employee rules as derivation + FIRST-hit decision
	 * table; an employee without a public-sector regime falls to the
	 * catch-all row and passes, as before.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 * @spec openspec/specs/aor-ambtenarenrecht/spec.md
	 */
	#[Override]
	public static function tables(): array {
		return [
			'Employee' => [
				// Ambtenarenwet 2017 art. 5 -- the ambtseed/-belofte must be
				// recorded for every ambtenaar.
				'nl-ambtenaar-eed-vereist' => self::nlAmbtenaarEedVereistRule(),
				// Ambtenarenwet 2017 art. 9 -- the nevenwerkzaamheden
				// integrity-disclosure attestation must be on file.
				'nl-ambtenaar-nevenwerkzaamheden-melding' => self::nlAmbtenaarNevenwerkzaamhedenMeldingRule(),
			],
		];

	}//end tables()

	/**
	 * The nl-ambtenaar-eed-vereist rule: its input derivation and decision table.
	 *
	 * @return array<string, mixed>
	 */
	private static function nlAmbtenaarEedVereistRule(): array {
		return [
			'derive' => static fn (array $object): array => [
				'ambtenaar' => self::isAmbtenaar($object),
				'eedRecorded' => (trim((string)($object['ambtseedAfgelegdOp'] ?? '')) !== ''),
			],
			'table' => self::satisfiedTable(
				[['name' => 'ambtenaar', 'type' => 'boolean'], ['name' => 'eedRecorded', 'type' => 'boolean']],
				[['id' => 'ambtenaar-without-eed', 'inputEntries' => ['true', 'false'], 'outputEntries' => [false]]]
			),
		];

	}//end nlAmbtenaarEedVereistRule()

	/**
	 * The nl-ambtenaar-nevenwerkzaamheden-melding rule: its input derivation and decision table.
	 *
	 * @return array<string, mixed>
	 */
	private static function nlAmbtenaarNevenwerkzaamhedenMeldingRule(): array {
		return [
			'derive' => static fn (array $object): array => [
				'ambtenaar' => self::isAmbtenaar($object),
				'nevenwerkzaamhedenGemeld' => (($object['nevenwerkzaamhedenGemeld'] ?? false) === true),
			],
			'table' => self::satisfiedTable(
				[['name' => 'ambtenaar', 'type' => 'boolean'], ['name' => 'nevenwerkzaamhedenGemeld', 'type' => 'boolean']],
				[['id' => 'ambtenaar-without-melding', 'inputEntries' => ['true', 'false'], 'outputEntries' => [false]]]
			),
		];

	}//end nlAmbtenaarNevenwerkzaamhedenMeldingRule()

	/**
	 * The pre-conversion closure predicates, kept as the PARITY ORACLE only:
	 * not registered in the engine (checks() is empty), consumed by the
	 * table/legacy parity test, retired with the other converted rules after
	 * the table form is proven on an OpenRegister-backed audit run
	 * (REQ-RULE-009, tasks section 6).
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 * @spec openspec/specs/aor-ambtenarenrecht/spec.md
	 */
	public static function legacyChecks(): array {
		return [
			'Employee' => [
				// Ambtenarenwet 2017 art. 5 -- the ambtseed/-belofte must be
				// recorded for every ambtenaar.
				'nl-ambtenaar-eed-vereist' => static fn (array $object): bool => self::eedAfgelegd($object),
				// Ambtenarenwet 2017 art. 9 -- the nevenwerkzaamheden
				// integrity-disclosure attestation must be on file.
				'nl-ambtenaar-nevenwerkzaamheden-melding' => static fn (array $object): bool => self::nevenwerkzaamhedenGemeld($object),
			],
		];

	}//end legacyChecks()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/aor-ambtenarenrecht/spec.md
	 */
	#[Override]
	public static function seedSpec(): array {
		return [];
	}//end seedSpec()

	/**
	 * True unless this employee is an ambtenaar (a non-null
	 * `publicSectorRegime`, one of an enumerated set of live regimes).
	 * A null/absent/empty regime is an ordinary private-sector employee for
	 * whom the ambtenaar obligations carry no meaning.
	 *
	 * @param array<string, mixed> $object The Employee object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/aor-ambtenarenrecht/spec.md
	 */
	private static function isAmbtenaar(array $object): bool {
		return trim((string)($object['publicSectorRegime'] ?? '')) !== '';
	}//end isAmbtenaar()

	/**
	 * `nl-ambtenaar-eed-vereist` predicate (spec.md REQ-AOR-002): vacuous when
	 * `publicSectorRegime` is null (a private-sector employee, the majority of
	 * the population, must never fire this rule); otherwise satisfied only when
	 * a non-empty `ambtseedAfgelegdOp` date is on file. Presence-only -- the
	 * content or validity of the oath ceremony is never verified (the
	 * `nl-gebruikelijkloon-norm` MVP precedent).
	 *
	 * @param array<string, mixed> $object The Employee object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/aor-ambtenarenrecht/spec.md#REQ-AOR-002
	 */
	private static function eedAfgelegd(array $object): bool {
		if (self::isAmbtenaar($object) === false) {
			// Vacuous: not an ambtenaar, the ambtseed obligation does not apply.
			return true;
		}

		return trim((string)($object['ambtseedAfgelegdOp'] ?? '')) !== '';
	}//end eedAfgelegd()

	/**
	 * `nl-ambtenaar-nevenwerkzaamheden-melding` predicate (spec.md
	 * REQ-AOR-003): vacuous when `publicSectorRegime` is null; otherwise
	 * satisfied only when the `nevenwerkzaamhedenGemeld` attestation is exactly
	 * `true`. Presence-only -- the disclosed content is never validated.
	 *
	 * @param array<string, mixed> $object The Employee object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/aor-ambtenarenrecht/spec.md#REQ-AOR-003
	 */
	private static function nevenwerkzaamhedenGemeld(array $object): bool {
		if (self::isAmbtenaar($object) === false) {
			// Vacuous: not an ambtenaar, the disclosure obligation does not apply.
			return true;
		}

		return ($object['nevenwerkzaamhedenGemeld'] ?? false) === true;
	}//end nevenwerkzaamhedenGemeld()

}//end class
