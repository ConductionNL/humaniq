<?php

/**
 * NL Payroll Check Provider
 *
 * Executable checks for the Dutch payroll / loonheffingen sub-domain of the
 * payroll corpus (lib/Standards/rules/payroll.json). Maps the machine-checkable
 * NL wage-tax, social-insurance, minimum-wage, vakantiebijslag, WKR, anoniemen-
 * tarief and 30%-ruling rules onto the Payslip / Employee / EmploymentContract
 * object types, plus the global payroll-to-GL reconciliation and withholding-
 * liability-clearing controls on PayrollRun and the EU A1 posted-worker rule on
 * Employee. Each predicate is side-effect free and decides compliance from the
 * structured fields declared in lib/Settings/register.d/hr-objects.json; the
 * seedObjects() samples satisfy every predicate keyed to their type.
 *
 * The Employee rules live in two sibling providers as decision tables
 * (rules-onto-or-decision-tables): NlEmployeeDocumentChecks (ID-copy and
 * loonheffingenverklaring retention, the A1 certificate) and
 * NlThirtyPercentRulingChecks (the 30%-ruling); the Employee seed stays here
 * with the other payroll samples.
 *
 * The three EmploymentContract rules (Awf tariff, minimum hourly wage,
 * contracted hours) and the withholding-liability clearing on PayrollRun are
 * declared here as decision tables too (tables()); their closures stay as
 * contractChecks() and legacyChecks(), the oracle NlPayrollTableParityTest
 * compares with. The GL reconciliation recomputes the run totals and
 * compares cents, so it stays a closure.
 *
 * Nine Payslip rules live in sibling providers as decision tables:
 * NlPayslipWithholdingChecks (loonheffing, volksverzekeringen,
 * werknemersverzekeringen, both Zvw rates) and NlPayslipStatementChecks
 * (anoniementarief, the two WKR rules, the loonstrook content). The Awf
 * hours review, the vakantiebijslag reservation and the 30%-exemption
 * amount recompute a figure and compare, so they stay closures here.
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
 * @spec openspec/specs/hrm-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use OCA\Humaniq\Payroll\AwfHoursReview;
use OCA\Humaniq\Payroll\AwfTariffResolver;
use OCA\Humaniq\Payroll\TaxTables;
use OCA\Humaniq\Support\RoundsToCents;
use Override;

/**
 * Dutch payroll / loonheffingen + global GL-control + EU A1 executable checks.
 *
 * @spec openspec/specs/hrm-rule-engine/spec.md
 */
final class NlPayrollChecks implements CheckProvider, ProvidesTables, SeedsObjects {
	use BuildsSatisfiedTables;
	use PayrollSampleFields;
	use NlPayrollSeedRows;
	use ReadsRecordedFields;
	use RoundsToCents;

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-006
	 */
	#[Override]
	public static function checks(): array {
		return [
			'Payslip' => [...self::payslipWithholdingChecks(), ...self::payslipStatementChecks()],
			'PayrollRun' => self::payrollRunChecks(),
		];

	}//end checks()

