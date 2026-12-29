<?php

/**
 * Humaniq BenefitEntitlementPay
 *
 * What a benefit entitlement pays in one wage period, and under which special
 * regime: whether the entitlement is payable in the period, its gross amount
 * (a fixed monthly amount, or a percentage schedule of a reference salary,
 * less the income to offset), the regime key its kind selects, and why a
 * regime read from the tables may not be paid under yet. Pure: no I/O.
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
 * @spec openspec/specs/payroll-special-regimes/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll;

use DateTimeImmutable;
use RuntimeException;

/**
 * The period amount and regime of one benefit entitlement.
 */
final class BenefitEntitlementPay {

	/**
	 * The regime a contract of this type is paid under.
	 *
	 * @var array<string, string>
	 */
	private const CONTRACT_REGIMES = ['political-office' => 'politiek-ambt'];

	/**
	 * The regime an entitlement of this kind is paid under.
	 *
	 * @var array<string, string>
	 */
	private const KIND_REGIMES = [
		'rvu' => 'rvu',
		'wachtgeld' => 'wachtgeld',
	];

	/**
	 * Whether the entitlement is active and pays in the period: its start and
	 * end cover the period and, when both name one, it belongs to the run's
	 * administration. A lump sum pays only in its own month.
	 *
	 * @param array<string, mixed> $entitlement      The BenefitEntitlement row.
	 * @param string               $period           The wage period, `YYYY-MM`.
	 * @param string               $administrationId The run's administration.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	public static function paysIn(array $entitlement, string $period, string $administrationId): bool {
		if ((string)($entitlement['status'] ?? '') !== 'active') {
			return false;
		}

		if (self::inAdministration(entitlement: $entitlement, administrationId: $administrationId) === false) {
			return false;
		}

		if ((string)($entitlement['paymentMode'] ?? '') === 'lump-sum') {
			return trim((string)($entitlement['lumpSumPeriod'] ?? '')) === $period;
		}

		return self::coversMonth(entitlement: $entitlement, period: $period);
	}//end paysIn()

	/**
	 * Whether an entitlement belongs to the administration the run is for; one
	 * without an administration, or a run without one, belongs everywhere.
	 *
	 * @param array<string, mixed> $entitlement      The BenefitEntitlement.
	 * @param string               $administrationId The run's administration.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	private static function inAdministration(array $entitlement, string $administrationId): bool {
		$own = trim((string)($entitlement['administrationId'] ?? ''));

		return $own === '' || $administrationId === '' || $own === $administrationId;
	}//end inAdministration()

	/**
	 * Whether the period lies between the entitlement's start month and its end month, if any.
	 *
	 * @param array<string, mixed> $entitlement The BenefitEntitlement.
	 * @param string               $period      The run period (YYYY-MM).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	private static function coversMonth(array $entitlement, string $period): bool {
		$first = self::monthOf((string)($entitlement['startDate'] ?? ''));
		if ($first === null || $first > $period) {
			return false;
		}

		$last = self::monthOf((string)($entitlement['endDate'] ?? ''));

		return $last === null || $last >= $period;
	}//end coversMonth()

	/**
	 * The regime key an entitlement's kind selects, or null for an unknown kind.
	 *
	 * @param array<string, mixed> $entitlement The BenefitEntitlement row.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	public static function regimeOfEntitlement(array $entitlement): ?string {
		return (self::KIND_REGIMES[(string)($entitlement['kind'] ?? '')] ?? null);
	}//end regimeOfEntitlement()

	/**
	 * The wage kind an entitlement records (`former-employment` or
	 * `current-employment`), or null when it records none, so the regime
	 * reads its default.
	 *
	 * @param array<string, mixed> $entitlement The BenefitEntitlement row.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	public static function wageKindOf(array $entitlement): ?string {
		$kind = trim((string)($entitlement['wageKind'] ?? ''));

		return $kind === '' ? null : $kind;
	}//end wageKindOf()

	/**
	 * The regime key a contract's type selects, or null for an ordinary contract.
	 *
	 * @param array<string, mixed>|null $contract The EmploymentContract row.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	public static function regimeOfContract(?array $contract): ?string {
		if ($contract === null) {
			return null;
		}

		return (self::CONTRACT_REGIMES[(string)($contract['type'] ?? '')] ?? null);
	}//end regimeOfContract()

	/**
	 * Read a regime from the tables, or the reason it may not be paid under:
	 * the tables carry no such regime, or one of its leaves is unverified.
	 *
	 * A regime whose treatment depends on the wage kind reads the set for the
	 * given one (an entitlement's `wageKind`); null reads the default.
	 *
	 * @param TaxTables   $tables   The run's tables.
	 * @param string      $regime   The regime key.
	 * @param string|null $wageKind The wage kind of the pay, or null.
	 *
	 * @return array{regime: array<string, mixed>|null, reason: string|null}
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	public static function readRegime(TaxTables $tables, string $regime, ?string $wageKind=null): array {
		try {
			$values = $tables->specialRegime(regime: $regime, wageKind: $wageKind);
		} catch (RuntimeException $e) {
			$what = ($wageKind === null ? $regime : $regime . ' (' . $wageKind . ')');
			return ['regime' => null, 'reason' => 'regime-unverified (de tabellen ' . $tables->documentId() . ' kennen het regime ' . $what . ' niet)'];
		}

		if ($values['unverified'] !== []) {
			return ['regime' => null, 'reason' => 'regime-unverified (niet bevestigd: ' . implode(', ', $values['unverified']) . ')'];
		}

		return ['regime' => $values, 'reason' => null];
	}//end readRegime()

	/**
	 * The gross the entitlement pays in the period, in cents, or the reason it
	 * cannot be computed. A periodic benefit pays its fixed monthly amount or,
	 * with a reference salary, the schedule's percentage of it for the month
	 * counted from the start date; the income to offset comes off, never below
	 * zero. A lump sum pays its amount.
	 *
	 * @param array<string, mixed> $entitlement The BenefitEntitlement row.
	 * @param string               $period      The wage period, `YYYY-MM`.
	 *
	 * @return array{cents: int, reason: string|null}
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	public static function grossFor(array $entitlement, string $period): array {
		if ((string)($entitlement['paymentMode'] ?? '') === 'lump-sum') {
			return self::amount(euros: ($entitlement['lumpSumAmount'] ?? null), offset: 0.0, what: 'lumpSumAmount');
		}

		$offset = (float)($entitlement['offsetIncomeMonthly'] ?? 0.0);
		if (is_numeric($entitlement['monthlyAmount'] ?? null) === true) {
			return self::amount(euros: $entitlement['monthlyAmount'], offset: $offset, what: 'monthlyAmount');
		}

		$reference = ($entitlement['referenceSalary'] ?? null);
		if (is_numeric($reference) === false) {
			return ['cents' => 0, 'reason' => 'no-amount (de uitkering noemt geen maandbedrag en geen referentiesalaris)'];
		}

		$month = self::monthNumber(startDate: (string)($entitlement['startDate'] ?? ''), period: $period);
		$percentage = self::scheduledPercentage(schedule: (array)($entitlement['schedule'] ?? []), month: $month);
		if ($percentage === null) {
			return ['cents' => 0, 'reason' => 'no-amount (het schema dekt maand ' . $month . ' van de uitkering niet)'];
		}

		return self::amount(euros: ((float)$reference * $percentage / 100), offset: $offset, what: 'schedule');
	}//end grossFor()

	/**
	 * The percentage of the first schedule stretch covering a month of the
	 * entitlement, or null when none covers it.
	 *
	 * @param array<int|string, mixed> $schedule The entitlement's schedule.
	 * @param int                      $month    The month of the entitlement, from 1.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	private static function scheduledPercentage(array $schedule, int $month): float|null {
		foreach ($schedule as $stretch) {
			if (is_array($stretch) === true && self::stretchCovers(stretch: $stretch, month: $month) === true) {
				return (float)($stretch['percentage'] ?? 0.0);
			}
		}

		return null;
	}//end scheduledPercentage()

	/**
	 * Whether a schedule stretch runs through a month of the sickness.
	 *
	 * @param array<string, mixed> $stretch The stretch: fromMonth, toMonth, percentage.
	 * @param int                  $month   The month of the sickness, 1-based.
	 *
	 * @return bool
	 */
	private static function stretchCovers(array $stretch, int $month): bool {
		return $month >= (int)($stretch['fromMonth'] ?? 0) && $month <= (int)($stretch['toMonth'] ?? 0);
	}//end stretchCovers()

