<?php

/**
 * Calculation Input
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pure-value input to `PayrollCalculator::calculate()` (design.md D1):
 * the employee's payroll-relevant fields, the contract's Awf tariff, the wage
 * period, and the employer-level settings the tables file cannot know
 * (Aof classification, Whk percentage). Zero Nextcloud dependencies.
 *
 * `$verzekeringsplichtig` (dga-payroll-mode design.md D1) is additive and
 * defaults to `true`, so every pre-existing named-argument call site is
 * unaffected: `false` (a DGA — director-major-shareholder, not
 * verzekeringsplichtig for the werknemersverzekeringen, Wfsv art. 6 lid 1
 * sub d) gates `PayrollCalculator::calculate()` step 9 to zero
 * Awf/Aof/Wko/Whk while every other component stays computed exactly as
 * for `true`.
 *
 * `$thirtyPercentRulingRate` (30-procent-regeling) is likewise additive and
 * defaults to `0.0`, so every pre-existing named-argument call site is
 * unaffected: a granted 30%-ruling reduces the TAXABLE wage the pack computes
 * tax/premiums over (via the pack's `belastbaarLoon` binding) while leaving the
 * unreduced gross as the net-fold's base, so `nettoPay` correctly rises. `0.0`
 * degrades the pack's `cappedRate` exemption binding to zero — the non-ruling
 * path is byte-identical.
 *
 * @category Payroll
 * @package  OCA\Humaniq\Payroll
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
 * @spec openspec/specs/dga-payroll-mode/spec.md#REQ-DGA-001
 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll;

use InvalidArgumentException;

/**
 * Immutable input to one gross-to-net calculation.
 *
 * @SuppressWarnings(PHPMD.TooManyFields) The fields stay flat by design: the pack mapper, toArray() and the stamped engineInputSnapshot read them by name, and each optional part (the special payment, the pension) is one value object.
 */
final class CalculationInput {

	/**
	 * The fixed monthly gross salary, in integer cents (`tvl`).
	 *
	 * @var integer
	 */
	public readonly int $grossMonthlySalaryCents;

	/**
	 * `wit` or `groen`.
	 *
	 * @var string
	 */
	public readonly string $taxTableColor;

	/**
	 * Whether the employee elected the loonheffingskorting.
	 *
	 * @var boolean
	 */
	public readonly bool $loonheffingskortingToegepast;

	/**
	 * ISO-8601 date of birth, or null when unknown (treated as below-AOW).
	 *
	 * @var string|null
	 */
	public readonly ?string $dateOfBirth;

	/**
	 * Wage period, `YYYY-MM`.
	 *
	 * @var string
	 */
	public readonly string $period;

	/**
	 * `low` or `high` (from the covering EmploymentContract).
	 *
	 * @var string
	 */
	public readonly string $awfTariff;

	/**
	 * `laag` or `hoog` (employer-level config).
	 *
	 * @var string
	 */
	public readonly string $aofTariff;

	/**
	 * The employer's Whk percentage (percentage scale, e.g. `1.52`).
	 *
	 * @var float
	 */
	public readonly float $whkPercentage;

	/**
	 * Whether the employee is verzekeringsplichtig for the werknemersverzekeringen (dga-payroll-mode). `false` for a DGA — zeroes Awf/Aof/Wko/Whk; every other component is unaffected.
	 *
	 * @var boolean
	 */
	public readonly bool $verzekeringsplichtig;

	/**
	 * The ISO 3166-1 alpha-2 jurisdiction whose pack computes this wage (jurisdiction-packs). Additive and defaults to `NL`, so every pre-existing named-argument call site is unaffected.
	 *
	 * @var string
	 */
	public readonly string $jurisdiction;

	/**
	 * The applied 30%-ruling percentage (30-procent-regeling). Additive and defaults to `0.0`, so every pre-existing named-argument call site is unaffected: a positive rate drives the pack's `thirtyPercentExemption`/`belastbaarLoon` bindings, reducing the taxable base while leaving the net-fold's gross unchanged. `0.0` degrades the exemption to zero (non-ruling path byte-identical).
	 *
	 * @var float
	 */
	public readonly float $thirtyPercentRulingRate;