	/**
	 * {@inheritDoc}
	 *
	 * EmploymentContract: the recorded Awf tariff is the one the contract
	 * implies; a numeric hourly wage of at least EUR 14,71; a numeric, positive
	 * weekly hours figure with a numeric hourly wage. PayrollRun: a posted or
	 * paid run has its withholdings cleared, with a numeric zero balance.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	#[Override]
	public static function tables(): array {
		return [
			'EmploymentContract' => self::employmentContractTables(),
			'PayrollRun' => self::payrollRunTables(),
		];
	}//end tables()

	/**
	 * The decision-table checks of the EmploymentContract schema.
	 *
	 * @return array<string, array{derive: callable, table: array<string, mixed>}>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function employmentContractTables(): array {
		return [
			// Wfsv (Wab), Handboek Loonheffingen 2026 par. 7.2 — the applied Awf tariff matches the contract.
			'nl-awf-laag-hoog-tarief' => self::ruleNlAwfLaagHoogTarief(),
			// WML art. 8 — from 1 Jan 2026 the minimum hourly wage is EUR 14,71 (21+).
			'nl-minimumloon-2026' => self::ruleNlMinimumloon2026(),
			// Wet invoering minimumuurloon — contracted hours are a positive number, beside an hourly wage.
			'nl-minimumuurloon-wet' => self::ruleNlMinimumuurloonWet(),
		];
	}//end employmentContractTables()

	/**
	 * The derivation and decision table of rule nl-awf-laag-hoog-tarief. Wfsv (Wab), Handboek Loonheffingen 2026 par. 7.2 — the applied Awf tariff matches the contract.
	 *
	 * @return array{derive: callable, table: array<string, mixed>}
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function ruleNlAwfLaagHoogTarief(): array {
		return [
			'derive' => static fn (array $object): array => ['tariffRecorded' => self::present($object, 'awfTariff'), 'tariffAsExpected' => ((string)($object['awfTariff'] ?? '') === self::expectedAwfTariff($object))],
			'table' => self::satisfiedTable(
				[['name' => 'tariffRecorded', 'type' => 'boolean'], ['name' => 'tariffAsExpected', 'type' => 'boolean']],
				[
					['id' => 'awf-tariff-missing', 'inputEntries' => ['false', '-'], 'outputEntries' => [false]],
					['id' => 'awf-tariff-not-the-contracts', 'inputEntries' => ['true', 'false'], 'outputEntries' => [false]],
				]
			),
		];
	}//end ruleNlAwfLaagHoogTarief()

	/**
	 * The derivation and decision table of rule nl-minimumloon-2026. WML art. 8 — from 1 Jan 2026 the minimum hourly wage is EUR 14,71 (21+).
	 *
	 * @return array{derive: callable, table: array<string, mixed>}
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function ruleNlMinimumloon2026(): array {
		return [
			'derive' => static fn (array $object): array => ['wageRecorded' => self::numeric($object, 'hourlyWage'), 'hourlyWage' => (float)($object['hourlyWage'] ?? 0)],
			'table' => self::satisfiedTable(
				[['name' => 'wageRecorded', 'type' => 'boolean'], ['name' => 'hourlyWage', 'type' => 'number']],
				[
					['id' => 'hourly-wage-missing', 'inputEntries' => ['false', '-'], 'outputEntries' => [false]],
					['id' => 'hourly-wage-below-minimum', 'inputEntries' => ['true', '< 14.71'], 'outputEntries' => [false]],
				]
			),
		];
	}//end ruleNlMinimumloon2026()

	/**
	 * The derivation and decision table of rule nl-minimumuurloon-wet. Wet invoering minimumuurloon — contracted hours are a positive number, beside an hourly wage.
	 *
	 * @return array{derive: callable, table: array<string, mixed>}
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function ruleNlMinimumuurloonWet(): array {
		return [
			'derive' => static fn (array $object): array => ['hoursRecorded' => self::numeric($object, 'hoursPerWeek'), 'hoursPerWeek' => (float)($object['hoursPerWeek'] ?? 0), 'wageRecorded' => self::numeric($object, 'hourlyWage')],
			'table' => self::satisfiedTable(
				[['name' => 'hoursRecorded', 'type' => 'boolean'], ['name' => 'hoursPerWeek', 'type' => 'number'], ['name' => 'wageRecorded', 'type' => 'boolean']],
				[
					['id' => 'contracted-hours-missing', 'inputEntries' => ['false', '-', '-'], 'outputEntries' => [false]],
					['id' => 'contracted-hours-not-positive', 'inputEntries' => ['true', '<= 0', '-'], 'outputEntries' => [false]],
					['id' => 'hourly-wage-missing', 'inputEntries' => ['-', '-', 'false'], 'outputEntries' => [false]],
				]
			),
		];
	}//end ruleNlMinimumuurloonWet()

	/**
	 * The decision-table checks of the PayrollRun schema.
	 *
	 * @return array<string, array{derive: callable, table: array<string, mixed>}>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function payrollRunTables(): array {
		return [
			// Liability-clearing control — a posted or paid run carries a zero residual withholding liability.
			'xc-withholding-liability-clearing' => [
				'derive' => static fn (array $object): array => [
					'posted' => self::isGlPosted($object),
					'cleared' => (($object['withholdingsClearedToZero'] ?? false) === true),
					'balanceRecorded' => self::numeric($object, 'withholdingLiabilityBalance'),
					'balanceCents' => (int)round(((float)($object['withholdingLiabilityBalance'] ?? 0)) * 100),
				],
				'table' => self::satisfiedTable(
					[['name' => 'posted', 'type' => 'boolean'], ['name' => 'cleared', 'type' => 'boolean'], ['name' => 'balanceRecorded', 'type' => 'boolean'], ['name' => 'balanceCents', 'type' => 'number']],
					[
						['id' => 'withholdings-not-cleared', 'inputEntries' => ['true', 'false', '-', '-'], 'outputEntries' => [false]],
						['id' => 'liability-balance-missing', 'inputEntries' => ['true', '-', 'false', '-'], 'outputEntries' => [false]],
						['id' => 'liability-balance-not-zero', 'inputEntries' => ['true', '-', '-', '!= 0'], 'outputEntries' => [false]],
					]
				),
			],
		];
	}//end payrollRunTables()

	/**
	 * Payslip checks on the withheld loonheffing and the insurance premiums.
	 *
	 * @return array<string, callable>
	 */
	private static function payslipWithholdingChecks(): array {
		return [
			// Handboek Loonheffingen 2026 par. 7.2.3 — a low-premium employee on 30
			// contracted hours a week or less, paid more than 30% above the contract
			// this year so far, is heading for the review (filings-premium-differentiation).
			'nl-awf-herziening-uren-signaal' => self::awfHoursWithinLine(...),
		];

	}//end payslipWithholdingChecks()

