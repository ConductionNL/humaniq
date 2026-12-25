<?php

/**
 * Calculation Result
 *
 * The pure-value output of `PayrollCalculator::calculate()` (design.md D2):
 * the full component breakdown of one gross-to-net calculation, all money in
 * integer cents. Carries every figure `PayrollRunService` stamps onto a
 * Payslip plus the intermediate Awf/Aof/Wko/Whk lines the balancing-invariant
 * test cross-checks (design.md D8) even though only their sum
 * (`werknemersverzekeringenCents`) is a Payslip field.
 *
 * @category Payroll
 * @package  OCA\Humaniq\Payroll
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
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll;

use OCA\Humaniq\Payroll\Dsl\DslException;
use OCA\Humaniq\Payroll\Dsl\PackRunResult;

/**
 * Immutable output of one gross-to-net calculation, integer cents throughout.
 * The figures the fill* readers set are `private(set)`, not `readonly`: psalm
 * accepts a readonly initialisation only in the constructor body, and nothing
 * here writes a figure after construction.
 *
 * @SuppressWarnings(PHPMD.TooManyFields) One flat field per figure of the
 *  breakdown: PayrollRunService, the filings and the balancing check read each
 *  one by name, so they stay on this class rather than one level down.
 */
final class CalculationResult {

	/**
	 * The gross wage for the period (`tvl`, echoed).
	 *
	 * @var integer
	 */
	public private(set) int $grossPayCents;

	/**
	 * Combined loonheffing withheld (`x`).
	 *
	 * @var integer
	 */
	public private(set) int $loonheffingCents;

	/**
	 * Applied arbeidskorting tijdvakbedrag.
	 *
	 * @var integer
	 */
	public private(set) int $arbeidskortingCents;

	/**
	 * Informative volksverzekeringen split.
	 *
	 * @var integer
	 */
	public private(set) int $volksverzekeringenCents;

	/**
	 * Zvw contribution for the period: the employer's levy, or in `inhouding` mode the contribution withheld from net pay.
	 *
	 * @var integer
	 */
	public private(set) int $zvwCents;

	/**
	 * `werkgeversheffing` or `inhouding`: the mode the pack ran (payroll-special-regimes D3).
	 *
	 * @var string
	 */
	public private(set) string $zvwMode;

	/**
	 * Applied Zvw rate percentage.
	 *
	 * @var float
	 */
	public private(set) float $zvwRate;

	/**
	 * Effective loonheffing rate percentage.
	 *
	 * @var float
	 */
	public private(set) float $appliedTaxRate;

	/**
	 * Net wage paid to the employee.
	 *
	 * @var integer
	 */
	public private(set) int $nettoPayCents;

	/**
	 * Vakantiebijslag reserved this period.
	 *
	 * @var integer
	 */
	public private(set) int $vakantiegeldReservedCents;

	/**
	 * Applied vakantiebijslag rate percentage.
	 *
	 * @var float
	 */
	public private(set) float $vakantiegeldRate;

	/**
	 * Awf employer charge (informative line).
	 *
	 * @var integer
	 */
	public private(set) int $awfCents;

	/**
	 * Aof employer charge (informative line).
	 *
	 * @var integer
	 */
	public private(set) int $aofCents;

	/**
	 * Wko opslag employer charge (informative line).
	 *
	 * @var integer
	 */
	public private(set) int $wkoCents;

	/**
	 * Whk employer charge (informative line).
	 *
	 * @var integer
	 */
	public private(set) int $whkCents;

	/**
	 * `awf+aof+wko+whk` (the Payslip field).
	 *
	 * @var integer
	 */
	public private(set) int $werknemersverzekeringenCents;

	/**
	 * `werknemersverzekeringen + zvw`.
	 *
	 * @var integer
	 */
	public private(set) int $employerChargesCents;

	/**
	 * Whether the tabelloon exceeded the tables' `Lmax` ceiling (documented edge, design.md D2 step 3).
	 *
	 * @var boolean
	 */
	public private(set) bool $aboveLmax;

	/**
	 * The pack's `belastbaarLoon`: the wage the tax and premiums are calculated over (filings-wage-tax-message D5).
	 *
	 * @var integer
	 */
	public private(set) int $taxableWageCents;

	/**
	 * `belastbaarLoon` capped at the period's maximum premium wage: the base of Awf, Aof, Wko and Whk (filings-wage-tax-message D5).
	 *
	 * @var integer
	 */
	public private(set) int $premiumWageCents;

