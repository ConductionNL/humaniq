<?php

/**
 * Employment Terms Resolver
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Answers "what terms actually apply to THIS contract" for the terms that are
 * normally collective and occasionally individual: overwerktoeslag and
 * vakantiedagen.
 *
 * Terms are company-wide by default. A CAO is a collective agreement — it is
 * the norm, and an individual contract departing from it is the exception. So
 * resolution is **inherit first, override second**:
 *
 *   1. the contract's own value, when it carries one;
 *   2. otherwise the CAO the contract names, via {@see CaoRegistry};
 *   3. otherwise nothing — `null`, never a fabricated default.
 *
 * Every resolution reports WHERE it came from. A term that cannot say whether
 * it is the collective norm or a negotiated exception is unusable in a
 * conversation with an employee, a works council or an auditor, and the
 * provenance is exactly what someone asks for first.
 *
 * Two deliberate rules:
 *
 * - **An override wins IN FULL; it is never merged per category.** Taking
 *   `zondag` from the contract and `zaterdag` from the CAO would produce a set
 *   of terms that exists in neither document and that nobody agreed to.
 * - **An override MUST carry a reason.** Departing from a collective agreement
 *   is something a person decided and a person must be able to justify; an
 *   unexplained override is indistinguishable from a data-entry error, and it
 *   feeds a cost figure that reaches a statutory submission.
 *
 * Resolving to `null` is a first-class outcome, not a failure. The CAO corpus
 * marks unconfirmed figures `verified: false` / `placeholder: true` and
 * `CaoRegistry` deliberately resolves those to null, so a CAO whose overtime
 * article has not been transcribed yields no uplift rather than an invented
 * one. This service preserves that: no terms means no overtime addition, which
 * is a visible gap rather than a plausible wrong number.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use InvalidArgumentException;
use OCA\Humaniq\Kernel\Contracts\EmploymentTermsResolverInterface;
use OCA\Humaniq\Standards\CaoRegistry;
use Override;

/**
 * Resolves CAO-inherited employment terms with contract-level overrides.
 */
class EmploymentTermsResolver implements EmploymentTermsResolverInterface {

	/**
	 * The term came from the contract itself, departing from the CAO.
	 *
	 * @var string
	 */
	public const SOURCE_CONTRACT = 'contract-override';

	/**
	 * The field that must explain each CAO override.
	 *
	 * @var array<string, string>
	 */
	private const OVERRIDE_REASON_FIELDS = [
		'overtimeToeslagPercentages' => 'overtimeTermsOverrideReason',
		'leaveEntitlementOverrideDays' => 'leaveTermsOverrideReason',
	];

	/**
	 * The term was inherited from the CAO the contract names.
	 *
	 * @var string
	 */
	public const SOURCE_CAO = 'cao';

	/**
	 * Overtime categories, in the order a UI should present them.
	 *
	 * @var string[]
	 */
	public const OVERTIME_CATEGORIES = [
		'doordeweeks',
		'zaterdag',
		'zondag',
		'feestdag',
	];

	/**
	 * Statutory full-time vakantiedagen floor. BW art. 7:634 states the
	 * entitlement as 4 x the contractual weekly working time; at the 5-day
	 * week the corpus's day counts assume, that is 20 days. Expressed in days
	 * here because the CLA corpus and the contract override both speak days —
	 * `nl-verlof-wettelijk-minimum` evaluates the hours form independently.
	 *
	 * @var float
	 */
	public const STATUTORY_LEAVE_DAYS_FULLTIME = 20.0;

	/**
	 * Resolve the overwerktoeslag percentages that apply to one contract.
	 *
	 * Percentages are the SURCHARGE, not the total: `50` means 150% of the
	 * normal hourly wage is paid for that hour.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract as an array.
	 *
	 * @return array{percentages: array<string, float>, source: string, basis: string, caoId: string|null}|null
	 *                                                                                                          Null when neither the contract nor its CAO yields usable terms.
	 *
	 * @throws InvalidArgumentException When an override carries no reason.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CaoRegistry is the read-only registry of the bundled CAO data; it holds no state to inject.
	 */
	public function resolveOvertimeToeslag(array $contract): ?array {
		$override = $this->normalisePercentages(raw: ($contract['overtimeToeslagPercentages'] ?? null));
		if ($override !== null) {
			return $this->overtimeOverride(contract: $contract, override: $override);
		}

		$caoId = $this->caoId(contract: $contract);
		if ($caoId === null) {
			return null;
		}

		$percentages = CaoRegistry::overtimeToeslagPercentages($caoId);
		if ($percentages === null) {
			return null;
		}

		return [
			'percentages' => $percentages,
			'source' => self::SOURCE_CAO,
			'basis' => $caoId,
			'caoId' => $caoId,
		];

	}//end resolveOvertimeToeslag()