	/**
	 * Payslip checks on the applied rates, the reservations and the statement content.
	 *
	 * @return array<string, callable>
	 */
	private static function payslipStatementChecks(): array {
		return [
			// WML art. 15 — vakantiebijslag is at least 8% of gross, and the reserved
			// amount reconciles to that rate applied to the gross pay (to the cent).
			'nl-vakantiebijslag-8procent' => self::vakantiebijslagReserved(...),
			// Wet LB 1964 art. 31a (aftopping WNT-norm) — the recorded 30%-ruling
			// exemption re-derives cents-exact from the WNT-capped formula
			// (30-procent-regeling): the NUMERIC enforcement the boolean-only
			// nl-30-regeling-aftoppingsgrens never provided.
			'nl-30-regeling-aftoppingsgrens-bedrag' => self::thirtyPercentExemptionMatchesFormula(...),
		];

	}//end payslipStatementChecks()

	/**
	 * EmploymentContract checks: the Awf tariff and the statutory minimum wage.
	 *
	 * @return array<string, callable>
	 */
	private static function contractChecks(): array {
		return [
			// Wfsv (Wab), Handboek Loonheffingen 2026 par. 7.2 — the Awf low tariff applies
			// to permanent written contracts and signed BBL contracts without an
			// uitzendbeding; every other contract takes the high tariff. The applied
			// tariff must match (the under-21 hours exception is per period, on the payslip).
			'nl-awf-laag-hoog-tarief' => self::awfTariffMatches(...),
			// WML art. 8 — from 1 Jan 2026 the statutory minimum hourly wage is EUR 14,71
			// for employees aged 21+; the contract hourly wage must meet it.
			'nl-minimumloon-2026' => self::minimumHourlyWageMet(...),
			// Wet invoering minimumuurloon — a single hourly minimum applies; weekly/monthly
			// minimums derive from it, so contracted hours must be a positive number.
			'nl-minimumuurloon-wet' => self::contractedHoursPositive(...),
		];

	}//end contractChecks()

	/**
	 * PayrollRun checks: the GL reconciliation and the liability clearing.
	 *
	 * @return array<string, callable>
	 */
	private static function payrollRunChecks(): array {
		return [
			// Payroll-to-GL control — the GL liability/expense postings reconcile to the
			// run totals: expense = gross + employer charges; liability = gross + charges − net.
			// Scoped to posted/paid runs (payroll-core-engine): a draft/approved run has no
			// GL postings yet by definition, so checking it would be a false positive —
			// never surfaced before because the only seeded run is `posted`.
			'xc-payroll-gl-reconciliation' => self::glPostingsReconcile(...),
		];

	}//end payrollRunChecks()

