<?php

/**
 * NL Payroll Engine Check Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Executable checks for the two payroll-core engine-contract rules the
 * `payroll-core-schema` chain head added to the corpus
 * (lib/Standards/rules/payroll.json) — unenforced until this provider
 * registered their predicates (payroll-core-engine design.md D7):
 *
 * - `nl-engine-table-version` (PayrollRun): vacuous when `engineVersion` is
 *   null (hand-entered runs stay out of scope); else requires `calculatedAt`
 *   present AND the referenced versioned table file
 *   `lib/Standards/tables/{engineVersion}.json` to exist. The available table
 *   ids are globbed ONCE (memoised in `TaxTables::availableIds()`) — no
 *   per-object IO.
 * - `nl-engine-output-consistency` (Payslip): vacuous when `payrollRunId` is
 *   null or the referenced run — resolved via the `payroll.runsById` audit
 *   context `RuleAuditService::audit()` enriches (the glpost context
 *   precedent) — carries no `engineVersion`; else asserts the cents-exact net
 *   equation `nettoPay = grossPay - loonheffing - pensionContribution
 *   (null->0) - (zvw if zvwMode = inhouding)` (NlPayrollChecks::centsEqual
 *   semantics).
 * - `nl-engine-provenance-complete` (Payslip, audit-trail-payroll REQ-AUDP-005,
 *   fixing hrmq#98): vacuous under the same `payrollRunId`/hand-entered-run
 *   scoping as `nl-engine-output-consistency`; else requires
 *   `engineInputSnapshot` to be non-empty, decode as valid JSON, and carry a
 *   `jurisdiction` field consistent with the run's engine artefact's own
 *   declared jurisdiction. Deliberately does NOT invoke `PayrollCalculator`/
 *   the pack interpreter — byte-exact recomputation is
 *   `humaniq:payroll:reproduce`'s job, not a per-audit-pass cost.
 *
 * This provider does NOT implement SeedsObjects: the pre-existing seeded
 * run/payslip stay hand-entered (null engineVersion/payrollRunId) and vacuous
 * under all three predicates — the golden fixtures are this change's
 * canonical data (design.md Seed Data).
 *
 * Converted in part to the table-backed check form
 * (rules-onto-or-decision-tables, next conversion wave):
 * `nl-engine-table-version` and `nl-engine-provenance-complete` are declared
 * as OpenRegister decision tables via the ProvidesTables capability, the
 * artefact and snapshot reading staying here as their derivations; their
 * closures stay as legacyChecks(), the oracle NlEngineTableParityTest
 * compares with, never registered in the engine.
 * `nl-engine-output-consistency` recomputes the net pay and compares cents,
 * a formula rather than a table, and stays a closure.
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
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-007
 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use OCA\Humaniq\Payroll\PackRepository;
use OCA\Humaniq\Payroll\TaxTables;
use Override;

/**
 * Payroll-engine traceability + output-consistency executable checks.
 */
final class NlEngineChecks implements CheckProvider, ProvidesTables {

	use BuildsSatisfiedTables;

	/**
	 * Memoised bundled jurisdiction-pack ids (globbed once — no per-object IO).
	 *
	 * @var array<int, string>|null
	 */
	private static ?array $bundledPackIdsCache = null;

	/**
	 * Memoised bundled jurisdiction packs keyed by pack id (audit-trail-payroll
	 * REQ-AUDP-005) — `bundledPackIds()` above only carries ids; this
	 * predicate additionally needs each pack's DECLARED `jurisdiction()`.
	 * Globbed once, same memoisation discipline as `bundledPackIdsCache`.
	 *
	 * @var array<string, \OCA\Humaniq\Payroll\JurisdictionPack>|null
	 */
	private static ?array $bundledPacksByIdCache = null;

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-007
	 */
	#[Override]
	public static function checks(): array {
		return [
			'Payslip' => [
				'nl-engine-output-consistency' => static fn (array $object, array $context): bool => self::isOutputConsistent($object, $context),
			],
		];

	}//end checks()