	/**
	 * The contract's explained overtime override, refused when it is worse than the CAO.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract.
	 * @param array<string, float> $override The normalised override percentages.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the override is unexplained or worse than the CAO.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CaoRegistry is the read-only registry of the bundled CAO data; it holds no state to inject.
	 */
	private function overtimeOverride(array $contract, array $override): array {
		$reason = self::overrideReason(contract: $contract, overrideField: 'overtimeToeslagPercentages');

		$caoId = $this->caoId(contract: $contract);
		$this->assertOvertimeNotWorse(
			override: $override,
			collective: ($caoId === null ? null : CaoRegistry::overtimeToeslagPercentages($caoId))
		);

		return [
			'percentages' => $override,
			'source' => self::SOURCE_CONTRACT,
			'basis' => $reason,
			'caoId' => $caoId,
		];

	}//end overtimeOverride()

	/**
	 * The trimmed reason a contract gives for departing from its CAO.
	 *
	 * @param array<string, mixed> $contract      The EmploymentContract.
	 * @param string               $overrideField The override field the reason explains.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the contract gives none.
	 */
	private static function overrideReason(array $contract, string $overrideField): string {
		$reasonField = self::OVERRIDE_REASON_FIELDS[$overrideField];
		$reason = trim((string)($contract[$reasonField] ?? ''));
		if ($reason === '') {
			throw new InvalidArgumentException(
				$overrideField . ' is set without ' . $reasonField . '; '
				. 'a contract departing from its CAO must say why'
			);
		}

		return $reason;

	}//end overrideReason()

	/**
	 * The CAO components a contract names, resolved (payroll-cao-components
	 * D2); see CaoComponentTerms.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract as an array.
	 *
	 * @return array{components: list<array<string, mixed>>, unresolved: list<string>, unknown: list<string>}
	 *
	 * @throws InvalidArgumentException When an override has no reason or is below the agreement.
	 *
	 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-002
	 */
	#[Override]
	public function resolveComponents(array $contract): array {
		return (new CaoComponentTerms())->resolve(contract: $contract);
	}//end resolveComponents()

	/**
	 * Resolve the full-time vakantiedagen entitlement for one contract.
	 *
	 * Statutory minimums are NOT applied here — `nl-verlof-wettelijk-minimum`
	 * evaluates the resulting entitlement, so an override below the wettelijk
	 * minimum surfaces as a violation rather than being silently corrected
	 * into compliance by this resolver.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract as an array.
	 *
	 * @return array{days: array<string, float>, source: string, basis: string, caoId: string|null}|null
	 *                                                                                                   Null when neither the contract nor its CAO yields usable terms.
	 *
	 * @throws InvalidArgumentException When an override carries no reason.
	 */
	public function resolveLeaveEntitlementDays(array $contract): ?array {
		$override = $this->normaliseLeaveDays(raw: ($contract['leaveEntitlementOverrideDays'] ?? null));
		if ($override !== null) {
			$reason = self::overrideReason(contract: $contract, overrideField: 'leaveEntitlementOverrideDays');

			$caoId = $this->caoId(contract: $contract);
			$this->assertLeaveNotWorse(override: $override, caoId: $caoId);

			return [
				'days' => $override,
				'source' => self::SOURCE_CONTRACT,
				'basis' => $reason,
				'caoId' => $caoId,
			];
		}

		$caoId = $this->caoId(contract: $contract);
		$days = ($caoId === null ? null : self::caoLeaveDays($caoId));
		if ($days === null) {
			return null;
		}

		return [
			'days' => $days,
			'source' => self::SOURCE_CAO,
			'basis' => $caoId,
			'caoId' => $caoId,
		];

	}//end resolveLeaveEntitlementDays()