	/**
	 * The one-off payment taxed at the special rate, included in `grossPayCents` (payroll-reservation-payouts D1).
	 *
	 * @var integer
	 */
	public private(set) int $specialPaymentCents;

	/**
	 * The special-rate percentage applied to it; 0 without a special payment.
	 *
	 * @var float
	 */
	public private(set) float $specialTaxRate;

	/**
	 * The wage tax withheld on the special payment, apart from `loonheffingCents`.
	 *
	 * @var integer
	 */
	public private(set) int $specialLoonheffingCents;

	/**
	 * The end-of-year (thirteenth month) reserve this period (D7).
	 *
	 * @var integer
	 */
	public private(set) int $eindejaarsuitkeringReservedCents;

	/**
	 * The employer's final levy on an early-retirement benefit above the threshold (payroll-special-regimes D4); 0 for any other wage.
	 *
	 * @var integer
	 */
	public private(set) int $rvuFinalLevyCents;

	/**
	 * The pension base this period (payroll-engine-port-from-shillinq D1); 0 without a participation.
	 *
	 * @var integer
	 */
	public readonly int $pensionBaseCents;

	/**
	 * The employee pension premium withheld from net pay; 0 without a participation.
	 *
	 * @var integer
	 */
	public readonly int $pensionEmployeeCents;

	/**
	 * The employer pension premium, an employer charge; 0 without a participation.
	 *
	 * @var integer
	 */
	public readonly int $pensionEmployerCents;

	/**
	 * Read every figure off one pack run. `nettoPayCents` and
	 * `employerChargesCents` are the interpreter's incidence folds: read, not
	 * computed here (REQ-JP-003). The fields stay flat and in this order.
	 *
	 * @param PackRunResult|array<string, mixed> $out The pack run's output, or the fields of two results summed by combined().
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-003
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-001
	 */
	public function __construct(PackRunResult|array $out) {
		[$this->pensionBaseCents, $this->pensionEmployeeCents, $this->pensionEmployerCents] = self::pensionOf(out: $out);
		if (is_array($out) === true) {
			$this->fillFromArray($out);

			return;
		}

		$this->fillFromPackRun($out);

	}//end __construct()

	/**
	 * Reads a stored result array.
	 *
	 * @param array<string, mixed> $out The stored result.
	 *
	 * @return void
	 */
	private function fillFromArray(array $out): void {
		$this->grossPayCents = (int)$out['grossPayCents'];
		$this->loonheffingCents = (int)$out['loonheffingCents'];
		$this->arbeidskortingCents = (int)$out['arbeidskortingCents'];
		$this->volksverzekeringenCents = (int)$out['volksverzekeringenCents'];
		$this->zvwCents = (int)$out['zvwCents'];
		$this->zvwMode = (string)$out['zvwMode'];
		$this->zvwRate = (float)$out['zvwRate'];
		$this->appliedTaxRate = (float)$out['appliedTaxRate'];
		$this->nettoPayCents = (int)$out['nettoPayCents'];
		$this->vakantiegeldReservedCents = (int)$out['vakantiegeldReservedCents'];
		$this->vakantiegeldRate = (float)$out['vakantiegeldRate'];
		$this->fillChargesFromArray($out);
		$this->fillSpecialFromArray($out);
	}//end fillFromArray()

	/**
	 * Reads the employee insurance, employer charge and wage fields of a stored result array.
	 *
	 * @param array<string, mixed> $out The stored result.
	 *
	 * @return void
	 */
	private function fillChargesFromArray(array $out): void {
		$this->awfCents = (int)$out['awfCents'];
		$this->aofCents = (int)$out['aofCents'];
		$this->wkoCents = (int)$out['wkoCents'];
		$this->whkCents = (int)$out['whkCents'];
		$this->werknemersverzekeringenCents = (int)$out['werknemersverzekeringenCents'];
		$this->employerChargesCents = (int)$out['employerChargesCents'];
		$this->aboveLmax = (bool)$out['aboveLmax'];
		$this->taxableWageCents = (int)$out['taxableWageCents'];
		$this->premiumWageCents = (int)$out['premiumWageCents'];
	}//end fillChargesFromArray()

