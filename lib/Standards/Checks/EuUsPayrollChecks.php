<?php

/**
 * EU/US Payroll Check Provider
 *
 * Executable checks for the German (Lohnsteuer + Sozialversicherung), French
 * (DSN + URSSAF) and United-States (FICA/FUTA/income-tax + deposits + year-end
 * reporting) sub-domains of the payroll corpus (lib/Standards/rules/payroll.json).
 * Each rule is jurisdiction-gated by the RuleEngine, so these predicates only
 * fire when the audit/guard runs with the matching country context; they are
 * dormant (never evaluated) under the default NL context.
 *
 * The checks map onto the Payslip / Employee / EmploymentContract / PayrollRun /
 * LoonaangifteFiling object types and decide compliance from the structured
 * fields declared in lib/Settings/register.d/hr-objects.json. The seedObjects()
 * samples are fully cross-compliant: each one satisfies the NL + EU + global
 * rules that apply under the default NL audit AND the DE/FR/US rules that apply
 * under their own jurisdiction context, so every audit jurisdiction reports zero
 * violations.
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

use Override;

/**
 * German + French + US payroll, social-security, filing and reporting checks.
 *
 * @spec openspec/specs/hrm-rule-engine/spec.md
 */
final class EuUsPayrollChecks implements CheckProvider, SeedsObjects {
	use PayrollSampleFields;

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md
	 */
	#[Override]
	public static function checks(): array {
		return [
			'Payslip' => self::payslipChecks(),
			'Employee' => self::employeeChecks(),
			'EmploymentContract' => self::contractChecks(),
			'LoonaangifteFiling' => self::filingChecks(),
			'PayrollRun' => [],
		];

	}//end checks()

	/**
	 * DE/FR/US Payslip-level checks (withholding presence + statutory rates +
	 * mandatory bulletin/payslip content).
	 *
	 * @return array<string, callable>
	 */
	private static function payslipChecks(): array {
		return [...self::germanPayslipChecks(), ...self::usPayslipChecks(), ...self::frenchPayslipChecks()];

	}//end payslipChecks()

	/**
	 * German Payslip checks: Lohnsteuer, Soli, Kirchensteuer and the SV rates and caps.
	 *
	 * @return array<string, callable>
	 */
	private static function germanPayslipChecks(): array {
		return [
			// EStG §38 — Lohnsteuer is withheld at each payment.
			'de-lohnsteuer-einbehalt' => self::lohnsteuerWithheld(...),
			// SolzG §3-4 — Soli is 5,5% of the Lohnsteuer where the Freigrenze is exceeded.
			'de-solidaritaetszuschlag' => self::solidaritaetszuschlagMatches(...),
			// KiStG / EStG §51a — Kirchensteuer is 8% or 9% of the Lohnsteuer for members.
			'de-kirchensteuer' => self::kirchensteuerMatches(...),
			// SGB VI §158 — RV 2026 rate 18,6% shared 9,3% / 9,3%.
			'de-rv-beitragssatz-2026' => self::rentenversicherungRatesMatch(...),
			// SGB V §241 — KV 2026 general base rate 14,6%.
			'de-kv-beitragssatz-2026' => static fn (array $object): bool => self::rate($object, 'kvBaseRate', 14.6),
			// SGB III §341 — AV 2026 rate 2,6%.
			'de-av-beitragssatz-2026' => static fn (array $object): bool => self::rate($object, 'avRate', 2.6),
			// SGB XI §55 — PV 2026 base rate 3,6%.
			'de-pv-beitragssatz-2026' => static fn (array $object): bool => self::rate($object, 'pvBaseRate', 3.6),
			// SVRechGrößen 2026 — RV/AV BBG EUR 8.450/month: contribution base is capped.
			'de-bbg-rv-av-2026' => self::rvAvBaseCapped(...),
			// SVRechGrößen 2026 — KV/PV BBG EUR 5.812,50/month: KV/PV base is capped.
			'de-bbg-kv-pv-2026' => self::kvPvBaseCapped(...),
		];

	}//end germanPayslipChecks()

	/**
	 * US Payslip checks: FICA, Medicare and federal income-tax withholding.
	 *
	 * @return array<string, callable>
	 */
	private static function usPayslipChecks(): array {
		return [
			// IRC §3101(a) — employee Social Security (OASDI) rate 6,2%.
			'us-fica-social-security' => static fn (array $object): bool => self::rate($object, 'ficaSsRate', 6.2),
			// SSA 2026 wage base USD 184.500 — OASDI taxable wage is capped.
			'us-social-security-wage-base-2026' => self::socialSecurityWageBaseCapped(...),
			// IRC §3101(b)(1) — employee Medicare rate 1,45%.
			'us-fica-medicare' => static fn (array $object): bool => self::rate($object, 'medicareRate', 1.45),
			// IRC §3101(b)(2) — additional 0,9% Medicare is a boolean applicability flag.
			'us-additional-medicare-tax' => self::additionalMedicareFlagged(...),
			// IRC §3402 — federal income tax is withheld (a non-negative amount present).
			'us-federal-income-tax-withholding' => self::federalIncomeTaxWithheld(...),
		];

	}//end usPayslipChecks()

	/**
	 * French Payslip checks: cotisations, PAS, réduction générale and the bulletin mentions.
	 *
	 * @return array<string, callable>
	 */
	private static function frenchPayslipChecks(): array {
		return [
			// CSS art. L241-1 — URSSAF cotisations on the gross assiette.
			'fr-urssaf-cotisations' => self::cotisationsPresent(...),
			// CGI art. 204A — PAS applied at the administration-transmitted rate.
			'fr-prelevement-a-la-source' => self::prelevementMatchesRate(...),
			// CSS art. L241-13 — réduction générale is a boolean applicability flag.
			'fr-reduction-generale' => self::reductionGeneraleFlagged(...),
			// Code du travail art. R3243-1 — mandatory bulletin mentions present.
			'fr-bulletin-de-paie-mentions' => self::bulletinMentionsComplete(...),
			// Arrêté 31/01/2023 — the montant net social is displayed.
			'fr-montant-net-social' => static fn (array $object): bool => self::numeric($object, 'montantNetSocial'),
		];

	}//end frenchPayslipChecks()