	/**
	 * A euro amount less the offset, in cents, never below zero.
	 *
	 * @param mixed  $euros  The amount.
	 * @param float  $offset The income to offset.
	 * @param string $what   The field, for the reason.
	 *
	 * @return array{cents: int, reason: string|null}
	 */
	private static function amount(mixed $euros, float $offset, string $what): array {
		if (is_numeric($euros) === false) {
			return ['cents' => 0, 'reason' => 'no-amount (' . $what . ' ontbreekt)'];
		}

		return ['cents' => max(0, (int)round((((float)$euros - $offset) * 100))), 'reason' => null];
	}//end amount()

	/**
	 * Whether the entitlement is paid once, as a lump sum.
	 *
	 * @param array<string, mixed> $entitlement The BenefitEntitlement.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md#scenario-a-lump-sum-at-the-special-rate
	 */
	public static function isLumpSum(array $entitlement): bool {
		return (string)($entitlement['paymentMode'] ?? '') === 'lump-sum';
	}//end isLumpSum()

	/**
	 * The months a lump sum covers: its start month to its end month, both
	 * counted, or null when either date is missing or the end lies before
	 * the start.
	 *
	 * @param array<string, mixed> $entitlement The BenefitEntitlement.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md#scenario-a-lump-sum-at-the-special-rate
	 */
	public static function monthsCovered(array $entitlement): ?int {
		$last = self::monthOf((string)($entitlement['endDate'] ?? ''));
		if ($last === null) {
			return null;
		}

		$months = self::monthNumber(startDate: (string)($entitlement['startDate'] ?? ''), period: $last);

		return $months > 0 ? $months : null;
	}//end monthsCovered()

	/**
	 * The month of the benefit the period is, counting the start month as 1.
	 *
	 * @param string $startDate The entitlement's start date.
	 * @param string $period    The wage period, `YYYY-MM`.
	 *
	 * @return int
	 */
	private static function monthNumber(string $startDate, string $period): int {
		$first = self::monthOf($startDate);
		if ($first === null) {
			return 0;
		}

		[$fromYear, $fromMonth] = array_map('intval', explode('-', $first));
		[$year, $month] = array_map('intval', explode('-', $period));

		return ((($year - $fromYear) * 12) + ($month - $fromMonth) + 1);
	}//end monthNumber()

	/**
	 * The `YYYY-MM` month of a date, or null when it is empty or not a date.
	 *
	 * @param string $date The date.
	 *
	 * @return string|null
	 */
	private static function monthOf(string $date): ?string {
		$date = trim($date);
		if ($date === '') {
			return null;
		}

		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
		if ($parsed === false) {
			return null;
		}

		return $parsed->format('Y-m');
	}//end monthOf()

}//end class