	/**
	 * Reads the special-payment fields of a stored result array.
	 *
	 * @param array<string, mixed> $out The stored result.
	 *
	 * @return void
	 */
	private function fillSpecialFromArray(array $out): void {
		$this->specialPaymentCents = (int)($out['specialPaymentCents'] ?? 0);
		$this->specialTaxRate = (float)($out['specialTaxRate'] ?? 0.0);
		$this->specialLoonheffingCents = (int)($out['specialLoonheffingCents'] ?? 0);
		$this->eindejaarsuitkeringReservedCents = (int)($out['eindejaarsuitkeringReservedCents'] ?? 0);
		$this->rvuFinalLevyCents = (int)($out['rvuFinalLevyCents'] ?? 0);
	}//end fillSpecialFromArray()

	/**
	 * Reads a pack run result.
	 *
	 * @param PackRunResult $out The pack run result.
	 *
	 * @return void
	 */
	private function fillFromPackRun(PackRunResult $out): void {
		$this->grossPayCents = $out->gross();
		$this->loonheffingCents = $out->cents('loonheffing');
		$this->arbeidskortingCents = $out->cents('arbeidskorting');
		$this->volksverzekeringenCents = $out->cents('volksverzekeringen');
		$this->zvwCents = ($out->cents('zvw') + self::optionalStepCents(out: $out, id: 'zvwInhouding'));
		$this->zvwMode = self::zvwModeOf($out);
		$this->zvwRate = (float)$out->binding('zvwRate');
		$this->appliedTaxRate = (float)$out->step('appliedTaxRate');
		$this->nettoPayCents = $out->net();
		$this->vakantiegeldReservedCents = $out->cents('vakantiegeld');
		$this->vakantiegeldRate = (float)$out->binding('vakantiegeldRate');
		$this->fillChargesFromPackRun($out);
		$this->fillSpecialFromPackRun($out);
	}//end fillFromPackRun()

	/**
	 * Reads the employee insurance and employer charge fields of a pack run result.
	 *
	 * @param PackRunResult $out The pack run result.
	 *
	 * @return void
	 */
	private function fillChargesFromPackRun(PackRunResult $out): void {
		$this->awfCents = $out->cents('awf');
		$this->aofCents = $out->cents('aof');
		$this->wkoCents = $out->cents('wko');
		$this->whkCents = $out->cents('whk');
		$this->werknemersverzekeringenCents = $out->cents('werknemersverzekeringen');
		$this->employerChargesCents = $out->employerCharges();
		$this->aboveLmax = (bool)$out->binding('aboveLmax');
	}//end fillChargesFromPackRun()

	/**
	 * Reads the special-payment and wage fields of a pack run result.
	 *
	 * @param PackRunResult $out The pack run result.
	 *
	 * @return void
	 */
	private function fillSpecialFromPackRun(PackRunResult $out): void {
		$this->specialPaymentCents = self::specialPayment(out: $out);
		$this->specialTaxRate = (float)self::optionalStep(out: $out, id: 'bijzonderPercentage');
		$this->specialLoonheffingCents = (int)self::optionalStep(out: $out, id: 'loonheffingBijzonder');
		$this->eindejaarsuitkeringReservedCents = (int)self::optionalStep(out: $out, id: 'eindejaarsuitkering');
		// A special payment is wage too: it counts in the taxable and the
		// premium wage the filings report (zero without one, as before).
		$this->taxableWageCents = (self::optionalCents(out: $out, id: 'belastbaarLoon') + $this->specialPaymentCents);
		$this->premiumWageCents = min((self::optionalCents(out: $out, id: 'belastbaarLoon') + $this->specialPaymentCents), self::optionalCents(out: $out, id: 'premieloonCap'));
		$this->rvuFinalLevyCents = self::optionalStepCents(out: $out, id: 'rvuEindheffing');
	}//end fillSpecialFromPackRun()

	/**
	 * The pension base and premiums (payroll-engine-port-from-shillinq D1):
	 * off the pack's steps, or off the fields of two summed results; zero
	 * for a pack without them.
	 *
	 * @param PackRunResult|array<string, mixed> $out The pack run's output, or summed fields.
	 *
	 * @return array{0: int, 1: int, 2: int} The base, the employee and the employer premium.
	 *
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-001
	 */
	private static function pensionOf(PackRunResult|array $out): array {
		if (is_array($out) === true) {
			return [(int)($out['pensionBaseCents'] ?? 0), (int)($out['pensionEmployeeCents'] ?? 0), (int)($out['pensionEmployerCents'] ?? 0)];
		}

		return [
			self::optionalStepCents(out: $out, id: 'pensioengrondslag'),
			self::optionalStepCents(out: $out, id: 'pensionEmployee'),
			self::optionalStepCents(out: $out, id: 'pensionEmployer'),
		];
	}//end pensionOf()