	/**
	 * DE/US Employee-level checks (ELStAM, W-4, I-9, new-hire reporting).
	 *
	 * @return array<string, callable>
	 */
	private static function employeeChecks(): array {
		return [
			// EStG §39e — ELStAM retrieved and a Steuerklasse applied.
			'de-elstam-abruf' => self::elstamRetrieved(...),
			// IRS Form W-4 — a W-4 is on file (or the default highest withholding applies).
			'us-w4-on-file' => static fn (array $object): bool => (($object['w4OnFile'] ?? false) === true),
			// IRCA / Form I-9 — work eligibility verified within 3 business days of start.
			'us-i9-verification' => static fn (array $object): bool => (($object['i9VerifiedWithinThreeDays'] ?? false) === true),
			// PRWORA — the new hire is reported to the state Directory within 20 days of hire.
			'us-new-hire-reporting' => self::newHireReportedInTime(...),
		];

	}//end employeeChecks()

	/**
	 * DE/FR/US EmploymentContract-level checks (minimum wage, working-time
	 * documentation, overtime, DPAE, Minijob flat-rate).
	 *
	 * @return array<string, callable>
	 */
	private static function contractChecks(): array {
		return [
			// MiLoG §1 — DE minimum wage 2026 EUR 13,90/hour shall not be undercut.
			'de-mindestlohn-2026' => self::hourlyWageAtLeast(13.90),
			// MiLoG §17 — daily working time documented for §17 sectors/Minijobs.
			'de-mindestlohn-arbeitszeit-doku' => self::workingTimeDocumentedWhereRequired(...),
			// SGB IV §8 — a Minijob uses flat-rate contributions; the flag must be consistent.
			'de-minijob-pauschale' => self::minijobFlatRateFlagged(...),
			// Code du travail art. L3231-2 — FR SMIC 2026 ~EUR 11,88/hour minimum.
			'fr-smic-2026' => self::hourlyWageAtLeast(11.88),
			// FLSA §206 — US federal minimum wage USD 7,25/hour (or higher state minimum).
			'us-flsa-minimum-wage' => self::hourlyWageAtLeast(7.25),
			// FLSA §207 — non-exempt overtime at ≥1,5× the regular rate.
			'us-flsa-overtime' => self::overtimeMultiplierMet(...),
			// Code du travail art. L1221-10 — DPAE filed in the 8 days before the hire.
			'fr-dpae' => static fn (array $object): bool => (($object['dpaeFiledBeforeStart'] ?? false) === true),
		];

	}//end contractChecks()

	/**
	 * DE/FR/US LoonaangifteFiling-level checks (filing windows, deposit schedules,
	 * year-end statements, retention).
	 *
	 * @return array<string, callable>
	 */
	private static function filingChecks(): array {
		return [
			...self::germanFilingChecks(),
			...self::frenchFilingChecks(),
			...self::usQuarterlyAndDepositChecks(),
			...self::usYearEndChecks(),
		];

	}//end filingChecks()

	/**
	 * German filing checks: Lohnsteuer-Anmeldung, Bescheinigung, DEÜV and Beitragsnachweis.
	 *
	 * @return array<string, callable>
	 */
	private static function germanFilingChecks(): array {
		return [
			// EStG §41a Abs. 1 — Lohnsteuer-Anmeldung filed electronically by the deadline.
			'de-lohnsteuer-anmeldung' => self::forFilingType('lohnsteuer-anmeldung', self::filedElectronicallyByDeadline(...)),
			// EStG §41a Abs. 2 — Anmeldungszeitraum derived from prior-year liability thresholds.
			'de-lohnsteuer-anmeldungszeitraum' => self::forFilingType('lohnsteuer-anmeldung', self::anmeldungszeitraumMatches(...)),
			// LStDV §4 Abs. 2 Nr. 8 / AO §147 — Lohnkonto retained until end of the 6th year.
			'de-lohnkonto-aufbewahrung' => self::forFilingType('lohnsteuer-anmeldung', self::retainedFor(6)),
			// EStG §41b — Lohnsteuerbescheinigung transmitted after year-end / on termination.
			'de-lohnsteuerbescheinigung' => self::forFilingType('lohnsteuerbescheinigung', self::furnishedToRecipient(...)),
			// SGB IV §28a — DEÜV-Meldung transmitted electronically.
			'de-sozialversicherung-meldepflicht' => self::forFilingType('deuv-meldung', self::filedElectronically(...)),
			// SGB IV §28e — full Gesamtsozialversicherungsbeitrag paid (a paid date present).
			'de-sv-gesamtbeitrag-abfuehren' => self::forFilingType('beitragsnachweis', self::paid(...)),
			// SGB IV §23 Abs. 1 — contributions paid on or before the due date.
			'de-sv-faelligkeit' => self::forFilingType('beitragsnachweis', self::paidByDeadline(...)),
			// SGB IV §28f Abs. 3 — Beitragsnachweis transmitted by the deadline.
			'de-beitragsnachweis' => self::forFilingType('beitragsnachweis', self::filedElectronicallyByDeadline(...)),
		];

	}//end germanFilingChecks()

	/**
	 * French filing checks: the monthly and event DSN and the bulletin retention.
	 *
	 * @return array<string, callable>
	 */
	private static function frenchFilingChecks(): array {
		return [
			// CSS art. L133-5-3 — monthly DSN transmitted electronically.
			'fr-dsn-mensuelle' => self::forFilingType('dsn', self::filedElectronicallyForMonth(...)),
			// CSS art. R243-6 — DSN + payment by the deadline.
			'fr-dsn-echeance' => self::forFilingType('dsn', self::submittedByDeadline(...)),
			// DSN signalements — event signals within 5 working days.
			'fr-dsn-evenementielle' => self::forFilingType('dsn', self::eventSignalledInTime(...)),
			// Code du travail art. L3243-4 — bulletin duplicate retained 5 years.
			'fr-bulletin-conservation' => self::forFilingType('dsn', self::retainedFor(5)),
		];

	}//end frenchFilingChecks()