	/**
	 * {@inheritDoc}
	 *
	 * `nl-engine-table-version`: a stamped run without a calculation time, or
	 * whose engine version names no known table or pack, fails.
	 * `nl-engine-provenance-complete`: a payslip of an engine run without a
	 * readable input snapshot, without a jurisdiction in it, or with one other
	 * than its pack's fails; a payslip outside an engine run, or of an
	 * unbundled pack, derives null.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	#[Override]
	public static function tables(): array {
		return [
			'PayrollRun' => self::payrollRunTables(),
			'Payslip' => self::payslipTables(),
		];
	}//end tables()

	/**
	 * The decision-table checks of the PayrollRun schema.
	 *
	 * @return array<string, array{derive: callable, table: array<string, mixed>}>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function payrollRunTables(): array {
		return [
			'nl-engine-table-version' => [
				'derive' => static fn (array $object): array => [
					'stamped' => (trim((string)($object['engineVersion'] ?? '')) !== ''),
					'calculated' => (trim((string)($object['calculatedAt'] ?? '')) !== ''),
					'knownArtefact' => self::namesAKnownEngineArtefact(self::artefactOf(trim((string)($object['engineVersion'] ?? '')))),
				],
				'table' => self::satisfiedTable(
					[['name' => 'stamped', 'type' => 'boolean'], ['name' => 'calculated', 'type' => 'boolean'], ['name' => 'knownArtefact', 'type' => 'boolean']],
					[
						['id' => 'stamped-without-calculation', 'inputEntries' => ['true', 'false', '-'], 'outputEntries' => [false]],
						['id' => 'unknown-engine-artefact', 'inputEntries' => ['true', 'true', 'false'], 'outputEntries' => [false]],
					]
				),
			],
		];
	}//end payrollRunTables()

	/**
	 * The decision-table checks of the Payslip schema.
	 *
	 * @return array<string, array{derive: callable, table: array<string, mixed>}>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function payslipTables(): array {
		return [
			'nl-engine-provenance-complete' => [
				'derive' => static fn (array $object, array $context): ?array => self::provenanceInputs($object, $context),
				'table' => self::satisfiedTable(
					[['name' => 'snapshotReadable', 'type' => 'boolean'], ['name' => 'jurisdictionMatchesPack', 'type' => 'boolean']],
					[
						['id' => 'snapshot-missing', 'inputEntries' => ['false', '-'], 'outputEntries' => [false]],
						['id' => 'jurisdiction-not-the-packs', 'inputEntries' => ['true', 'false'], 'outputEntries' => [false]],
					]
				),
			],
		];
	}//end payslipTables()

	/**
	 * The provenance table's inputs: whether the payslip's input snapshot
	 * decodes, and whether its (upper-cased, non-empty) jurisdiction is the
	 * pack's. Null for a payslip outside an engine run, or when a readable
	 * snapshot names a jurisdiction but the run's artefact is no bundled pack.
	 *
	 * @param array<string, mixed> $object       The Payslip.
	 * @param array<string, mixed> $context Evaluation context; reads `payroll.runsById`.
	 *
	 * @return array{snapshotReadable: bool, jurisdictionMatchesPack: bool}|null
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function provenanceInputs(array $object, array $context): array|null {
		if (self::isOfEngineRun(object: $object, context: $context) === false) {
			return null;
		}

		$decoded = (new EngineInputSnapshot())->decode($object['engineInputSnapshot'] ?? null);
		$jurisdiction = strtoupper(trim((string)($decoded['jurisdiction'] ?? '')));
		$run = $context['payroll']['runsById'][trim((string)($object['payrollRunId'] ?? ''))];
		$pack = (self::bundledPacksById()[self::artefactOf(trim((string)$run['engineVersion']))] ?? null);
		if ($jurisdiction !== '' && $pack === null) {
			return null;
		}

		return ['snapshotReadable' => ($decoded !== null), 'jurisdictionMatchesPack' => ($jurisdiction !== '' && $jurisdiction === $pack?->jurisdiction())];

	}//end provenanceInputs()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-007
	 */
	#[Override]
	public static function seedSpec(): array {
		return [];
	}//end seedSpec()

