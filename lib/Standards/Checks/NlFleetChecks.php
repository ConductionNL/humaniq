<?php

/**
 * NL Fleet Bijtelling Check Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two fleet-bijtelling executable checks, auto-discovered by
 * `RuleEngine::providers()` with zero manual registration:
 *
 * - `nl-bijtelling-auto-privegebruik` (Payslip, design.md D5): vacuous when
 *   `assetAssignmentId` is null (no company car covered this payslip's
 *   period). Else re-derives `monthlyBijtellingCents` from the referenced
 *   `AssetAssignment.employeeContribution` and `Asset.listPrice`/
 *   `companyCarTaxCategory` -- resolved via
 *   `$context['related']['AssetAssignment']['byId']` /
 *   `$context['related']['Asset']['byId']` (`RuleAuditService::
 *   buildRelatedContext()`'s `payroll.runsById` precedent) -- using the
 *   REQ-FLEET-003 formula, and flags a violation on any cents-mismatch
 *   against the recorded `Payslip.bijtelling`. Vacuous also when either
 *   reference is dangling (a different, pre-existing class of
 *   data-integrity problem, not this rule's job) -- the
 *   `NlWageGarnishmentChecks::isFloorRespected()` precedent.
 * - `nl-asset-voertuig-fiscale-velden-compleet` (Asset, hrmq-asset-fleet-merge
 *   design.md D2): fires when `category === "vehicle"` and any of
 *   `listPrice`/`fuelType`/`companyCarTaxCategory` is absent. Audit-time
 *   replacement for the write-time guard the retired `Vehicle` schema's own
 *   unconditional `required` used to provide -- a JSON Schema
 *   `allOf`/`if`/`then` conditional-required cannot work here
 *   (`Schema::getSchemaObject()` never emits composition keywords to the
 *   validator, measured).
 *
 * hrmq-asset-fleet-merge: `Vehicle`/`CarAssignment` (hr-fleet.json) retired
 * into `Asset`/`AssetAssignment` -- the `context['fleet']` dedicated index
 * this predicate used to read is gone (`RuleAuditService::buildFleetContext()`
 * removed, design.md D4); the general `related.Asset.byId`/
 * `related.AssetAssignment.byId` indexes carry everything this predicate
 * needs instead.
 *
 * Converted in part to the table-backed check form (rules-onto-or-decision-
 * tables, next conversion wave): `nl-asset-voertuig-fiscale-velden-compleet`
 * is an OpenRegister decision table via the ProvidesTables capability, its
 * closure kept as legacyChecks() -- the parity oracle, NOT registered --
 * until staged retirement (REQ-RULE-009). `nl-bijtelling-auto-privegebruik`
 * stays a closure: it recomputes the statutory bijtelling formula, not a
 * table shape.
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
 * @spec openspec/specs/fleet-bijtelling/spec.md#REQ-FLEET-004
 * @spec openspec/specs/fleet-bijtelling/spec.md#REQ-FLEET-004
 * @spec openspec/specs/asset-management/spec.md#REQ-AST-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use OCA\Humaniq\Payroll\TaxTables;
use OCA\Humaniq\Support\RoundsToCents;
use Override;

/**
 * Fleet bijtelling arithmetic-consistency + vehicle-fiscal-completeness
 * executable checks.
 *
 * @spec openspec/specs/fleet-bijtelling/spec.md#REQ-FLEET-004
 */
final class NlFleetChecks implements CheckProvider, ProvidesTables {

	use BuildsSatisfiedTables;
	use RoundsToCents;

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/fleet-bijtelling/spec.md#REQ-FLEET-004
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-001
	 */
	#[Override]
	public static function checks(): array {
		return [
			'Payslip' => [
				'nl-bijtelling-auto-privegebruik' => static fn (array $object, array $context): bool => self::bijtellingMatchesFormula($object, $context),
			],
		];

	}//end checks()

	/**
	 * {@inheritDoc}
	 *
	 * The vehicle fiscal-fields rule as derivation + FIRST-hit decision
	 * table: a vehicle asset missing its list price, fuel type or bijtelling
	 * category fails.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-001
	 */
	#[Override]
	public static function tables(): array {
		return [
			'Asset' => [
				'nl-asset-voertuig-fiscale-velden-compleet' => self::nlAssetVoertuigFiscaleVeldenCompleetRule(),
			],
		];

	}//end tables()