	/**
	 * US filing checks: the quarterly Form 941 and the deposit schedules.
	 *
	 * @return array<string, callable>
	 */
	private static function usQuarterlyAndDepositChecks(): array {
		return [
			// IRS Form 941 — quarterly return filed by the deadline for a quarterly tijdvak.
			'us-form-941-quarterly' => self::forFilingType('form-941', self::submittedOnTimeForTijdvak('quarter')),
			// IRS Pub. 15 — deposit schedule is monthly ≤USD 50.000 lookback, else semiweekly.
			'us-deposit-schedule-lookback' => self::forFilingType('deposit', self::depositScheduleMatches(...)),
			// Treas. Reg. §31.6302-1 (monthly) — monthly depositor deposits by the deadline.
			'us-deposit-monthly' => self::forFilingType('deposit', self::monthlyDepositOnTime(...)),
			// Treas. Reg. §31.6302-1 (semiweekly) — semiweekly depositor uses the semiweekly tijdvak.
			'us-deposit-semiweekly' => self::forFilingType('deposit', self::semiweeklyDepositPeriod(...)),
			// Treas. Reg. §31.6302-1 (one-day) — ≥USD 100.000 liability deposited next day.
			'us-deposit-100k-next-day' => self::forFilingType('deposit', self::largeLiabilityDepositedNextDay(...)),
			// Treas. Reg. §31.6302-1(h) — federal deposits made via EFTPS (electronic).
			'us-eftps-deposit' => self::forFilingType('deposit', self::filedElectronically(...)),
		];

	}//end usQuarterlyAndDepositChecks()

	/**
	 * US filing checks: FUTA, the W-2/W-3 statements and the record retention.
	 *
	 * @return array<string, callable>
	 */
	private static function usYearEndChecks(): array {
		return [
			// IRC §3301 / Form 940 — FUTA reported annually (a yearly filing by the deadline).
			'us-futa-form-940' => self::forFilingType('form-940', self::submittedOnTimeForTijdvak('year')),
			// IRC §3302 — FUTA state-credit is a numeric accumulated-liability driven filing.
			'us-futa-state-credit' => self::forFilingType('form-940', self::accumulatedLiabilityNumeric(...)),
			// Form 940 instructions — FUTA deposited quarterly once liability exceeds USD 500.
			'us-futa-deposit-500' => self::forFilingType('form-940', self::futaLiabilityDeposited(...)),
			// IRC §6051 / W-2 — furnished to the employee by the deadline (Jan 31).
			'us-form-w2-to-employee' => self::forFilingType('form-w2', self::datedByDeadline('furnishedToRecipientDate')),
			// IRC §6051 / W-3 — Copy A + W-3 filed with the SSA by the deadline.
			'us-form-w2-w3-to-ssa' => self::forFilingType('form-w2', self::datedByDeadline('filedWithAuthorityDate')),
			// Treas. Reg. §301.6011-2 — ≥10 returns must be e-filed.
			'us-w2-efile-threshold' => self::forFilingType('form-w2', self::manyReturnsFiledElectronically(...)),
			// Treas. Reg. §31.6001-1 — employment-tax records retained at least 4 years.
			'us-payroll-record-retention-irc' => self::forFilingType('form-941', self::retainedFor(4)),
			// 29 CFR §516.5 (FLSA) — payroll records retained at least 3 years.
			'us-flsa-record-retention' => self::forFilingType('form-941', self::retainedFor(3)),
		];

	}//end usYearEndChecks()

	/**
	 * Whether a non-negative Lohnsteuer is withheld.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function lohnsteuerWithheld(array $object): bool {
		return self::numeric($object, 'lohnsteuer') && ((float)$object['lohnsteuer']) >= 0.0;

	}//end lohnsteuerWithheld()

	/**
	 * Whether an applicable Soli is 5,5% of the Lohnsteuer.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function solidaritaetszuschlagMatches(array $object): bool {
		return (($object['solzApplicable'] ?? false) !== true)
			|| self::centsEqual((float)($object['solidaritaetszuschlag'] ?? 0), (((float)($object['lohnsteuer'] ?? 0)) * 0.055));

	}//end solidaritaetszuschlagMatches()

	/**
	 * Whether a church member's Kirchensteuer is 8% or 9% of the Lohnsteuer.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function kirchensteuerMatches(array $object): bool {
		return (($object['churchMember'] ?? false) !== true)
			|| (self::numeric($object, 'kirchensteuerRate')
			&& in_array((int)round((float)$object['kirchensteuerRate']), [8, 9], true)
			&& self::centsEqual((float)($object['kirchensteuer'] ?? 0), (((float)($object['lohnsteuer'] ?? 0)) * ((float)$object['kirchensteuerRate']) / 100)));

	}//end kirchensteuerMatches()

	/**
	 * Whether the employee and employer RV rates are both 9,3%.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function rentenversicherungRatesMatch(array $object): bool {
		return self::rate($object, 'rvEmployeeRate', 9.3) && self::rate($object, 'rvEmployerRate', 9.3);

	}//end rentenversicherungRatesMatch()

	/**
	 * Whether the RV/AV contribution base is within the 2026 BBG.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function rvAvBaseCapped(array $object): bool {
		return self::numeric($object, 'svContributionBase') && ((float)$object['svContributionBase']) <= 8450.0;

	}//end rvAvBaseCapped()

	/**
	 * Whether the KV/PV contribution base is within the 2026 BBG.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function kvPvBaseCapped(array $object): bool {
		return self::numeric($object, 'kvPvContributionBase') && ((float)$object['kvPvContributionBase']) <= 5812.50;

	}//end kvPvBaseCapped()

	/**
	 * Whether the OASDI taxable wage is within the 2026 wage base.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function socialSecurityWageBaseCapped(array $object): bool {
		return self::numeric($object, 'ficaSsWageBaseApplied') && ((float)$object['ficaSsWageBaseApplied']) <= 184500.0;

	}//end socialSecurityWageBaseCapped()

	/**
	 * Whether the additional Medicare applicability is a recorded boolean.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function additionalMedicareFlagged(array $object): bool {
		return array_key_exists('additionalMedicareApplied', $object) && is_bool($object['additionalMedicareApplied']);

	}//end additionalMedicareFlagged()

	/**
	 * Whether a non-negative federal income tax is withheld.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function federalIncomeTaxWithheld(array $object): bool {
		return self::numeric($object, 'federalIncomeTaxWithheld') && ((float)$object['federalIncomeTaxWithheld']) >= 0.0;

	}//end federalIncomeTaxWithheld()

	/**
	 * Whether non-negative URSSAF cotisations are present.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function cotisationsPresent(array $object): bool {
		return self::numeric($object, 'cotisations') && ((float)$object['cotisations']) >= 0.0;

	}//end cotisationsPresent()

	/**
	 * Whether the prélèvement à la source matches the PAS rate on the net imposable.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function prelevementMatchesRate(array $object): bool {
		return self::numeric($object, 'pasRate')
			&& self::centsEqual((float)($object['prelevementSource'] ?? 0), (((float)($object['netImposable'] ?? 0)) * ((float)$object['pasRate']) / 100));

	}//end prelevementMatchesRate()

	/**
	 * Whether the réduction générale applicability is a recorded boolean.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function reductionGeneraleFlagged(array $object): bool {
		return array_key_exists('reductionGeneraleApplied', $object) && is_bool($object['reductionGeneraleApplied']);

	}//end reductionGeneraleFlagged()

	/**
	 * Whether the bulletin de paie carries every mandatory mention.
	 *
	 * @param array<string, mixed> $object The Payslip.
	 *
	 * @return bool
	 */
	private static function bulletinMentionsComplete(array $object): bool {
		return (($object['showsGrossWage'] ?? false) === true)
			&& self::allNumeric($object, ['cotisations', 'netImposable', 'netAPayer', 'montantNetSocial'])
			&& self::present($object, 'conventionCollective');

	}//end bulletinMentionsComplete()