	/**
	 * The `nl-engine-table-version` predicate (spec.md REQ-PCE-007): a run
	 * that carries `engineVersion` must carry `calculatedAt` and reference an
	 * existing versioned table file; hand-entered runs (null engineVersion)
	 * are vacuously compliant.
	 *
	 * @param array<string, mixed> $object The PayrollRun object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-007
	 */
	private static function hasValidTableVersion(array $object): bool {
		$engineVersion = trim((string)($object['engineVersion'] ?? ''));
		if ($engineVersion === '') {
			// Hand-entered run — out of scope (vacuous pass).
			return true;
		}

		if (trim((string)($object['calculatedAt'] ?? '')) === '') {
			return false;
		}

		return self::namesAKnownEngineArtefact(self::artefactOf($engineVersion));
	}//end hasValidTableVersion()

	/**
	 * The engine artefact an `engineVersion` stamp names.
	 *
	 * Since jurisdiction-packs, a run stamps `{packId}@{packVersion}` (e.g.
	 * `nl-2026@1.0.0`) — strictly more information than the bare table id it
	 * stamped before. Runs computed BEFORE that change carry the legacy bare
	 * form, and historical runs are never rewritten, so both are accepted.
	 *
	 * Only the artefact id is checked, never the version suffix: a run stays
	 * stamped with the pack version that actually produced it, so requiring
	 * the suffix to match the pack's CURRENT version would fail every run the
	 * moment a pack is bumped — the opposite of traceability.
	 *
	 * @param string $engineVersion The run's `engineVersion` stamp.
	 *
	 * @return string
	 */
	private static function artefactOf(string $engineVersion): string {
		$at = strpos($engineVersion, '@');
		if ($at === false) {
			return $engineVersion;
		}

		return substr($engineVersion, 0, $at);
	}//end artefactOf()

	/**
	 * Whether an artefact id names a jurisdiction pack that ships with humaniq,
	 * or a versioned tax-year table file (the legacy stamp).
	 *
	 * @param string $artefact The artefact id.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TaxTables::availableIds() is the memoised list of bundled table files, read once per process so the check does no per-object IO; the NlFleetChecks precedent.
	 */
	private static function namesAKnownEngineArtefact(string $artefact): bool {
		if ($artefact === '') {
			return false;
		}

		if (in_array($artefact, TaxTables::availableIds(), true) === true) {
			return true;
		}

		return in_array($artefact, self::bundledPackIds(), true);
	}//end namesAKnownEngineArtefact()

	/**
	 * The ids of every bundled jurisdiction pack, read ONCE and memoised —
	 * this predicate runs per audited object, and the provider's contract is
	 * that it performs no per-object IO (the `TaxTables::availableIds()`
	 * precedent).
	 *
	 * @return array<int, string>
	 */
	private static function bundledPackIds(): array {
		if (self::$bundledPackIdsCache !== null) {
			return self::$bundledPackIdsCache;
		}

		$ids = [];
		foreach ((new PackRepository())->bundled() as $pack) {
			$ids[] = $pack->packId();
		}

		self::$bundledPackIdsCache = $ids;

		return $ids;
	}//end bundledPackIds()

	/**
	 * Every bundled jurisdiction pack, keyed by its own `packId()` (audit-trail-payroll
	 * REQ-AUDP-005) — the `bundledPackIds()` precedent, but keeping the pack
	 * itself (needed for its declared `jurisdiction()`) instead of just ids.
	 *
	 * @return array<string, \OCA\Humaniq\Payroll\JurisdictionPack>
	 */
	private static function bundledPacksById(): array {
		if (self::$bundledPacksByIdCache !== null) {
			return self::$bundledPacksByIdCache;
		}

		$packs = [];
		foreach ((new PackRepository())->bundled() as $pack) {
			$packs[$pack->packId()] = $pack;
		}

		self::$bundledPacksByIdCache = $packs;

		return $packs;
	}//end bundledPacksById()