	/**
	 * The nl-asset-voertuig-fiscale-velden-compleet rule: its input derivation and decision table.
	 *
	 * @return array<string, mixed>
	 */
	private static function nlAssetVoertuigFiscaleVeldenCompleetRule(): array {
		return [
			'derive' => static fn (array $object): array => [
				'vehicle' => ((string)($object['category'] ?? '') === 'vehicle'),
				'listPriceRecorded' => self::fieldRecorded($object, 'listPrice'),
				'fuelTypeRecorded' => self::fieldRecorded($object, 'fuelType'),
				'taxCategoryRecorded' => self::fieldRecorded($object, 'companyCarTaxCategory'),
			],
			'table' => self::satisfiedTable(
				[
					['name' => 'vehicle', 'type' => 'boolean'],
					['name' => 'listPriceRecorded', 'type' => 'boolean'],
					['name' => 'fuelTypeRecorded', 'type' => 'boolean'],
					['name' => 'taxCategoryRecorded', 'type' => 'boolean'],
				],
				[
					['id' => 'vehicle-without-list-price', 'inputEntries' => ['true', 'false', '-', '-'], 'outputEntries' => [false]],
					['id' => 'vehicle-without-fuel-type', 'inputEntries' => ['true', '-', 'false', '-'], 'outputEntries' => [false]],
					['id' => 'vehicle-without-tax-category', 'inputEntries' => ['true', '-', '-', 'false'], 'outputEntries' => [false]],
				]
			),
		];

	}//end nlAssetVoertuigFiscaleVeldenCompleetRule()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/fleet-bijtelling/spec.md#REQ-FLEET-004
	 */
	#[Override]
	public static function seedSpec(): array {
		return [];
	}//end seedSpec()

	/**
	 * The `nl-bijtelling-auto-privegebruik` predicate (spec.md REQ-FLEET-004,
	 * design.md D5): vacuous when `assetAssignmentId` is null or either
	 * reference is dangling; else asserts cents-exact `Payslip.bijtelling ===
	 * recomputed monthly bijtelling` (REQ-FLEET-003's formula).
	 *
	 * @param array<string, mixed> $object The Payslip object.
	 * @param array<string, mixed> $context Evaluation context; reads `related.AssetAssignment.byId` / `related.Asset.byId`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/fleet-bijtelling/spec.md#REQ-FLEET-004
	 */
	private static function bijtellingMatchesFormula(array $object, array $context): bool {
		$assetAssignmentId = trim((string)($object['assetAssignmentId'] ?? ''));
		if ($assetAssignmentId === '') {
			// No company car covered this payslip's period -- out of scope
			// (vacuous pass).
			return true;
		}

		$assetAssignment = ($context['related']['AssetAssignment']['byId'][$assetAssignmentId] ?? null);
		if (is_array($assetAssignment) === false) {
			// Dangling reference -- a different, pre-existing class of
			// data-integrity problem, not this rule's job.
			return true;
		}

		$assetId = trim((string)($assetAssignment['assetId'] ?? ''));
		$asset = ($context['related']['Asset']['byId'][$assetId] ?? null);
		if (is_array($asset) === false) {
			// Dangling Asset reference -- same vacuous-on-dangling posture.
			return true;
		}

		$tables = self::tablesFor((string)($object['period'] ?? ''));
		if ($tables === null) {
			// No resolvable tax-year table for this payslip's period -- an
			// infra/traceability concern (nl-engine-table-version's job), not
			// this rule's arithmetic-consistency job. Vacuous pass.
			return true;
		}

		$expectedCents = self::monthlyBijtellingCents($asset, $assetAssignment, $tables);
		$recordedCents = self::cents($object['bijtelling'] ?? null);

		return $expectedCents === $recordedCents;
	}//end bijtellingMatchesFormula()

	/**
	 * The `nl-asset-voertuig-fiscale-velden-compleet` predicate
	 * (hrmq-asset-fleet-merge design.md D2, spec.md REQ-AST-001): violates
	 * when `category === "vehicle"` and any of `listPrice`/`fuelType`/
	 * `companyCarTaxCategory` is absent (null, missing, or an empty string).
	 * Vacuously satisfied for every non-`vehicle` category -- the three
	 * fields are meaningless there and are never required.
	 *
	 * @param array<string, mixed> $object The Asset object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-001
	 */
	private static function vehicleFiscalFieldsComplete(array $object): bool {
		if ((string)($object['category'] ?? '') !== 'vehicle') {
			return true;
		}

		foreach (['listPrice', 'fuelType', 'companyCarTaxCategory'] as $field) {
			if (self::filled(object: $object, field: $field) === false) {
				return false;
			}
		}

		return true;
	}//end vehicleFiscalFieldsComplete()