	/**
	 * Whether every named field of a record is a number.
	 *
	 * @param array<string, mixed> $object    The record.
	 * @param array<int, string>   $keys The field names.
	 *
	 * @return bool
	 */
	private static function allNumeric(array $object, array $keys): bool {
		foreach ($keys as $key) {
			if (self::numeric($object, $key) === false) {
				return false;
			}
		}

		return true;

	}//end allNumeric()

	/**
	 * Whether ELStAM is retrieved and a Steuerklasse applied.
	 *
	 * @param array<string, mixed> $object The Employee.
	 *
	 * @return bool
	 */
	private static function elstamRetrieved(array $object): bool {
		return (($object['elstamRetrieved'] ?? false) === true) && self::present($object, 'steuerklasse');

	}//end elstamRetrieved()

	/**
	 * Whether the new hire is reported within 20 days of the start.
	 *
	 * @param array<string, mixed> $object The Employee.
	 *
	 * @return bool
	 */
	private static function newHireReportedInTime(array $object): bool {
		return self::present($object, 'newHireReportedDate')
			&& self::withinDaysOf($object, 'startDate', 'newHireReportedDate', 20);

	}//end newHireReportedInTime()

	/**
	 * A predicate: the contract hourly wage is a number at or above a minimum.
	 *
	 * @param float $minimum The minimum hourly wage.
	 *
	 * @return \Closure(array<string, mixed>): bool
	 */
	private static function hourlyWageAtLeast(float $minimum): \Closure {
		return static fn (array $object): bool => self::numeric($object, 'hourlyWage') && ((float)$object['hourlyWage']) >= $minimum;

	}//end hourlyWageAtLeast()

	/**
	 * Whether a Minijob or agency contract documents the working time.
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return bool
	 */
	private static function workingTimeDocumentedWhereRequired(array $object): bool {
		return (in_array((string)($object['type'] ?? ''), ['minijob', 'agency'], true) === false)
			|| (($object['workingTimeDocumented'] ?? false) === true);

	}//end workingTimeDocumentedWhereRequired()

	/**
	 * Whether a Minijob carries the flat-rate flag.
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return bool
	 */
	private static function minijobFlatRateFlagged(array $object): bool {
		return ((string)($object['type'] ?? '') !== 'minijob')
			|| (($object['ftePartOfYearMinijob'] ?? false) === true);

	}//end minijobFlatRateFlagged()

	/**
	 * Whether overtime is paid at 1,5 times the regular rate or more.
	 *
	 * @param array<string, mixed> $object The EmploymentContract.
	 *
	 * @return bool
	 */
	private static function overtimeMultiplierMet(array $object): bool {
		return self::numeric($object, 'overtimeMultiplier') && ((float)$object['overtimeMultiplier']) >= 1.5;

	}//end overtimeMultiplierMet()

	/**
	 * A predicate that holds for every filing of another type and applies the rule to this type.
	 *
	 * @param string   $filingType The filing type the rule covers.
	 * @param callable $rule       The rule for a filing of that type.
	 *
	 * @return \Closure(array<string, mixed>): bool
	 */
	private static function forFilingType(string $filingType, callable $rule): \Closure {
		return static fn (array $object): bool => (($object['filingType'] ?? '') !== $filingType) || $rule($object);

	}//end forFilingType()

	/**
	 * A predicate: the filing is retained a number of years after its period.
	 *
	 * @param int $years Minimum retention years.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilingDates is a stateless date helper with static functions, read the same way by every filing check.
	 *
	 * @return \Closure(array<string, mixed>): bool
	 */
	private static function retainedFor(int $years): \Closure {
		return static fn (array $object): bool => FilingDates::retainedYearsAfterPeriod($object, $years);

	}//end retainedFor()