	/**
	 * Reset the memoised bundled-pack ids (test hook, mirroring
	 * `TaxTables::resetAvailableIdsCache()`).
	 *
	 * @return void
	 */
	public static function resetBundledPackIdsCache(): void {
		self::$bundledPackIdsCache = null;
		self::$bundledPacksByIdCache = null;

	}//end resetBundledPackIdsCache()

	/**
	 * The `nl-engine-output-consistency` predicate (spec.md REQ-PCE-007):
	 * on an engine-produced payslip (its run carries `engineVersion`) the net
	 * wage reconciles cents-exact to `grossPay - loonheffing -
	 * pensionContribution(null->0) - (zvw if zvwMode = inhouding)`; employer-
	 * borne charges never reduce net. Vacuous when `payrollRunId` is null or
	 * the referenced run is unresolvable/hand-entered.
	 *
	 * @param array<string, mixed> $object The Payslip object.
	 * @param array<string, mixed> $context Evaluation context; reads `payroll.runsById`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-007
	 */
	private static function isOutputConsistent(array $object, array $context): bool {
		if (self::isOfEngineRun(object: $object, context: $context) === false) {
			// Hand-entered payslip, or an unresolvable or hand-entered run — out of scope (vacuous pass).
			return true;
		}

		if (self::hasAmounts(object: $object) === false) {
			return false;
		}

		$expectedNet = (((float)$object['grossPay']) - ((float)$object['loonheffing']) - self::deductions(object: $object));

		return self::centsEqual((float)$object['nettoPay'], $expectedNet);
	}//end isOutputConsistent()

	/**
	 * Whether a payslip belongs to a resolvable run the engine calculated.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 * @param array<string, mixed> $context The evaluation context, with `payroll.runsById`.
	 *
	 * @return bool
	 */
	private static function isOfEngineRun(array $object, array $context): bool {
		$runId = trim((string)($object['payrollRunId'] ?? ''));
		$run = ($runId === '') ? null : ($context['payroll']['runsById'][$runId] ?? null);

		return is_array($run) === true && trim((string)($run['engineVersion'] ?? '')) !== '';
	}//end isOfEngineRun()

	/**
	 * Whether the gross, the wage tax and the net are numeric.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function hasAmounts(array $object): bool {
		return self::numeric($object, 'grossPay') === true
			&& self::numeric($object, 'loonheffing') === true
			&& self::numeric($object, 'nettoPay') === true;
	}//end hasAmounts()

	/**
	 * The pension contribution (null counts as zero) plus the Zvw when it is withheld.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return float
	 */
	private static function deductions(array $object): float {
		$pension = is_numeric($object['pensionContribution'] ?? null) === true ? (float)$object['pensionContribution'] : 0.0;
		$zvw = 0.0;
		if ((string)($object['zvwMode'] ?? '') === 'inhouding' && is_numeric($object['zvw'] ?? null) === true) {
			$zvw = (float)$object['zvw'];
		}

		return ($pension + $zvw);
	}//end deductions()

