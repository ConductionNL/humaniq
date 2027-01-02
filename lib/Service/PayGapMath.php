<?php

/**
 * Pay gap arithmetic
 *
 * The two sums the pay transparency report repeats for every group: the mean
 * of a list of hourly or variable pay figures and the gap in percent between
 * the men's and the women's figure.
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
 * @spec openspec/specs/pay-transparency/spec.md#REQ-PTR-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Mean and gap arithmetic for the pay transparency report.
 *
 * @spec openspec/specs/pay-transparency/spec.md#REQ-PTR-001
 */
final class PayGapMath {

	/**
	 * The mean; null for nothing.
	 *
	 * @param array<int, float> $values The values.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/pay-transparency/spec.md#REQ-PTR-001
	 */
	public function mean(array $values): ?float {
		return $values === [] ? null : (array_sum($values) / count($values));
	}//end mean()

	/**
	 * The gap as a percentage of the men's figure; null without one.
	 *
	 * @param float|null $men   The men's figure.
	 * @param float|null $women The women's figure.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/pay-transparency/spec.md#REQ-PTR-001
	 */
	public function gap(float|null $men, float|null $women): float|null {
		if ($men === null || $women === null || $men <= 0.0) {
			return null;
		}

		return round((100.0 * ($men - $women) / $men), 1);
	}//end gap()
}//end class