	/**
	 * A predicate: the filing covers a tijdvak and was submitted by the deadline.
	 *
	 * @param string $tijdvak The tijdvak the filing must cover.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilingDates is a stateless date helper with static functions, read the same way by every filing check.
	 *
	 * @return \Closure(array<string, mixed>): bool
	 */
	private static function submittedOnTimeForTijdvak(string $tijdvak): \Closure {
		return static fn (array $object): bool => ((string)($object['tijdvak'] ?? '') === $tijdvak) && FilingDates::onOrBeforeDeadline($object, 'submittedDate');

	}//end submittedOnTimeForTijdvak()

	/**
	 * A predicate: a date field is present and on or before the deadline.
	 *
	 * @param string $dateKey The date field.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilingDates is a stateless date helper with static functions, read the same way by every filing check.
	 *
	 * @return \Closure(array<string, mixed>): bool
	 */
	private static function datedByDeadline(string $dateKey): \Closure {
		return static fn (array $object): bool => self::present($object, $dateKey) && FilingDates::onOrBeforeDeadline($object, $dateKey);

	}//end datedByDeadline()

	/**
	 * Whether the filing was transmitted electronically.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function filedElectronically(array $object): bool {
		return (($object['electronicallyFiled'] ?? false) === true);

	}//end filedElectronically()

	/**
	 * Whether the filing was transmitted electronically and submitted by the deadline.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilingDates is a stateless date helper with static functions, read the same way by every filing check.
	 *
	 * @return bool
	 */
	private static function filedElectronicallyByDeadline(array $object): bool {
		return (($object['electronicallyFiled'] ?? false) === true) && FilingDates::onOrBeforeDeadline($object, 'submittedDate');

	}//end filedElectronicallyByDeadline()

	/**
	 * Whether the filing was transmitted electronically for a monthly tijdvak.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function filedElectronicallyForMonth(array $object): bool {
		return (($object['electronicallyFiled'] ?? false) === true) && ((string)($object['tijdvak'] ?? '') === 'month');

	}//end filedElectronicallyForMonth()

	/**
	 * Whether the Anmeldungszeitraum follows from the prior-year liability.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function anmeldungszeitraumMatches(array $object): bool {
		return (string)($object['tijdvak'] ?? '') === self::expectedDeAnmeldungszeitraum($object);

	}//end anmeldungszeitraumMatches()

	/**
	 * Whether the statement was furnished to its recipient.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function furnishedToRecipient(array $object): bool {
		return self::present($object, 'furnishedToRecipientDate');

	}//end furnishedToRecipient()

	/**
	 * Whether the filing carries a paid date.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function paid(array $object): bool {
		return self::present($object, 'paidDate');

	}//end paid()

	/**
	 * Whether the filing was paid on or before the deadline.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilingDates is a stateless date helper with static functions, read the same way by every filing check.
	 *
	 * @return bool
	 */
	private static function paidByDeadline(array $object): bool {
		return FilingDates::onOrBeforeDeadline($object, 'paidDate');

	}//end paidByDeadline()

	/**
	 * Whether the filing was submitted on or before the deadline.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilingDates is a stateless date helper with static functions, read the same way by every filing check.
	 *
	 * @return bool
	 */
	private static function submittedByDeadline(array $object): bool {
		return FilingDates::onOrBeforeDeadline($object, 'submittedDate');

	}//end submittedByDeadline()

	/**
	 * Whether an event signal, when recorded, came within 5 working days.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function eventSignalledInTime(array $object): bool {
		return (($object['eventSignalDays'] ?? null) === null)
			|| (is_numeric($object['eventSignalDays']) && ((float)$object['eventSignalDays']) <= 5.0);

	}//end eventSignalledInTime()

	/**
	 * Whether the deposit schedule follows from the lookback liability.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function depositScheduleMatches(array $object): bool {
		return (string)($object['depositSchedule'] ?? '') === self::expectedUsDepositSchedule($object);

	}//end depositScheduleMatches()

	/**
	 * Whether a monthly depositor paid by the deadline.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilingDates is a stateless date helper with static functions, read the same way by every filing check.
	 *
	 * @return bool
	 */
	private static function monthlyDepositOnTime(array $object): bool {
		return ((string)($object['depositSchedule'] ?? '') !== 'monthly')
			|| FilingDates::onOrBeforeDeadline($object, 'paidDate');

	}//end monthlyDepositOnTime()

	/**
	 * Whether a semiweekly depositor uses the semiweekly tijdvak.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function semiweeklyDepositPeriod(array $object): bool {
		return ((string)($object['depositSchedule'] ?? '') !== 'semiweekly')
			|| ((string)($object['tijdvak'] ?? '') === 'semiweekly');

	}//end semiweeklyDepositPeriod()

	/**
	 * Whether a liability of USD 100.000 or more was deposited the next day.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function largeLiabilityDepositedNextDay(array $object): bool {
		return (((float)($object['accumulatedLiability'] ?? 0)) < 100000.0)
			|| (($object['nextDayDepositMade'] ?? false) === true);

	}//end largeLiabilityDepositedNextDay()

	/**
	 * Whether the accumulated liability is a number.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function accumulatedLiabilityNumeric(array $object): bool {
		return self::numeric($object, 'accumulatedLiability');

	}//end accumulatedLiabilityNumeric()

	/**
	 * Whether a FUTA liability over USD 500 carries a paid date.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function futaLiabilityDeposited(array $object): bool {
		return (((float)($object['accumulatedLiability'] ?? 0)) <= 500.0)
			|| self::present($object, 'paidDate');

	}//end futaLiabilityDeposited()

	/**
	 * Whether ten or more returns in the year were filed electronically.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return bool
	 */
	private static function manyReturnsFiledElectronically(array $object): bool {
		return (((float)($object['returnCountInYear'] ?? 0)) < 10.0)
			|| (($object['electronicallyFiled'] ?? false) === true);

	}//end manyReturnsFiledElectronically()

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
	 * Cross-compliant samples: each carries both the NL+EU+global compliant fields
	 * (so the default NL audit reports zero violations on them) and the DE/FR/US
	 * fields (so a `--jurisdiction=DE|FR|US` audit also reports zero violations).
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md
	 */
	#[Override]
	public static function seedObjects(): array {
		return array_merge(
			self::peopleSeeds(),
			[
				'Payslip' => [
					self::dePayslip(),
					self::frPayslip(),
					self::usPayslip(),
				],
				'LoonaangifteFiling' => self::filingSeeds(),
			]
		);

	}//end seedObjects()