	/**
	 * `werkgeversheffing` or `inhouding` (payroll-special-regimes D3). Additive and defaults to the employer's levy, so every pre-existing call site and stored snapshot is unaffected.
	 *
	 * @var string
	 */
	public readonly string $zvwMode;

	/**
	 * The early-retirement final-levy threshold for the period, in cents (payroll-special-regimes D4). `0` means the wage is not an early-retirement benefit and no final levy applies.
	 *
	 * @var integer
	 */
	public readonly int $rvuThresholdCents;

	/**
	 * The early-retirement final-levy rate on the percentage scale (payroll-special-regimes D4); only applied while `rvuThresholdCents` is positive.
	 *
	 * @var float
	 */
	public readonly float $rvuFinalLevyRate;

	/**
	 * The special payment and end-of-year rate (payroll-reservation-payouts);
	 * empty for a period without either.
	 *
	 * @var SpecialPayment
	 */
	public readonly SpecialPayment $special;

	/**
	 * The pension base and premium percentages (payroll-engine-port-from-shillinq
	 * D1); empty for an employee without a participation in the period.
	 *
	 * @var PensionPremium
	 */
	public readonly PensionPremium $pension;

	/**
	 * The fields stay flat and in this order: the pack mapper, toArray() and
	 * the stamped engineInputSnapshot read them by name.
	 *
	 * @param CalculationWage $wage The gross salary, date of birth, period and jurisdiction.
	 * @param CalculationLevies $levies The wage tax election and the insurance tariffs.
	 * @param SpecialPayment|null $special The special payment and end-of-year rate, none by default.
	 * @param PensionPremium|null $pension The pension base and premium percentages, none by default.
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 * @spec openspec/specs/dga-payroll-mode/spec.md#REQ-DGA-001
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-001
	 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-003
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-engine-shall-tax-a-special-payment-at-the-special-rate-req-rsp-001
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-001
	 */
	public function __construct(CalculationWage $wage, CalculationLevies $levies, ?SpecialPayment $special = null, ?PensionPremium $pension = null) {
		$this->grossMonthlySalaryCents = $wage->grossMonthlySalaryCents;
		$this->taxTableColor = $levies->wageTax->taxTableColor;
		$this->loonheffingskortingToegepast = $levies->wageTax->loonheffingskortingToegepast;
		$this->dateOfBirth = $wage->dateOfBirth;
		$this->period = $wage->period;
		$this->awfTariff = $levies->insurance->awfTariff;
		$this->aofTariff = $levies->insurance->aofTariff;
		$this->whkPercentage = $levies->insurance->whkPercentage;
		$this->verzekeringsplichtig = $levies->insurance->verzekeringsplichtig;
		$this->jurisdiction = $wage->jurisdiction;
		$this->thirtyPercentRulingRate = $levies->wageTax->thirtyPercentRulingRate;
		$this->special = ($special ?? new SpecialPayment());
		$this->pension = ($pension ?? new PensionPremium());
		$this->zvwMode = ($levies->insurance->zvwMode === 'inhouding' ? 'inhouding' : 'werkgeversheffing');
		$this->rvuThresholdCents = max(0, $levies->rvuThresholdCents);
		$this->rvuFinalLevyRate = $levies->rvuFinalLevyRate;

	}//end __construct()

	/**
	 * All eleven public readonly properties as a plain array, keyed by name,
	 * plus the special-payment keys only when the input carries one
	 * (payroll-reservation-payouts REQ-RSP-001) and `zvwMode`,
	 * `rvuThresholdCents` and `rvuFinalLevyRate` only when the wage carries
	 * them (payroll-special-regimes D3 and D4), and the pension keys only
	 * when the employee participates (payroll-engine-port-from-shillinq D1),
	 * so the snapshot of every ordinary payslip stays byte-identical.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-001
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-engine-shall-tax-a-special-payment-at-the-special-rate-req-rsp-001
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-001
	 */
	public function toArray(): array {
		return array_merge($this->alwaysFields(), $this->conditionalFields());
	}//end toArray()