	/**
	 * The statutory and extra leave days of a CAO's usable leave leaf, or null.
	 *
	 * @param string $caoId The CAO id.
	 *
	 * @return array<string, float>|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CaoRegistry is the read-only registry of the bundled CAO data; it holds no state to inject.
	 */
	private static function caoLeaveDays(string $caoId): ?array {
		$cao = CaoRegistry::get($caoId);
		$leaf = ($cao['leaveEntitlement'] ?? null);
		// Re-uses CaoRegistry's own usability lever indirectly: minLeaveHours
		// returns null for an unverified/placeholder leaf, so asking it with a
		// nominal week tells us whether the leaf may be read at all without
		// duplicating the verified/placeholder logic here.
		if (CaoRegistry::minLeaveHours($caoId, 40.0) === null || is_array($leaf) === false) {
			return null;
		}

		$value = (array)($leaf['value'] ?? []);
		return [
			'vakantiedagenWettelijk' => (float)($value['vakantiedagenWettelijk'] ?? 0),
			'vakantiedagenBovenwettelijk' => (float)($value['vakantiedagenBovenwettelijk'] ?? 0),
		];

	}//end caoLeaveDays()

	/**
	 * Project a contract's overtime terms into the cost ADDITION shape
	 * {@see EmployeeCostRateService} accepts, for one overtime category.
	 *
	 * This is the join between the two halves: the terms say "Sunday overtime
	 * carries a 100% surcharge", the cost rate needs "+100% of the wage base
	 * on that hour". Expressed as a PERCENTAGE addition rather than a
	 * pre-computed cents figure, so it resolves against whichever wage base
	 * applies to the employee rather than against one captured here.
	 *
	 * Returns null when no terms resolve — a CLA whose overtime article has
	 * not been transcribed yields no uplift rather than an invented one, and
	 * an absent addition is a visible gap where a zero would look like an
	 * answer.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract as an array.
	 * @param string $category Overtime category (see OVERTIME_CATEGORIES).
	 *
	 * @return array{key: string, percentageOfWage: float, source: string, basis: string}|null
	 *
	 * @throws InvalidArgumentException When an override carries no reason or is less favourable.
	 */
	public function overtimeAdditionFor(array $contract, string $category): ?array {
		$terms = $this->resolveOvertimeToeslag(contract: $contract);
		if ($terms === null) {
			return null;
		}

		$percentage = ($terms['percentages'][$category] ?? null);
		if ($percentage === null) {
			return null;
		}

		return [
			'key' => EmployeeCostRateService::ADDITION_OVERTIME,
			'percentageOfWage' => (float)$percentage,
			'source' => $terms['source'],
			'basis' => 'Overwerktoeslag ' . $category . ' ' . $percentage . '% — ' . $terms['basis'],
		];

	}//end overtimeAdditionFor()

	/**
	 * How overtime is settled when the employee does not choose: `time` when
	 * the contract's CAO says tijd-voor-tijd in a confirmed leaf, else `pay`
	 * (time-hours-and-overtime-to-payroll D3).
	 *
	 * @param array<string, mixed> $contract The EmploymentContract as an array.
	 *
	 * @return string `pay` or `time`.
	 *
	 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-002
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CaoRegistry is the read-only registry of the bundled CAO data; it holds no state to inject.
	 */
	public function overtimeCompensationFor(array $contract): string {
		$caoId = $this->caoId(contract: $contract);
		if ($caoId !== null && CaoRegistry::overtimeCompensationPreference($caoId) === 'tijd-voor-tijd') {
			return 'time';
		}

		return 'pay';
	}//end overtimeCompensationFor()

	/**
	 * Refuse an overtime override that is LESS favourable than the collective
	 * terms it departs from.
	 *
	 * A collective labour agreement is a floor, not a menu: an individual
	 * contract may improve on it, never undercut it. Because an override wins
	 * in full rather than merging, this check also catches the quieter version
	 * of the same thing — an override that silently OMITS a category the CLA
	 * pays a surcharge for, which removes that surcharge entirely.
	 *
	 * @param array<string, float> $override The contract's percentages.
	 * @param array<string, float>|null $collective The CLA's percentages, when resolvable.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When any category is absent or lower.
	 */
	private function assertOvertimeNotWorse(array $override, array|null $collective): void {
		if ($collective === null) {
			return;
		}

		foreach ($collective as $category => $collectivePercentage) {
			if (array_key_exists($category, $override) === false) {
				throw new InvalidArgumentException(
					'the overtime override omits "' . $category . '", which the collective labour agreement '
					. 'pays ' . $collectivePercentage . '% for; an individual contract may improve on '
					. 'collective terms, never drop them'
				);
			}

			if ($override[$category] < $collectivePercentage) {
				throw new InvalidArgumentException(
					'the overtime override pays ' . $override[$category] . '% for "' . $category . '" where the '
					. 'collective labour agreement pays ' . $collectivePercentage . '%; an individual contract '
					. 'may improve on collective terms, never undercut them'
				);
			}
		}//end foreach

	}//end assertOvertimeNotWorse()