	/**
	 * The cross-border employees and their contracts.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private static function peopleSeeds(): array {
		return [
			'Employee' => [
				self::deEmployee(),
				self::frEmployee(),
				self::usEmployee(),
			],
			'EmploymentContract' => [
				self::deContract(),
				self::frContract(),
				self::usContract(),
			],
		];

	}//end peopleSeeds()

	/**
	 * The German, French and US filings.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function filingSeeds(): array {
		return [
			self::deAnmeldung(),
			self::deBeitragsnachweis(),
			self::deDeuv(),
			self::deBescheinigung(),
			self::frDsn(),
			self::usForm941(),
			self::usDeposit(),
			self::usForm940(),
			self::usFormW2(),
		];

	}//end filingSeeds()

	/**
	 * Base Employee fields satisfying the NL + EU rules that apply under the
	 * default NL audit (so cross-jurisdiction samples never trip an NL check).
	 *
	 * @return array<string, mixed>
	 */
	private static function nlSafeEmployee(): array {
		return [
			'identityDocumentVerified' => true,
			'identityDocumentRetainedUntil' => '2035-12-31',
			'postedWorker' => false,
			'a1CertificateNumber' => null,
			'a1ValidUntil' => null,
			'thirtyPercentRulingGranted' => false,
			'thirtyPercentRulingRate' => null,
			'thirtyPercentCappedAtWntNorm' => false,
		];

	}//end nlSafeEmployee()

	/**
	 * A cross-border employee: the NL-safe base with identity, dates and salary set.
	 *
	 * @param string                      $number   The employee number.
	 * @param array{0: string, 1: string, 2: string} $identity First name, last name, date of birth.
	 * @param array{0: string, 1: string, 2: float}  $contract Start date, new-hire report date, gross monthly salary.
	 *
	 * @return array<string, mixed>
	 */
	private static function employeeFixture(string $number, array $identity, array $contract): array {
		return array_merge(self::nlSafeEmployee(), [
			'employeeNumber' => $number,
			'firstName' => $identity[0],
			'lastName' => $identity[1],
			'dateOfBirth' => $identity[2],
			'startDate' => $contract[0],
			'endDate' => null,
			'grossMonthlySalary' => $contract[2],
			'elstamRetrieved' => true,
			'steuerklasse' => 'I',
			'w4OnFile' => true,
			'i9VerifiedWithinThreeDays' => true,
			'newHireReportedDate' => $contract[1],
		]);

	}//end employeeFixture()

	/**
	 * @return array<string, mixed>
	 */
	private static function deEmployee(): array {
		return self::employeeFixture(
			'EMP-DE-0001',
			['Lukas', 'Schmidt', '1988-09-03'],
			['2021-03-01', '2021-03-05', 4200.00]
		);

	}//end deEmployee()

	/**
	 * @return array<string, mixed>
	 */
	private static function frEmployee(): array {
		return self::employeeFixture(
			'EMP-FR-0001',
			['Camille', 'Dubois', '1992-11-21'],
			['2023-06-01', '2023-06-04', 2600.00]
		);

	}//end frEmployee()

	/**
	 * @return array<string, mixed>
	 */
	private static function usEmployee(): array {
		return self::employeeFixture(
			'EMP-US-0001',
			['Taylor', 'Johnson', '1985-02-17'],
			['2020-08-15', '2020-08-20', 6000.00]
		);

	}//end usEmployee()

	/**
	 * Base EmploymentContract fields satisfying the NL minimum-wage + Awf rules.
	 *
	 * @return array<string, mixed>
	 */
	private static function nlSafeContract(): array {
		return [
			'type' => 'permanent',
			'writtenContract' => true,
			'endDate' => null,
			'hoursPerWeek' => 40.0,
			'cao' => null,
			'awfTariff' => 'low',
			'overtimeMultiplier' => 1.5,
			'workingTimeDocumented' => true,
			'ftePartOfYearMinijob' => false,
			'dpaeFiledBeforeStart' => true,
		];

	}//end nlSafeContract()

	/**
	 * @return array<string, mixed>
	 */
	private static function deContract(): array {
		return array_merge(self::nlSafeContract(), [
			'employeeId' => 'EMP-DE-0001',
			'startDate' => '2021-03-01',
			'hourlyWage' => 26.25,
		]);

	}//end deContract()

	/**
	 * @return array<string, mixed>
	 */
	private static function frContract(): array {
		return array_merge(self::nlSafeContract(), [
			'employeeId' => 'EMP-FR-0001',
			'startDate' => '2023-06-01',
			'hourlyWage' => 16.25,
		]);

	}//end frContract()

	/**
	 * @return array<string, mixed>
	 */
	private static function usContract(): array {
		return array_merge(self::nlSafeContract(), [
			'employeeId' => 'EMP-US-0001',
			'startDate' => '2020-08-15',
			'hourlyWage' => 37.50,
		]);

	}//end usContract()

	/**
	 * Base Payslip fields satisfying every NL + global Payslip rule that applies
	 * under the default NL audit.
	 *
	 * @return array<string, mixed>
	 */
	private static function nlSafePayslip(): array {
		return [
			'loonheffing' => 1000.00,
			'volksverzekeringen' => 600.00,
			'werknemersverzekeringen' => 350.00,
			'zvw' => 200.00,
			'zvwMode' => 'werkgeversheffing',
			'zvwRate' => 6.10,
			'anoniementariefApplied' => false,
			'appliedTaxRate' => 28.0,
			'vakantiegeldRate' => 8.0,
			...self::wkrUnused(),
			...self::statementFlags(),
		];

	}//end nlSafePayslip()