	/**
	 * Two calculations of one payslip as one: the four weeks of an extended
	 * period 13 and its week 53, each taxed with its own tijdvak
	 * (payroll-period-edge-cases D3). Amounts and wages add up; the mode and
	 * rates are the four weeks', and the payslip is above the Lmax when
	 * either part is.
	 *
	 * @param self $fourWeeks The weeks 49 to 52, tijdvak vierweken.
	 * @param self $week53    Week 53, tijdvak week.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-002
	 */
	public static function combined(self $fourWeeks, self $week53): self {
		$sum = [];
		foreach (['grossPayCents', 'loonheffingCents', 'arbeidskortingCents', 'volksverzekeringenCents', 'zvwCents', 'nettoPayCents', 'vakantiegeldReservedCents', 'awfCents', 'aofCents', 'wkoCents', 'whkCents', 'werknemersverzekeringenCents', 'employerChargesCents', 'taxableWageCents', 'premiumWageCents', 'specialPaymentCents', 'specialLoonheffingCents', 'eindejaarsuitkeringReservedCents', 'rvuFinalLevyCents', 'pensionBaseCents', 'pensionEmployeeCents', 'pensionEmployerCents'] as $field) {
			$sum[$field] = ($fourWeeks->$field + $week53->$field);
		}

		return new self(
			array_merge(
				$sum,
				[
					'zvwMode' => $fourWeeks->zvwMode,
					'zvwRate' => $fourWeeks->zvwRate,
					'appliedTaxRate' => $fourWeeks->appliedTaxRate,
					'specialTaxRate' => $fourWeeks->specialTaxRate,
					'vakantiegeldRate' => $fourWeeks->vakantiegeldRate,
					'aboveLmax' => ($fourWeeks->aboveLmax === true || $week53->aboveLmax === true),
				]
			)
		);
	}//end combined()

	/**
	 * A binding in cents, or 0 when the pack does not declare it (a third-party
	 * pack need not carry the Dutch wage bindings).
	 *
	 * @param PackRunResult $out The interpreter output.
	 * @param string        $id  The binding id.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
	 */
	private static function optionalCents(PackRunResult $out, string $id): int {

		try {
			return (int)$out->binding($id);
		} catch (DslException $e) {
			return 0;
		}
	}//end optionalCents()

	/**
	 * The part of the gross that is not the regular wage `tvl`: the special
	 * payment. 0 for a pack without a `tvl` binding, whose gross is all regular.
	 *
	 * @param PackRunResult $out The interpreter output.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-engine-shall-tax-a-special-payment-at-the-special-rate-req-rsp-001
	 */
	private static function specialPayment(PackRunResult $out): int {
		try {
			return max(0, ($out->gross() - (int)$out->binding('tvl')));
		} catch (DslException $e) {
			return 0;
		}
	}//end specialPayment()

	/**
	 * A step's value, or 0 when the pack does not declare it (a third-party
	 * pack need not carry the special-rate steps).
	 *
	 * @param PackRunResult $out The interpreter output.
	 * @param string        $id  The step id.
	 *
	 * @return int|float
	 *
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-engine-shall-tax-a-special-payment-at-the-special-rate-req-rsp-001
	 */
	private static function optionalStep(PackRunResult $out, string $id): int|float {
		try {
			return $out->step($id);
		} catch (DslException $e) {
			return 0;
		}
	}//end optionalStep()

	/**
	 * A step in cents, or 0 when the pack does not declare it (a third-party
	 * pack need not carry the Dutch special-regime steps).
	 *
	 * @param PackRunResult $out The interpreter output.
	 * @param string        $id  The step id.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	private static function optionalStepCents(PackRunResult $out, string $id): int {
		try {
			return $out->cents($id);
		} catch (DslException $e) {
			return 0;
		}
	}//end optionalStepCents()

	/**
	 * The Zvw mode the pack ran: its `zvwMode` binding, or the employer's levy
	 * for a pack that declares none.
	 *
	 * @param PackRunResult $out The interpreter output.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	private static function zvwModeOf(PackRunResult $out): string {
		try {
			$mode = $out->binding('zvwMode');
		} catch (DslException $e) {
			return 'werkgeversheffing';
		}

		if ($mode === 'inhouding') {
			return 'inhouding';
		}

		return 'werkgeversheffing';
	}//end zvwModeOf()

}//end class
