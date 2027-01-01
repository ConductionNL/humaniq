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
 * @spec openspec/changes/third-party-payments-template/specs/third-party-payments/spec.md#requirement-the-yearly-third-party-payments-report-shall-take-its-figures-from-a-report-template-req-ubd-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * The totals per payee from the `third-party-payments` template's json render.
 *
 * @spec openspec/changes/third-party-payments-template/specs/third-party-payments/spec.md#requirement-the-yearly-third-party-payments-report-shall-take-its-figures-from-a-report-template-req-ubd-004
 */
class ThirdPartyTemplateFigures {

	/**
	 * The title of the template's per-payee section.
	 *
	 * @var string
	 */
	public const PER_PAYEE_SECTION = 'Payments per payee';

	/**
	 * The totals per payee id: cents (fees plus expense allowances), first and
	 * last payment date, ordered by first payment date and then payee id. A row
	 * without a payee id is left out, as the old code skipped such payments.
	 *
	 * @param array<string, mixed> $render The engine's json render of the template.
	 *
	 * @return array<string, array{cents: int, first: string, last: string}>
	 *
	 * @spec openspec/changes/third-party-payments-template/specs/third-party-payments/spec.md#scenario-the-template-gives-the-same-figures
	 */
	public static function totalsPerPayee(array $render): array {
		$totals = [];
		foreach (self::rows(render: $render) as $row) {
			$payeeId = (string)($row[0] ?? '');
			if ($payeeId === '') {
				continue;
			}

			$totals[$payeeId] = [
				'cents' => ((int)round((float)($row[1] ?? 0) * 100) + (int)round((float)($row[2] ?? 0) * 100)),
				'first' => (string)($row[3] ?? ''),
				'last'  => (string)($row[4] ?? ''),
			];
		}

		uksort($totals, static fn (string $a, string $b): int => [$totals[$a]['first'], $a] <=> [$totals[$b]['first'], $b]);
		return $totals;
	}//end totalsPerPayee()

	/**
	 * The table rows of the per-payee section; none when the render lacks it.
	 *
	 * @param array<string, mixed> $render The engine's json render.
	 *
	 * @return list<array<int, mixed>>
	 */
	private static function rows(array $render): array {
		foreach ((array)($render['sections'] ?? []) as $section) {
			if ((string)($section['title'] ?? '') === self::PER_PAYEE_SECTION) {
				return array_values((array)($section['table']['rows'] ?? []));
			}
		}

		return [];
	}//end rows()
}//end class
