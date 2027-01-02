<?php

/**
 * Humaniq ThirdPartyTemplateFigures
 *
 * Reads the totals per payee of the yearly third-party payments report out
 * of the engine's json render of the report template `third-party-payments`.
 * The template's per-payee section is a grouped table: one row per payee
 * with the summed fees, the summed expense allowances and the first and last
 * payment date. This class turns that table into the totals the IB47
 * adapter maps, in the shape and order the report code used before.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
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
 * @spec openspec/specs/third-party-payments/spec.md#requirement-the-yearly-third-party-payments-report-shall-take-its-figures-from-a-report-template-req-ubd-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use RuntimeException;

/**
 * The totals per payee from the `third-party-payments` template's json render.
 *
 * @spec openspec/specs/third-party-payments/spec.md#requirement-the-yearly-third-party-payments-report-shall-take-its-figures-from-a-report-template-req-ubd-004
 */
class ThirdPartyTemplateFigures {

	/**
	 * The title of the template's per-payee section.
	 *
	 * @var string
	 */
	public const PER_PAYEE_SECTION = 'Payments per payee';

	/**
	 * The title of the template's payment dates section.
	 *
	 * @var string
	 */
	public const PAYMENT_DATES_SECTION = 'Payment dates';

	/**
	 * The totals per payee id: cents (fees plus expense allowances), first and
	 * last payment date, ordered by first payment date and then payee id. A row
	 * without a payee id is left out, as the old code skipped such payments.
	 *
	 * The sums come from the per-payee section. The dates come from the payment
	 * dates section, because the engine's grouped min and max are numeric and
	 * would turn a date such as 2026-03-15 into 2026.
	 *
	 * @param array<string, mixed> $render The engine's json render of the template.
	 *
	 * @return array<string, array{cents: int, first: string, last: string}>
	 *
	 * @throws RuntimeException When the per-payee section is missing, or the payment dates section was cut at its limit.
	 *
	 * @spec openspec/specs/third-party-payments/spec.md#scenario-the-template-gives-the-same-figures
	 */
	public function totalsPerPayee(array $render): array {
		self::requireSection(render: $render, title: self::PER_PAYEE_SECTION);
		$dates  = self::datesPerPayee(rows: self::rows(render: $render, title: self::PAYMENT_DATES_SECTION));
		$totals = [];
		foreach (self::rows(render: $render, title: self::PER_PAYEE_SECTION) as $row) {
			$payeeId = (string)($row[0] ?? '');
			if ($payeeId === '') {
				continue;
			}

			$totals[$payeeId] = self::entry(row: $row, dates: ($dates[$payeeId] ?? []));
		}

		uksort($totals, static fn (string $a, string $b): int => [$totals[$a]['first'], $a] <=> [$totals[$b]['first'], $b]);
		return $totals;
	}//end totalsPerPayee()

	/**
	 * The first and last payment date per payee id, compared as text (Y-m-d).
	 *
	 * @param list<array<int, mixed>> $rows The payment dates rows: payee id, paid on.
	 *
	 * @return array<string, array{first: string, last: string}>
	 *
	 * @throws RuntimeException When the list ends with the engine's limit row.
	 */
	private static function datesPerPayee(array $rows): array {
		$dates = [];
		foreach ($rows as $row) {
			$pair = self::dateRow(row: $row);
			if ($pair === null) {
				continue;
			}

			[$payeeId, $paidOn] = $pair;
			$first = ($dates[$payeeId]['first'] ?? $paidOn);
			$last  = ($dates[$payeeId]['last'] ?? $paidOn);
			$dates[$payeeId] = ['first' => min($first, $paidOn), 'last' => max($last, $paidOn)];
		}

		return $dates;
	}//end datesPerPayee()

	/**
	 * One payment dates row as payee id and date, or null when either is missing.
	 *
	 * @param array<int, mixed> $row The row: payee id, paid on.
	 *
	 * @return array{0: string, 1: string}|null
	 *
	 * @throws RuntimeException When the row is the engine's limit row.
	 */
	private static function dateRow(array $row): ?array {
		if (count($row) < 2) {
			throw new RuntimeException('The payment dates section was cut at its limit; the first and last payment dates would be incomplete.');
		}

		$payeeId = (string)($row[0] ?? '');
		$paidOn  = (string)($row[1] ?? '');
		if ($payeeId === '' || $paidOn === '') {
			return null;
		}

		return [$payeeId, $paidOn];
	}//end dateRow()

	/**
	 * One payee's totals: fees plus expense allowances in cents, and its first and last payment date.
	 *
	 * @param array<int, mixed>                   $row   The per-payee row: payee id, fees, expense allowances.
	 * @param array{first?: string, last?: string} $dates The payee's dates.
	 *
	 * @return array{cents: int, first: string, last: string}
	 */
	private static function entry(array $row, array $dates): array {
		return [
			'cents' => ((int)round((float)($row[1] ?? 0) * 100) + (int)round((float)($row[2] ?? 0) * 100)),
			'first' => ($dates['first'] ?? ''),
			'last'  => ($dates['last'] ?? ''),
		];
	}//end entry()

	/**
	 * Refuse a render that has no section with this title, so a missing section never reads as no rows.
	 *
	 * @param array<string, mixed> $render The engine's json render.
	 * @param string               $title  The section title.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the render has no section with this title.
	 */
	private static function requireSection(array $render, string $title): void {
		foreach ((array)($render['sections'] ?? []) as $section) {
			if ((string)($section['title'] ?? '') === $title) {
				return;
			}
		}

		throw new RuntimeException('The report template has no "'.$title.'" section, so no totals can be read.');
	}//end requireSection()

	/**
	 * The table rows of the section with this title; none when the render lacks it.
	 *
	 * @param array<string, mixed> $render The engine's json render.
	 * @param string               $title  The section title.
	 *
	 * @return list<array<int, mixed>>
	 */
	private static function rows(array $render, string $title): array {
		foreach ((array)($render['sections'] ?? []) as $section) {
			if ((string)($section['title'] ?? '') === $title) {
				return array_values((array)($section['table']['rows'] ?? []));
			}
		}

		return [];
	}//end rows()
}//end class