	/**
	 * The keys every snapshot carries.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-001
	 */
	private function alwaysFields(): array {
		return [
			'grossMonthlySalaryCents' => $this->grossMonthlySalaryCents,
			'taxTableColor' => $this->taxTableColor,
			'loonheffingskortingToegepast' => $this->loonheffingskortingToegepast,
			'dateOfBirth' => $this->dateOfBirth,
			'period' => $this->period,
			'awfTariff' => $this->awfTariff,
			'aofTariff' => $this->aofTariff,
			'whkPercentage' => $this->whkPercentage,
			'verzekeringsplichtig' => $this->verzekeringsplichtig,
			'jurisdiction' => $this->jurisdiction,
			'thirtyPercentRulingRate' => $this->thirtyPercentRulingRate,
		];
	}//end alwaysFields()

	/**
	 * The keys present only for a special payment, a non-default ZVW mode,
	 * an RVU threshold or a pension participant, in snapshot order.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-engine-shall-tax-a-special-payment-at-the-special-rate-req-rsp-001
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-001
	 */
	private function conditionalFields(): array {
		$data = [];
		if ($this->special->isEmpty() === false) {
			$data['specialPaymentCents'] = $this->special->specialPaymentCents;
			$data['annualWageReferenceCents'] = $this->special->annualWageReferenceCents;
			$data['endOfYearRate'] = $this->special->endOfYearRate;
		}

		if ($this->zvwMode !== 'werkgeversheffing') {
			$data['zvwMode'] = $this->zvwMode;
		}

		if ($this->rvuThresholdCents > 0) {
			$data['rvuThresholdCents'] = $this->rvuThresholdCents;
			$data['rvuFinalLevyRate'] = $this->rvuFinalLevyRate;
		}

		if ($this->pension->isEmpty() === false) {
			$data['pensionBaseCents'] = $this->pension->pensionBaseCents;
			$data['pensionEmployeePercentage'] = $this->pension->employeePercentage;
			$data['pensionEmployerPercentage'] = $this->pension->employerPercentage;
		}

		return $data;
	}//end conditionalFields()