	/**
	 * Whether a field is present and holds a non-blank value.
	 *
	 * @param array<string, mixed> $object     The asset.
	 * @param string               $field The field name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-001
	 */
	private static function filled(array $object, string $field): bool {
		return array_key_exists($field, $object) === true && $object[$field] !== null && trim((string)$object[$field]) !== '';
	}//end filled()

	/**
	 * Load the versioned tax-year table for a Payslip's `period` (`YYYY-MM`
	 * -> `nl-{YYYY}`, the `PayrollRunService::generate()` `$tableId`
	 * convention), or null when unparseable/unavailable. Never throws --
	 * table-availability is `nl-engine-table-version`'s job, not this rule's.
	 *
	 * @param string $period Wage period (YYYY-MM).
	 *
	 * @return TaxTables|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TaxTables::load() is a pure value-object factory, the unguarded precedent of PayrollRunService and PayrollReproduceService.
	 */
	private static function tablesFor(string $period): ?TaxTables {
		if (preg_match('/^(\d{4})/', trim($period), $matches) !== 1) {
			return null;
		}

		try {
			return TaxTables::load('nl-' . $matches[1]);
		} catch (\Throwable $e) {
			return null;
		}

	}//end tablesFor()

	/**
	 * Re-derive the monthly bijtelling from an Asset + AssetAssignment
	 * (REQ-FLEET-003's formula, mirrored from `PayrollRunService::
	 * bijtellingCentsFor()`): `base = listPrice x standardPercent/100` for
	 * `companyCarTaxCategory: standard`, or the two-tier `evReducedCapped`
	 * blend; `monthlyBijtellingCents = max(0, round(base_cents / 12) -
	 * employeeContributionCents)`.
	 *
	 * @param array<string, mixed> $asset The referenced (category: vehicle) Asset.
	 * @param array<string, mixed> $assetAssignment The referenced AssetAssignment.
	 * @param TaxTables $tables The tax-year parameter set for this payslip's period.
	 *
	 * @return int The expected monthly bijtelling, in cents.
	 *
	 * @spec openspec/specs/fleet-bijtelling/spec.md#REQ-FLEET-003
	 */
	private static function monthlyBijtellingCents(array $asset, array $assetAssignment, TaxTables $tables): int {
		$listPrice = ($asset['listPrice'] ?? null);
		if (is_numeric($listPrice) === false) {
			return 0;
		}

		$listPriceCents = self::cents($listPrice);

		// The 2026 rate/cap: sourced from `nl-2026.json`'s
		// bijtellingPrivegebruikAuto group (REQ-FLEET-002). The check
		// re-derives from the SAME versioned table data the engine reads, via
		// TaxTables -- never a duplicated literal.
		$bijtelling = $tables->bijtellingPrivegebruikAuto();
		$standardPercent = $bijtelling['standardPercent'];

		// Default: the flat standard-percentage bijtelling. The capped-EV
		// category below overrides it; both branches are pure arithmetic, so
		// initialising here is equivalent to the former if/else.
		$baseCents = (($listPriceCents * $standardPercent) / 100);

		if ((string)($asset['companyCarTaxCategory'] ?? '') === 'evReducedCapped') {
			$cap = $bijtelling['evReducedCataloguswaardeCapCents'];
			$baseCents = ((min($listPriceCents, $cap) * $bijtelling['evReducedPercent']) / 100);
			$baseCents += ((max(0, ($listPriceCents - $cap)) * $standardPercent) / 100);
		}

		$employeeContributionCents = self::cents($assetAssignment['employeeContribution'] ?? 0);

		return max(0, ((int)round($baseCents / 12)) - $employeeContributionCents);
	}//end monthlyBijtellingCents()

	/**
	 * Whether a field is present, non-null and not blank.
	 *
	 * @param array<string, mixed> $object     The Asset.
	 * @param string               $field The field name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function fieldRecorded(array $object, string $field): bool {
		return array_key_exists($field, $object) === true && $object[$field] !== null && trim((string)$object[$field]) !== '';

	}//end fieldRecorded()

	/**
	 * The vehicle fiscal-fields closure from before its table, which
	 * NlFleetTableParityTest checks the table against. Not registered, and
	 * removed after the OpenRegister audit run confirms the table.
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-001
	 */
	public static function legacyChecks(): array {
		return [
			'Asset' => [
				'nl-asset-voertuig-fiscale-velden-compleet' => static fn (array $object): bool => self::vehicleFiscalFieldsComplete($object),
			],
		];

	}//end legacyChecks()

}//end class