	/**
	 * Work-related costs scheme fields for a payslip that used none of the free space.
	 *
	 * @return array<string, mixed>
	 */
	private static function wkrUnused(): array {
		return [
			'wkrUsed' => 0.00,
			'wkrVrijeRuimteRemaining' => 1000.00,
			'wkrExcess' => 0.00,
			'wkrEindheffingRate' => null,
		];

	}//end wkrUnused()

	/**
	 * @return array<string, mixed>
	 */
	private static function dePayslip(): array {
		return array_merge(self::nlSafePayslip(), [
			...self::payslipHead(['DE', 'EUR'], [4200.00, 336.00, 160.0, 2700.00, 390.60]),
			'lohnsteuer' => 620.00,
			'solzApplicable' => true,
			'solidaritaetszuschlag' => 34.10,
			'churchMember' => true,
			'kirchensteuer' => 55.80,
			...self::germanSocialRates(4200.00),
			// US/FR neutral fields so the sample is self-consistent if audited cross-context.
			...self::usWithholding(4200.00, 0.00),
			...self::frenchContributionsAbsent(),
			...self::frenchNetFigures([4200.00, 2700.00, 3500.00]),
		]);

	}//end dePayslip()

	/**
	 * @return array<string, mixed>
	 */
	private static function frPayslip(): array {
		return array_merge(self::nlSafePayslip(), [
			...self::payslipHead(['FR', 'EUR'], [2600.00, 208.00, 151.67, 2028.00, 0.00]),
			'cotisations' => 572.00,
			'pasRate' => 5.0,
			'netImposable' => 2080.00,
			'prelevementSource' => 104.00,
			'reductionGeneraleApplied' => true,
			'netAPayer' => 1924.00,
			'montantNetSocial' => 2080.00,
			'conventionCollective' => 'Syntec',
			...self::germanAndUsNeutral(2600.00),
		]);

	}//end frPayslip()

	/**
	 * The German and US fields a French sample payslip carries so it stays self-consistent: no German tax, the
	 * German social rates on the gross pay, and no US federal withholding.
	 *
	 * @param float $gross The gross pay.
	 *
	 * @return array<string, mixed>
	 */
	private static function germanAndUsNeutral(float $gross): array {
		return [
			...self::germanTaxAbsent(),
			...self::germanSocialRates($gross),
			...self::usWithholding($gross, 0.00),
		];

	}//end germanAndUsNeutral()

	/**
	 * @return array<string, mixed>
	 */
	private static function usPayslip(): array {
		return array_merge(self::nlSafePayslip(), [
			...self::payslipHead(['US', 'USD'], [6000.00, 480.00, 173.33, 4400.00, 300.00]),
			...self::usWithholding(6000.00, 900.00),
			...self::germanTaxAbsent(),
			...self::germanSocialRates(5000.00),
			...self::frenchContributionsAbsent(),
			...self::frenchNetFigures([6000.00, 4400.00, 5000.00]),
		]);

	}//end usPayslip()

	/**
	 * The head every sample payslip shares: employee, period, jurisdiction, currency and the pay amounts.
	 *
	 * @param array{0: string, 1: string} $locale The country code (DE, FR, US), which also names the employee EMP-<code>-0001, and the payslip currency.
	 * @param array<int, float>          $pay    Gross pay, holiday pay reserved, hours worked, net pay and pension contribution.
	 *
	 * @return array<string, mixed>
	 */
	private static function payslipHead(array $locale, array $pay): array {
		[$jurisdiction, $currency] = $locale;
		return [
			'employeeId' => 'EMP-' . $jurisdiction . '-0001',
			'period' => '2026-01',
			'jurisdiction' => $jurisdiction,
			'currency' => $currency,
			'grossPay' => $pay[0],
			'vakantiegeldReserved' => $pay[1],
			'hoursWorked' => $pay[2],
			'nettoPay' => $pay[3],
			'pensionContribution' => $pay[4],
		];

	}//end payslipHead()

	/**
	 * The French net figures a non-French sample payslip carries so it stays self-consistent, without a collective agreement.
	 *
	 * @param array<int, float> $net Net taxable pay, net paid and net social amount.
	 *
	 * @return array<string, mixed>
	 */
	private static function frenchNetFigures(array $net): array {
		return [
			'netImposable' => $net[0],
			'netAPayer' => $net[1],
			'montantNetSocial' => $net[2],
			'conventionCollective' => 'n/a',
		];

	}//end frenchNetFigures()

	/**
	 * @return array<string, mixed>
	 */
	private static function deAnmeldung(): array {
		return [
			'period' => '2026-01',
			'jurisdiction' => 'DE',
			'filingType' => 'lohnsteuer-anmeldung',
			'tijdvak' => 'month',
			'deadline' => '2026-02-10',
			'submittedDate' => '2026-02-08',
			'paidDate' => '2026-02-08',
			'electronicallyFiled' => true,
			'priorYearLiability' => 60000.00,
			'retainedUntil' => '2032-12-31',
		];

	}//end deAnmeldung()

	/**
	 * @return array<string, mixed>
	 */
	private static function deBeitragsnachweis(): array {
		return [
			'period' => '2026-01',
			'jurisdiction' => 'DE',
			'filingType' => 'beitragsnachweis',
			'tijdvak' => 'month',
			'deadline' => '2026-01-29',
			'submittedDate' => '2026-01-27',
			'paidDate' => '2026-01-29',
			'electronicallyFiled' => true,
			'retainedUntil' => '2032-12-31',
		];

	}//end deBeitragsnachweis()

	/**
	 * @return array<string, mixed>
	 */
	private static function deDeuv(): array {
		return [
			'period' => '2026-01',
			'jurisdiction' => 'DE',
			'filingType' => 'deuv-meldung',
			'tijdvak' => 'month',
			'deadline' => '2026-02-15',
			'submittedDate' => '2026-02-10',
			'electronicallyFiled' => true,
			'retainedUntil' => '2032-12-31',
		];

	}//end deDeuv()