	/**
	 * The canonical-JSON serialization of this instance (audit-trail-payroll
	 * design.md D1): sorted keys, no whitespace — the
	 * `AuditHashService::getCanonicalJson()` precedent for "canonical" in
	 * this codebase, applied to a value object instead of an audit row. This
	 * is the exact string `PayrollRunService::generate()` stamps onto
	 * `Payslip.engineInputSnapshot` (REQ-AUDP-001).
	 *
	 * @return string
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-001
	 */
	public function toCanonicalJson(): string {
		$data = $this->toArray();
		ksort($data);

		return (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}//end toCanonicalJson()

	/**
	 * Reconstruct a `CalculationInput` from a decoded
	 * `Payslip.engineInputSnapshot` (the `toCanonicalJson()` inverse) — the
	 * `occ humaniq:payroll:reproduce` entry point (REQ-AUDP-002): recomputing a
	 * sealed payslip from ITS OWN stored snapshot, never from the live
	 * Employee/EmploymentContract state.
	 *
	 * @param string $json A `toCanonicalJson()`-produced string (or any JSON object carrying the same eleven keys).
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When `$json` does not decode to a JSON object.
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public static function fromCanonicalJson(string $json): self {
		$decoded = json_decode($json, true);
		if (json_last_error() !== JSON_ERROR_NONE || is_array($decoded) === false) {
			throw new InvalidArgumentException('CalculationInput: engineInputSnapshot is not valid JSON (' . json_last_error_msg() . ').');
		}

		return self::fromDecoded($decoded);
	}//end fromCanonicalJson()

	/**
	 * Reconstruct a `CalculationInput` from an ALREADY-decoded
	 * `engineInputSnapshot` array — live-verified against 8080: OpenRegister's
	 * `MagicMapper::rowToObjectEntity()` (`lib/Db/MagicMapper.php`, "Decode
	 * JSON values") blanket `json_decode()`s any string column value that
	 * happens to parse as valid JSON, REGARDLESS of the schema's declared
	 * `type: string` — so every read of `engineInputSnapshot` through
	 * `ObjectService` (the only path this app uses) comes back as a PHP
	 * array, never the raw string `toCanonicalJson()` wrote. Only a
	 * direct-SQL read (or a hand-built test fixture, pre-audit-trail-payroll
	 * `NlEngineChecksTest` style) ever sees the literal JSON string, which is
	 * why `fromCanonicalJson()` (string input) still exists and is kept for
	 * that case, delegating here.
	 *
	 * @param array<string, mixed> $decoded The decoded snapshot fields.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public static function fromDecoded(array $decoded): self {
		return new self(
			wage: self::wageFrom($decoded),
			levies: self::leviesFrom($decoded),
			special: self::specialFrom($decoded),
			pension: self::pensionFrom($decoded)
		);

	}//end fromDecoded()

	/**
	 * The wage inputs of a decoded snapshot.
	 *
	 * @param array<string, mixed> $decoded The decoded snapshot fields.
	 *
	 * @return CalculationWage
	 */
	private static function wageFrom(array $decoded): CalculationWage {
		return new CalculationWage(
			grossMonthlySalaryCents: (int)($decoded['grossMonthlySalaryCents'] ?? 0),
			dateOfBirth: (($decoded['dateOfBirth'] ?? null) !== null ? (string)$decoded['dateOfBirth'] : null),
			period: (string)($decoded['period'] ?? ''),
			jurisdiction: (string)($decoded['jurisdiction'] ?? 'NL')
		);

	}//end wageFrom()

	/**
	 * The levy elections and tariffs of a decoded snapshot.
	 *
	 * @param array<string, mixed> $decoded The decoded snapshot fields.
	 *
	 * @return CalculationLevies
	 */
	private static function leviesFrom(array $decoded): CalculationLevies {
		return new CalculationLevies(
			wageTax: new WageTaxElection(
				taxTableColor: (string)($decoded['taxTableColor'] ?? ''),
				loonheffingskortingToegepast: (($decoded['loonheffingskortingToegepast'] ?? false) === true),
				thirtyPercentRulingRate: (float)($decoded['thirtyPercentRulingRate'] ?? 0.0)
			),
			insurance: self::insuranceFrom($decoded),
			rvuThresholdCents: (int)($decoded['rvuThresholdCents'] ?? 0),
			rvuFinalLevyRate: (float)($decoded['rvuFinalLevyRate'] ?? 0.0)
		);

	}//end leviesFrom()

	/**
	 * The employee insurance tariffs of a decoded snapshot.
	 *
	 * @param array<string, mixed> $decoded The decoded snapshot fields.
	 *
	 * @return InsuranceTariffs
	 */
	private static function insuranceFrom(array $decoded): InsuranceTariffs {
		return new InsuranceTariffs(
			awfTariff: (string)($decoded['awfTariff'] ?? ''),
			aofTariff: (string)($decoded['aofTariff'] ?? ''),
			whkPercentage: (float)($decoded['whkPercentage'] ?? 0.0),
			verzekeringsplichtig: (($decoded['verzekeringsplichtig'] ?? true) === true),
			zvwMode: (string)($decoded['zvwMode'] ?? 'werkgeversheffing')
		);

	}//end insuranceFrom()

	/**
	 * The special payment, never negative of a decoded snapshot.
	 *
	 * @param array<string, mixed> $decoded The decoded snapshot fields.
	 *
	 * @return SpecialPayment
	 */
	private static function specialFrom(array $decoded): SpecialPayment {
		return new SpecialPayment(
			specialPaymentCents: max(0, (int)($decoded['specialPaymentCents'] ?? 0)),
			annualWageReferenceCents: max(0, (int)($decoded['annualWageReferenceCents'] ?? 0)),
			endOfYearRate: max(0.0, (float)($decoded['endOfYearRate'] ?? 0.0))
		);

	}//end specialFrom()

	/**
	 * The pension premium, never negative of a decoded snapshot.
	 *
	 * @param array<string, mixed> $decoded The decoded snapshot fields.
	 *
	 * @return PensionPremium
	 */
	private static function pensionFrom(array $decoded): PensionPremium {
		return new PensionPremium(
			pensionBaseCents: max(0, (int)($decoded['pensionBaseCents'] ?? 0)),
			employeePercentage: max(0.0, (float)($decoded['pensionEmployeePercentage'] ?? 0.0)),
			employerPercentage: max(0.0, (float)($decoded['pensionEmployerPercentage'] ?? 0.0))
		);

	}//end pensionFrom()

}//end class
