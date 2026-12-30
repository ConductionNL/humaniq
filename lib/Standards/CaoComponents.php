<?php

/**
 * The components of a CAO's allowances leaf, in their computable shape.
 *
 * Kept beside CaoRegistry, which loads the corpus: a component is a
 * percentage of wage, a fixed monthly amount or an hourly surcharge with
 * time windows (cao/SCHEMA.md). Only a confirmed leaf (verified, not a
 * placeholder) may be paid from (payroll-cao-components D1).
 *
 * @category Standards
 * @package  OCA\Humaniq\Standards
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
 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards;

/**
 * Reads and normalises CAO components.
 *
 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-001
 */
final class CaoComponents {

	/**
	 * The component kinds a CAO allowance can have (cao/SCHEMA.md).
	 *
	 * @var list<string>
	 */
	public const COMPONENT_KINDS = ['percentage-of-wage', 'fixed-monthly', 'hourly-surcharge'];

	/**
	 * The components of a CAO's confirmed allowances leaf, keyed by
	 * component key, or null when the CAO is unknown, the leaf is unverified
	 * or a placeholder, or it holds no component (payroll-cao-components D1).
	 *
	 * @param string $caoId The CAO id.
	 *
	 * @return array<string, array<string, mixed>>|null
	 *
	 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CaoRegistry is the static accessor of the CAO corpus, loaded once per process; every reader of the corpus calls it statically.
	 */
	public static function confirmed(string $caoId): ?array {
		$cao = CaoRegistry::get($caoId);
		$leaf = ($cao['allowances'] ?? null);
		if (CaoRegistry::isUsableLeaf($leaf) === false) {
			return null;
		}

		$components = self::declared($caoId);
		return ($components === [] ? null : $components);
	}//end confirmed()

	/**
	 * Every component a CAO declares, confirmed or not, normalised: which
	 * keys exist and their kind. Only confirmed() may be paid from.
	 *
	 * @param string $caoId The CAO id.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CaoRegistry is the static accessor of the CAO corpus, loaded once per process; every reader of the corpus calls it statically.
	 */
	public static function declared(string $caoId): array {
		$cao = CaoRegistry::get($caoId);
		$value = (($cao['allowances'] ?? [])['value'] ?? []);
		$components = [];
		foreach ((array)$value as $key => $raw) {
			$component = self::normalise(raw: $raw);
			if ($component !== null) {
				$components[(string)$key] = $component;
			}
		}

		return $components;
	}//end declared()

	/**
	 * One component in its computable form, or null when its kind is not one
	 * of the three. Unknown keys (notes, history) are dropped.
	 *
	 * @param mixed $raw The corpus entry or a contract override.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-001
	 */
	public static function normalise(mixed $raw): ?array {
		if (is_array($raw) === false || in_array(($raw['kind'] ?? null), self::COMPONENT_KINDS, true) === false) {
			return null;
		}

		return array_merge(['kind' => $raw['kind']], self::percentages(raw: $raw), self::amounts(raw: $raw), self::windows(raw: $raw));
	}//end normalise()

	/**
	 * The declared percentages, a non-numeric one as null.
	 *
	 * @param array<string, mixed> $raw The declared component.
	 *
	 * @return array<string, float|null>
	 */
	private static function percentages(array $raw): array {
		$percentages = [];
		foreach (['pct', 'holidayPct'] as $field) {
			if (array_key_exists($field, $raw) === true) {
				$percentages[$field] = (is_numeric($raw[$field]) === true ? (float)$raw[$field] : null);
			}
		}

		return $percentages;
	}//end percentages()

	/**
	 * The numeric declared amounts, in whole cents.
	 *
	 * @param array<string, mixed> $raw The declared component.
	 *
	 * @return array<string, int>
	 */
	private static function amounts(array $raw): array {
		$amounts = [];
		foreach (['amountCents', 'minAmountCents'] as $field) {
			if (is_numeric($raw[$field] ?? null) === true) {
				$amounts[$field] = (int)$raw[$field];
			}
		}

		return $amounts;
	}//end amounts()

	/**
	 * The declared time windows, normalised, when there is a list of them.
	 *
	 * @param array<string, mixed> $raw The declared component.
	 *
	 * @return array{windows?: list<array<string, mixed>>}
	 */
	private static function windows(array $raw): array {
		if (is_array($raw['windows'] ?? null) === false) {
			return [];
		}

		return ['windows' => array_values(array_map(static fn (mixed $window): array => self::normaliseWindow(raw: $window), $raw['windows']))];
	}//end windows()

	/**
	 * One surcharge window: days (weekday names, null when not transcribed),
	 * from and to (HH:MM, null when not transcribed; `to` may be 24:00, and
	 * a `from` after `to` crosses midnight into the next day) and pct.
	 *
	 * @param mixed $raw The window.
	 *
	 * @return array{label: string|null, days: list<string>|null, from: string|null, to: string|null, pct: float}
	 */
	private static function normaliseWindow(mixed $raw): array {
		$raw = (array)$raw;

		return [
			'label' => (isset($raw['label']) === true ? (string)$raw['label'] : null),
			'days' => self::windowDays(days: ($raw['days'] ?? null)),
			'from' => self::windowTime(value: ($raw['from'] ?? null)),
			'to' => self::windowTime(value: ($raw['to'] ?? null)),
			'pct' => (float)($raw['pct'] ?? 0),
		];
	}//end normaliseWindow()

	/**
	 * The weekday names of a window, lower-cased; null when not transcribed.
	 *
	 * @param mixed $days The days as written.
	 *
	 * @return list<string>|null
	 *
	 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-001
	 */
	private static function windowDays(mixed $days): array|null {
		if (is_array($days) === false) {
			return null;
		}

		return array_values(array_map(static fn (mixed $day): string => strtolower((string)$day), $days));
	}//end windowDays()

	/**
	 * A window time as HH:MM (up to 24:00); null when absent or malformed.
	 *
	 * @param mixed $value The time as written.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-001
	 */
	private static function windowTime(mixed $value): string|null {
		if (is_string($value) === true && preg_match('/^([01]\d|2[0-4]):[0-5]\d$/', $value) === 1) {
			return $value;
		}

		return null;
	}//end windowTime()

}//end class