	/**
	 * Whether the vakantiebijslag rate is at least 8% and the reserve matches it.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function vakantiebijslagReserved(array $object): bool {
		return self::numeric($object, 'vakantiegeldRate')
			&& ((float)$object['vakantiegeldRate']) >= 8.0
			&& self::centsEqual((float)($object['vakantiegeldReserved'] ?? 0), (((float)($object['grossPay'] ?? 0)) * ((float)$object['vakantiegeldRate']) / 100));

	}//end vakantiebijslagReserved()

	/**
	 * Whether the contract carries the Awf tariff its terms call for.
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return bool
	 */
	private static function awfTariffMatches(array $object): bool {
		return self::present($object, 'awfTariff')
			&& ((string)$object['awfTariff'] === self::expectedAwfTariff($object));

	}//end awfTariffMatches()

	/**
	 * Whether the contract hourly wage meets the 2026 statutory minimum.
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return bool
	 */
	private static function minimumHourlyWageMet(array $object): bool {
		return self::numeric($object, 'hourlyWage')
			&& ((float)$object['hourlyWage']) >= 14.71;

	}//end minimumHourlyWageMet()

	/**
	 * Whether the contract has positive contracted hours and an hourly wage.
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return bool
	 */
	private static function contractedHoursPositive(array $object): bool {
		return self::numeric($object, 'hoursPerWeek')
			&& ((float)$object['hoursPerWeek']) > 0.0
			&& self::numeric($object, 'hourlyWage');

	}//end contractedHoursPositive()

	/**
	 * Whether a posted run's GL postings reconcile to its totals.
	 *
	 * @param array<string, mixed> $object The PayrollRun.
	 *
	 * @return bool
	 */
	private static function glPostingsReconcile(array $object): bool {
		return self::isGlPosted($object) === false
			|| (self::numeric($object, 'glExpensePosted')
			&& self::numeric($object, 'glLiabilityPosted')
			&& self::centsEqual((float)$object['glExpensePosted'], (((float)($object['totalGross'] ?? 0)) + ((float)($object['totalEmployerCharges'] ?? 0))))
			&& self::centsEqual((float)$object['glLiabilityPosted'], (((float)($object['totalGross'] ?? 0)) + ((float)($object['totalEmployerCharges'] ?? 0)) - ((float)($object['totalNet'] ?? 0)))));

	}//end glPostingsReconcile()

	/**
	 * Whether a posted run's withholding liability is cleared to zero.
	 *
	 * @param array<string, mixed> $object The PayrollRun.
	 *
	 * @return bool
	 */
	private static function withholdingLiabilityCleared(array $object): bool {
		return self::isGlPosted($object) === false
			|| ((($object['withholdingsClearedToZero'] ?? false) === true)
			&& self::numeric($object, 'withholdingLiabilityBalance')
			&& self::centsEqual((float)$object['withholdingLiabilityBalance'], 0.0));

	}//end withholdingLiabilityCleared()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md
	 */
	#[Override]
	public static function seedSpec(): array {
		return [];
	}//end seedSpec()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 *
	 * @spec exclude Seed samples the standards self-test runs its checks against; no behavioural requirement.
	 */
	#[Override]
	public static function seedObjects(): array {
		return [
			'Employee'           => [array_merge(self::seedEmployee(), self::seedNeutralEmployee())],
			'EmploymentContract' => [self::seedContract()],
			'Payslip'            => [array_merge(self::seedPayslip(), self::seedNeutralPayslip())],
			'PayrollRun'         => [self::seedPayrollRun()],
		];
	}//end seedObjects()

	/**
	 * Whether a PayrollRun has reached the GL-posting stage (posted/paid) —
	 * the applicability scope of the xc-payroll-gl-reconciliation and
	 * xc-withholding-liability-clearing controls (payroll-core-engine: draft
	 * engine runs have no GL postings yet by definition).
	 *
	 * @param array<string, mixed> $object The PayrollRun.
	 *
	 * @return bool
	 */
	private static function isGlPosted(array $object): bool {
		return in_array((string)($object['status'] ?? ''), ['posted', 'paid'], true);
	}//end isGlPosted()

	/**
	 * The Awf tariff a contract should carry: the shared resolution
	 * (filings-premium-differentiation D1), low for a permanent written
	 * contract and a signed BBL contract, high otherwise.
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return string 'low' or 'high'.
	 *
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-101
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The pure Awf helpers are static by design.
	 */
	private static function expectedAwfTariff(array $object): string {
		return AwfTariffResolver::contractTariff($object);

	}//end expectedAwfTariff()