	/**
	 * The `nl-engine-provenance-complete` predicate (audit-trail-payroll
	 * REQ-AUDP-005, fixing hrmq#98): on an engine-produced payslip (its run
	 * carries `engineVersion`), `engineInputSnapshot` must be present, decode
	 * as valid JSON, and carry a `jurisdiction` field consistent with the
	 * run's engine artefact's own declared jurisdiction. Vacuous under the
	 * exact same scoping as `nl-engine-output-consistency` (hand-entered
	 * payslip, or unresolvable/hand-entered run). Never invokes
	 * `PayrollCalculator`/the pack interpreter — that is
	 * `humaniq:payroll:reproduce`'s job (REQ-AUDP-002), not a per-audit-pass
	 * cost.
	 *
	 * `engineInputSnapshot` comes back as EITHER a raw JSON string (a
	 * hand-built test fixture, or a direct-SQL read) OR an already-decoded
	 * array — live-verified against 8080: `OCA\OpenRegister\Db\MagicMapper::
	 * rowToObjectEntity()` blanket `json_decode()`s any string column value
	 * that happens to parse as valid JSON, regardless of the schema's
	 * declared `type: string`, so every real `ObjectService`/`RuleAuditService`
	 * read of this field returns it pre-decoded. Both shapes are handled
	 * here rather than assumed to always be a string.
	 *
	 * @param array<string, mixed> $object The Payslip object.
	 * @param array<string, mixed> $context Evaluation context; reads `payroll.runsById`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-005
	 */
	private static function hasCompleteProvenance(array $object, array $context): bool {
		$runId = trim((string)($object['payrollRunId'] ?? ''));
		if ($runId === '') {
			// Hand-entered payslip — out of scope (vacuous pass).
			return true;
		}

		$run = ($context['payroll']['runsById'][$runId] ?? null);
		$engineVersion = (is_array($run) === true) ? trim((string)($run['engineVersion'] ?? '')) : '';
		if ($engineVersion === '') {
			// Unresolvable or hand-entered run — out of scope (vacuous pass).
			return true;
		}

		$snapshotJurisdiction = self::snapshotJurisdiction($object);
		if ($snapshotJurisdiction === '') {
			return false;
		}

		$pack = (self::bundledPacksById()[self::artefactOf($engineVersion)] ?? null);
		if ($pack === null) {
			// Artefact not resolvable as a bundled pack (legacy bare
			// table-id stamp, or a since-deleted pack) -- nl-engine-table-
			// version already flags an unresolvable artefact; this predicate
			// stays silent about a jurisdiction consistency it has no pack
			// to check against, rather than double-penalizing the same root
			// cause under a second rule id.
			return true;
		}

		return $snapshotJurisdiction === $pack->jurisdiction();
	}//end hasCompleteProvenance()

	/**
	 * The jurisdiction recorded in a payslip's engine input snapshot, upper-cased.
	 *
	 * @param array<string, mixed> $object The payslip.
	 *
	 * @return string The jurisdiction, or '' when the snapshot is missing, failed to decode or names none.
	 */
	private static function snapshotJurisdiction(array $object): string {
		$decoded = (new EngineInputSnapshot())->decode($object['engineInputSnapshot'] ?? null);
		return strtoupper(trim((string)(($decoded ?? [])['jurisdiction'] ?? '')));
	}//end snapshotJurisdiction()

	/**
	 * True when an object field holds a present, numeric value.
	 *
	 * @param array<string, mixed> $object Object.
	 * @param string $key Field.
	 *
	 * @return bool
	 */
	private static function numeric(array $object, string $key): bool {
		return isset($object[$key]) === true && $object[$key] !== '' && is_numeric($object[$key]) === true;
	}//end numeric()

	/**
	 * Compare two amounts at cent precision (avoids float-equality issues).
	 *
	 * @param float $a Left amount.
	 * @param float $b Right amount.
	 *
	 * @return bool
	 */
	private static function centsEqual(float $a, float $b): bool {
		return (int)round($a * 100) === (int)round($b * 100);
	}//end centsEqual()

	/**
	 * The table-version and provenance closures as registered before
	 * tables(); NlEngineTableParityTest runs its matrix through them as the
	 * oracle. The engine never sees this list.
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 */
	public static function legacyChecks(): array {
		return [
			'PayrollRun' => [
				'nl-engine-table-version' => static fn (array $object): bool => self::hasValidTableVersion($object),
			],
			'Payslip' => [
				'nl-engine-provenance-complete' => static fn (array $object, array $context): bool => self::hasCompleteProvenance($object, $context),
			],
		];

	}//end legacyChecks()

}//end class
