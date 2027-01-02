<?php

/**
 * Pay quartiles
 *
 * The gender split per pay quartile of the pay transparency report: the
 * employees who are a woman or a man, ranked by hourly pay and cut into four
 * equal parts, each with its share of women and of men.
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
 * @spec openspec/specs/pay-transparency/spec.md#REQ-PTR-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Cuts the reported employees into four pay quartiles.
 *
 * @spec openspec/specs/pay-transparency/spec.md#REQ-PTR-002
 */
final class PayQuartiles {

	/**
	 * The women and men of each pay quartile of the whole group, as shares.
	 *
	 * @param array<int, array{gender: string, category: string, hourly: float, variable: float}> $people The group.
	 *
	 * @return array<int, array{quartile: int, women: float, men: float}>
	 *
	 * @spec openspec/specs/pay-transparency/spec.md#REQ-PTR-002
	 */
	public function split(array $people): array {
		$ranked = array_values(array_filter($people, static fn (array $person): bool => in_array($person['gender'], ['woman', 'man'], true)));
		usort($ranked, static fn (array $a, array $b): int => $a['hourly'] <=> $b['hourly']);
		$count = count($ranked);
		$quartiles = [];
		for ($quartile = 1; $quartile <= 4; $quartile++) {
			$slice = array_slice($ranked, (int)floor(($quartile - 1) * $count / 4), ((int)floor($quartile * $count / 4) - (int)floor(($quartile - 1) * $count / 4)));
			$women = count(array_filter($slice, static fn (array $person): bool => $person['gender'] === 'woman'));
			$size = max(1, count($slice));
			$quartiles[] = [
				'quartile' => $quartile,
				'women' => round((100.0 * $women / $size), 1),
				'men' => round((100.0 * (count($slice) - $women) / $size), 1),
			];
		}

		return $quartiles;
	}//end split()
}//end class