	/**
	 * Whether a payslip stays inside the extra-hours line: anything but a
	 * reviewable low payslip with year-to-date figures passes.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The pure Awf helpers are static by design.
	 */
	private static function awfHoursWithinLine(array $object): bool {
		if ((string)($object['awfTariff'] ?? '') !== 'low'
			|| in_array((string)($object['awfTariffBasis'] ?? ''), AwfTariffResolver::REVIEWABLE_BASES, true) === false
			|| self::numeric($object, 'awfContractHoursYearToDate') === false
		) {
			return true;
		}

		return AwfHoursReview::exceeds(
			[
				'contract' => (float)$object['awfContractHoursYearToDate'],
				'averageHoursPerWeek' => (int)($object['awfAverageContractHoursPerWeek'] ?? 0),
				'overrunPercent' => (int)($object['awfOverrunPercentYearToDate'] ?? 0),
			]
		) === false;

	}//end awfHoursWithinLine()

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
	 * The `nl-30-regeling-aftoppingsgrens-bedrag` predicate (30-procent-regeling
	 * REQ-30P-004): vacuous when `thirtyPercentRulingExemption` is null. Else
	 * resolves the referenced Employee via `$context['payroll']
	 * ['employeesById']` (the `fleet.carAssignmentsById` precedent), re-derives
	 * `min(grossPay, dertigProcentRegeling.aftoppingsgrens.maand) ×
	 * employee.thirtyPercentRulingRate / 100` from the SAME versioned table the
	 * engine reads (via `TaxTables`, never a duplicated literal), and flags a
	 * cents-mismatch against the recorded amount. Vacuous on a dangling employee
	 * reference or a non-resolvable tax-year table (the `NlFleetChecks`
	 * vacuous-on-dangling posture).
	 *
	 * @param array<string, mixed> $object The Payslip object.
	 * @param array<string, mixed> $context Evaluation context; reads `payroll.employeesById`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-004
	 */
	private static function thirtyPercentExemptionMatchesFormula(array $object, array $context): bool {
		if (($object['thirtyPercentRulingExemption'] ?? null) === null) {
			// No 30%-ruling exemption recorded on this payslip — out of scope.
			return true;
		}

		$employeeId = trim((string)($object['employeeId'] ?? ''));
		$employee = ($context['payroll']['employeesById'][$employeeId] ?? null);
		if (is_array($employee) === false) {
			// Dangling employee reference — a different data-integrity problem,
			// not this rule's job (NlFleetChecks vacuous-on-dangling posture).
			return true;
		}

		$rate = ($employee['thirtyPercentRulingRate'] ?? null);
		if (is_numeric($rate) === false) {
			return true;
		}

		$tables = self::tablesFor((string)($object['period'] ?? ''));
		if ($tables === null) {
			// No resolvable tax-year table — nl-engine-table-version's concern,
			// not this arithmetic-consistency rule's. Vacuous.
			return true;
		}

		$capCents = $tables->dertigProcentRegeling()['aftoppingsgrensMaandCents'];
		$grossCents = self::cents($object['grossPay'] ?? null);
		$expectedCents = (int)round((min($grossCents, $capCents) * ((float)$rate)) / 100);
		$recordedCents = self::cents($object['thirtyPercentRulingExemption'] ?? null);

		return $expectedCents === $recordedCents;
	}//end thirtyPercentExemptionMatchesFormula()

	/**
	 * Load the versioned tax-year table for a Payslip's `period` (`YYYY-MM` ->
	 * `nl-{YYYY}`, the `NlFleetChecks::tablesFor()` precedent), or null when
	 * unparseable/unavailable. Never throws.
	 *
	 * @param string $period Wage period (YYYY-MM).
	 *
	 * @return TaxTables|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TaxTables::load() is a pure value-object factory method — the same unguarded precedent NlFleetChecks::tablesFor() and PayrollRunService already use.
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
	 * The contract closures and the liability-clearing closure as registered
	 * before tables(); NlPayrollTableParityTest compares the tables with them.
	 * The engine does not register them.
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 */
	public static function legacyChecks(): array {
		return [
			'EmploymentContract' => self::contractChecks(),
			'PayrollRun' => ['xc-withholding-liability-clearing' => self::withholdingLiabilityCleared(...)],
		];

	}//end legacyChecks()
}//end class