	/**
	 * Refuse a leave override that is LESS favourable than the collective
	 * terms or than the statutory floor.
	 *
	 * Two floors apply and the stricter one wins: BW art. 7:634's statutory
	 * minimum, which no agreement of any kind may go under, and the CLA's own
	 * entitlement where it is resolvable and higher.
	 *
	 * This REPLACES an earlier reading in which a below-minimum override was
	 * stored as given and left for `nl-verlof-wettelijk-minimum` to flag. That
	 * treated an unlawful term as data to be reported on; refusing the write
	 * means it never becomes a term of employment in the first place, which is
	 * what "may not be worse than the law" actually requires.
	 *
	 * @param array<string, float> $override The contract's day counts.
	 * @param string|null $caoId The CLA id, when the contract names one.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the override falls below either floor.
	 */
	private function assertLeaveNotWorse(array $override, string|null $caoId): void {
		$overrideTotal = (($override['vakantiedagenWettelijk'] ?? 0.0)
			+ ($override['vakantiedagenBovenwettelijk'] ?? 0.0));

		if ($overrideTotal < self::STATUTORY_LEAVE_DAYS_FULLTIME) {
			throw new InvalidArgumentException(
				'the leave override grants ' . $overrideTotal . ' full-time days, below the statutory minimum of '
				. self::STATUTORY_LEAVE_DAYS_FULLTIME . ' (BW art. 7:634); no agreement may go under the law'
			);
		}

		if ($caoId === null) {
			return;
		}

		// Only a usable leaf is a floor: an unconfirmed figure must not block a legitimate override.
		$leave = self::caoLeaveDays(caoId: $caoId);
		if ($leave === null) {
			return;
		}

		$collectiveDays = ($leave['vakantiedagenWettelijk'] + $leave['vakantiedagenBovenwettelijk']);

		if ($overrideTotal < $collectiveDays) {
			throw new InvalidArgumentException(
				'the leave override grants ' . $overrideTotal . ' full-time days where the collective labour '
				. 'agreement grants ' . $collectiveDays . '; an individual contract may improve on collective '
				. 'terms, never undercut them'
			);
		}

	}//end assertLeaveNotWorse()

	/**
	 * The CAO id the contract names, if any.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract as an array.
	 *
	 * @return string|null Null when the contract names no CAO.
	 */
	private function caoId(array $contract): ?string {
		$caoId = trim((string)($contract['cao'] ?? ''));

		return ($caoId === '' ? null : $caoId);
	}//end caoId()

	/**
	 * Coerce a raw override map into numeric surcharge percentages.
	 *
	 * @param mixed $raw Raw override value.
	 *
	 * @return array<string, float>|null Null when the override is absent or carries no numeric entry.
	 */
	private function normalisePercentages(mixed $raw): array|null {
		if (is_array($raw) === false) {
			return null;
		}

		$out = [];
		foreach ($raw as $category => $percentage) {
			if (is_numeric($percentage) === false) {
				continue;
			}

			self::assertNotNegative(value: (float)$percentage, message: 'an overwerktoeslag percentage must not be negative, got: ' . $percentage . ' for "' . $category . '"');

			$out[(string)$category] = (float)$percentage;
		}

		return ($out === [] ? null : $out);
	}//end normalisePercentages()

	/**
	 * Coerce a raw leave override into numeric day counts.
	 *
	 * @param mixed $raw Raw override value.
	 *
	 * @return array<string, float>|null Null when the override is absent or carries no numeric entry.
	 */
	private function normaliseLeaveDays(mixed $raw): array|null {
		if (is_array($raw) === false) {
			return null;
		}

		$out = [];
		foreach (['vakantiedagenWettelijk', 'vakantiedagenBovenwettelijk'] as $key) {
			$value = ($raw[$key] ?? null);
			if (is_numeric($value) === false) {
				continue;
			}

			self::assertNotNegative(value: (float)$value, message: 'a leave entitlement must not be negative, got: ' . $value);

			$out[$key] = (float)$value;
		}

		return ($out === [] ? null : $out);
	}//end normaliseLeaveDays()

	/**
	 * Refuse a negative override value.
	 *
	 * @param float  $value   The value.
	 * @param string $message The refusal message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the value is negative.
	 */
	private static function assertNotNegative(float $value, string $message): void {
		if ($value < 0.0) {
			throw new InvalidArgumentException($message);
		}
	}//end assertNotNegative()
}//end class
