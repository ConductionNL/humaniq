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
	public readonly int $grossPayCents;

	/**
	 * Combined loonheffing withheld (`x`).
	 *
	 * @var integer
	 */
	public readonly int $loonheffingCents;

	/**
	 * Applied arbeidskorting tijdvakbedrag.
	 *
	 * @var integer
	 */
	public readonly int $arbeidskortingCents;

	/**
	 * Informative volksverzekeringen split.
	 *
	 * @var integer
	 */
	public readonly int $volksverzekeringenCents;

	/**
	 * Zvw contribution for the period: the employer's levy, or in `inhouding` mode the contribution withheld from net pay.
	 *
	 * @var integer
	 */
	public readonly int $zvwCents;

	/**
	 * `werkgeversheffing` or `inhouding`: the mode the pack ran (payroll-special-regimes D3).
	 *
	 * @var string
	 */
	public readonly string $zvwMode;

	/**
	 * Applied Zvw rate percentage.
	 *
	 * @var float
	 */
	public readonly float $zvwRate;

	/**
	 * Effective loonheffing rate percentage.
	 *
	 * @var float
	 */
	public readonly float $appliedTaxRate;

	/**
	 * Net wage paid to the employee.
	 *
	 * @var integer
	 */
	public readonly int $nettoPayCents;

	/**
	 * Vakantiebijslag reserved this period.
	 *
	 * @var integer
	 */
	public readonly int $vakantiegeldReservedCents;

	/**
	 * Applied vakantiebijslag rate percentage.
	 *
	 * @var float
	 */
	public readonly float $vakantiegeldRate;

	/**
	 * Awf employer charge (informative line).
	 *
	 * @var integer
	 */
	public readonly int $awfCents;

	/**
	 * Aof employer charge (informative line).
	 *
	 * @var integer
	 */
	public readonly int $aofCents;

	/**
	 * Wko opslag employer charge (informative line).
	 *
	 * @var integer
	 */
	public readonly int $wkoCents;

	/**
	 * Whk employer charge (informative line).
	 *
	 * @var integer
	 */
	public readonly int $whkCents;

	/**
	 * `awf+aof+wko+whk` (the Payslip field).
	 *
	 * @var integer
	 */
	public readonly int $werknemersverzekeringenCents;

	/**
	 * `werknemersverzekeringen + zvw`.
	 *
	 * @var integer
	 */
	public readonly int $employerChargesCents;

	/**
	 * Whether the tabelloon exceeded the tables' `Lmax` ceiling (documented edge, design.md D2 step 3).
	 *
	 * @var boolean
	 */
	public readonly bool $aboveLmax;

	/**
	 * The pack's `belastbaarLoon`: the wage the tax and premiums are calculated over (filings-wage-tax-message D5).
	 *
	 * @var integer
	 */
	public readonly int $taxableWageCents;

	/**
	 * `belastbaarLoon` capped at the period's maximum premium wage: the base of Awf, Aof, Wko and Whk (filings-wage-tax-message D5).
	 *
	 * @var integer
	 */
	public readonly int $premiumWageCents;

	/**
	 * The one-off payment taxed at the special rate, included in `grossPayCents` (payroll-reservation-payouts D1).
	 *
	 * @var integer
	 */
	public readonly int $specialPaymentCents;

	/**
	 * The special-rate percentage applied to it; 0 without a special payment.
	 *
	 * @var float
	 */
	public readonly float $specialTaxRate;

	/**
	 * The wage tax withheld on the special payment, apart from `loonheffingCents`.
	 *
	 * @var integer
	 */
	public readonly int $specialLoonheffingCents;

	/**
	 * The end-of-year (thirteenth month) reserve this period (D7).
	 *
	 * @var integer
	 */
	public readonly int $eindejaarsuitkeringReservedCents;

	/**
	 * The employer's final levy on an early-retirement benefit above the threshold (payroll-special-regimes D4); 0 for any other wage.
	 *
	 * @var integer
	 */
	public readonly int $rvuFinalLevyCents;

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
		$fields = $out;
		if ($out instanceof PackRunResult) {
			$fields = self::fieldsOfPackRun(out: $out);
		}

		$this->grossPayCents = (int)$fields['grossPayCents'];
		$this->loonheffingCents = (int)$fields['loonheffingCents'];
		$this->arbeidskortingCents = (int)$fields['arbeidskortingCents'];
		$this->volksverzekeringenCents = (int)$fields['volksverzekeringenCents'];
		$this->zvwCents = (int)$fields['zvwCents'];
		$this->zvwMode = (string)$fields['zvwMode'];
		$this->zvwRate = (float)$fields['zvwRate'];
		$this->appliedTaxRate = (float)$fields['appliedTaxRate'];
		$this->nettoPayCents = (int)$fields['nettoPayCents'];
		$this->vakantiegeldReservedCents = (int)$fields['vakantiegeldReservedCents'];
		$this->vakantiegeldRate = (float)$fields['vakantiegeldRate'];
		$this->awfCents = (int)$fields['awfCents'];
		$this->aofCents = (int)$fields['aofCents'];
		$this->wkoCents = (int)$fields['wkoCents'];
		$this->whkCents = (int)$fields['whkCents'];
		$this->werknemersverzekeringenCents = (int)$fields['werknemersverzekeringenCents'];
		$this->employerChargesCents = (int)$fields['employerChargesCents'];
		$this->aboveLmax = (bool)$fields['aboveLmax'];
		$this->taxableWageCents = (int)$fields['taxableWageCents'];
		$this->premiumWageCents = (int)$fields['premiumWageCents'];
		$this->specialPaymentCents = (int)($fields['specialPaymentCents'] ?? 0);
		$this->specialTaxRate = (float)($fields['specialTaxRate'] ?? 0.0);
		$this->specialLoonheffingCents = (int)($fields['specialLoonheffingCents'] ?? 0);
		$this->eindejaarsuitkeringReservedCents = (int)($fields['eindejaarsuitkeringReservedCents'] ?? 0);
		$this->rvuFinalLevyCents = (int)($fields['rvuFinalLevyCents'] ?? 0);

	}//end __construct()

	/**
	 * The fields of a pack run result, in the shape of a stored result array.
	 *
	 * @param PackRunResult $out The pack run result.
	 *
	 * @return array<string, int|float|string|bool>
	 */
	private static function fieldsOfPackRun(PackRunResult $out): array {
		return array_merge(
			[
				'grossPayCents' => $out->gross(),
				'loonheffingCents' => $out->cents('loonheffing'),
				'arbeidskortingCents' => $out->cents('arbeidskorting'),
				'volksverzekeringenCents' => $out->cents('volksverzekeringen'),
				'zvwCents' => ($out->cents('zvw') + self::optionalStepCents(out: $out, id: 'zvwInhouding')),
				'zvwMode' => self::zvwModeOf($out),
				'zvwRate' => (float)$out->binding('zvwRate'),
				'appliedTaxRate' => (float)$out->step('appliedTaxRate'),
				'nettoPayCents' => $out->net(),
				'vakantiegeldReservedCents' => $out->cents('vakantiegeld'),
				'vakantiegeldRate' => (float)$out->binding('vakantiegeldRate'),
				'awfCents' => $out->cents('awf'),
				'aofCents' => $out->cents('aof'),
				'wkoCents' => $out->cents('wko'),
				'whkCents' => $out->cents('whk'),
				'werknemersverzekeringenCents' => $out->cents('werknemersverzekeringen'),
				'employerChargesCents' => $out->employerCharges(),
				'aboveLmax' => (bool)$out->binding('aboveLmax'),
			],
			self::specialFieldsOfPackRun(out: $out)
		);
	}//end fieldsOfPackRun()

	/**
	 * The special-payment and wage fields of a pack run result.
	 *
	 * @param PackRunResult $out The pack run result.
	 *
	 * @return array<string, int|float>
	 */
	private static function specialFieldsOfPackRun(PackRunResult $out): array {
		$specialPaymentCents = self::specialPayment(out: $out);
		// A special payment is wage too: it counts in the taxable and the
		// premium wage the filings report (zero without one, as before).
		$taxableWageCents = (self::optionalCents(out: $out, id: 'belastbaarLoon') + $specialPaymentCents);

		return [
			'specialPaymentCents' => $specialPaymentCents,
			'specialTaxRate' => (float)self::optionalStep(out: $out, id: 'bijzonderPercentage'),
			'specialLoonheffingCents' => (int)self::optionalStep(out: $out, id: 'loonheffingBijzonder'),
			'eindejaarsuitkeringReservedCents' => (int)self::optionalStep(out: $out, id: 'eindejaarsuitkering'),
			'taxableWageCents' => $taxableWageCents,
			'premiumWageCents' => min($taxableWageCents, self::optionalCents(out: $out, id: 'premieloonCap')),
			'rvuFinalLevyCents' => self::optionalStepCents(out: $out, id: 'rvuEindheffing'),
		];
	}//end specialFieldsOfPackRun()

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