	/**
	 * @return array<string, mixed>
	 */
	private static function deBescheinigung(): array {
		return [
			'period' => '2026-12',
			'jurisdiction' => 'DE',
			'filingType' => 'lohnsteuerbescheinigung',
			'tijdvak' => 'year',
			'deadline' => '2027-02-28',
			'submittedDate' => '2027-02-20',
			'electronicallyFiled' => true,
			'furnishedToRecipientDate' => '2027-02-20',
			'retainedUntil' => '2033-12-31',
		];

	}//end deBescheinigung()

	/**
	 * @return array<string, mixed>
	 */
	private static function frDsn(): array {
		return [
			'period' => '2026-01',
			'jurisdiction' => 'FR',
			'filingType' => 'dsn',
			'tijdvak' => 'month',
			'deadline' => '2026-02-15',
			'submittedDate' => '2026-02-10',
			'paidDate' => '2026-02-15',
			'electronicallyFiled' => true,
			'eventSignalDays' => 3,
			'retainedUntil' => '2031-12-31',
		];

	}//end frDsn()

	/**
	 * @return array<string, mixed>
	 */
	private static function usForm941(): array {
		return [
			'period' => '2026-Q1',
			'jurisdiction' => 'US',
			'filingType' => 'form-941',
			'tijdvak' => 'quarter',
			'deadline' => '2026-04-30',
			'submittedDate' => '2026-04-25',
			'paidDate' => '2026-04-25',
			'electronicallyFiled' => true,
			'retainedUntil' => '2030-12-31',
		];

	}//end usForm941()

	/**
	 * @return array<string, mixed>
	 */
	private static function usDeposit(): array {
		return [
			'period' => '2026-01',
			'jurisdiction' => 'US',
			'filingType' => 'deposit',
			'tijdvak' => 'month',
			'deadline' => '2026-02-15',
			'submittedDate' => '2026-02-12',
			'paidDate' => '2026-02-12',
			'electronicallyFiled' => true,
			'lookbackLiability' => 40000.00,
			'depositSchedule' => 'monthly',
			'accumulatedLiability' => 9000.00,
			'nextDayDepositMade' => false,
			'retainedUntil' => '2030-12-31',
		];

	}//end usDeposit()

	/**
	 * @return array<string, mixed>
	 */
	private static function usForm940(): array {
		return [
			'period' => '2026-12',
			'jurisdiction' => 'US',
			'filingType' => 'form-940',
			'tijdvak' => 'year',
			'deadline' => '2027-01-31',
			'submittedDate' => '2027-01-20',
			'paidDate' => '2027-01-20',
			'electronicallyFiled' => true,
			'accumulatedLiability' => 420.00,
			'retainedUntil' => '2031-12-31',
		];

	}//end usForm940()

	/**
	 * @return array<string, mixed>
	 */
	private static function usFormW2(): array {
		return [
			'period' => '2026-12',
			'jurisdiction' => 'US',
			'filingType' => 'form-w2',
			'tijdvak' => 'year',
			'deadline' => '2027-01-31',
			'submittedDate' => '2027-01-20',
			'electronicallyFiled' => true,
			'furnishedToRecipientDate' => '2027-01-25',
			'filedWithAuthorityDate' => '2027-01-25',
			'returnCountInYear' => 12,
			'retainedUntil' => '2031-12-31',
		];

	}//end usFormW2()

	/**
	 * The expected DE Anmeldungszeitraum from the prior-year Lohnsteuer thresholds
	 * (EStG §41a Abs. 2): monthly >EUR 5.000, quarterly EUR 1.080-5.000, else annual.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return string 'month' | 'quarter' | 'year'.
	 */
	private static function expectedDeAnmeldungszeitraum(array $object): string {
		$liability = (float)($object['priorYearLiability'] ?? 0);
		if ($liability > 5000.0) {
			return 'month';
		}

		if ($liability > 1080.0) {
			return 'quarter';
		}

		return 'year';
	}//end expectedDeAnmeldungszeitraum()

	/**
	 * The expected US deposit schedule from the lookback liability
	 * (us-deposit-schedule-lookback): monthly when ≤USD 50.000, else semiweekly.
	 *
	 * @param array<string, mixed> $object The filing.
	 *
	 * @return string 'monthly' | 'semiweekly'.
	 */
	private static function expectedUsDepositSchedule(array $object): string {
		return ((float)($object['lookbackLiability'] ?? 0)) <= 50000.0 ? 'monthly' : 'semiweekly';
	}//end expectedUsDepositSchedule()

	/**
	 * True when an object field holds a non-empty value.
	 *
	 * @param array<string, mixed> $object Object.
	 * @param string $key Field.
	 *
	 * @return bool
	 */
	private static function present(array $object, string $key): bool {
		return isset($object[$key]) === true && trim((string)$object[$key]) !== '';
	}//end present()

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
	 * True when a field holds the expected rate percentage (basis-point precision).
	 *
	 * @param array<string, mixed> $object Object.
	 * @param string $key Field.
	 * @param float $expected Expected rate.
	 *
	 * @return bool
	 */
	private static function rate(array $object, string $key, float $expected): bool {
		return self::numeric($object, $key) && ((int)round(((float)$object[$key]) * 100) === (int)round($expected * 100));
	}//end rate()

	/**
	 * Compare two amounts at cent precision.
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
	 * True when the date at $endKey is present and within $days days of the date
	 * at $startKey.
	 *
	 * @param array<string, mixed> $object The object.
	 * @param string $startKey Start-date field.
	 * @param string $endKey Event-date field.
	 * @param int $days Maximum number of days.
	 *
	 * @return bool
	 */
	private static function withinDaysOf(array $object, string $startKey, string $endKey, int $days): bool {
		$start = strtotime((string)($object[$startKey] ?? ''));
		$end = strtotime((string)($object[$endKey] ?? ''));
		if ($start === false || $end === false || $end < $start) {
			return false;
		}

		return (($end - $start) / 86400) <= $days;
	}//end withinDaysOf()

}//end class
