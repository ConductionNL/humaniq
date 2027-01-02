<?php

/**
 * Unit tests for the pay quartiles of the pay transparency report.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayQuartiles;
use PHPUnit\Framework\TestCase;

/**
 * Tests PayQuartiles.
 */
class PayQuartilesTest extends TestCase {

	/**
	 * Eight people ranked by hourly pay fall two to a quartile, with the share of women in each.
	 *
	 * @return void
	 */
	public function testEightPeopleFallTwoToAQuartile(): void {
		$people = [];
		// Women earn the least and the most, men the middle: ranked by pay, so the order of the input does not matter.
		foreach ([8 => 'woman', 7 => 'woman', 6 => 'man', 5 => 'man', 4 => 'man', 3 => 'woman', 2 => 'man', 1 => 'woman'] as $hourly => $gender) {
			$people[] = ['gender' => $gender, 'category' => 'c', 'hourly' => (float)$hourly, 'variable' => 0.0];
		}

		$quartiles = (new PayQuartiles())->split(people: $people);

		$this->assertSame(
			[
				['quartile' => 1, 'women' => 50.0, 'men' => 50.0],
				['quartile' => 2, 'women' => 50.0, 'men' => 50.0],
				['quartile' => 3, 'women' => 0.0, 'men' => 100.0],
				['quartile' => 4, 'women' => 100.0, 'men' => 0.0],
			],
			$quartiles
		);
	}//end testEightPeopleFallTwoToAQuartile()

	/**
	 * A person of another or unknown gender is left out of the ranking.
	 *
	 * @return void
	 */
	public function testOtherOrUnknownGendersAreLeftOut(): void {
		$people = [
			['gender' => 'woman', 'category' => 'c', 'hourly' => 10.0, 'variable' => 0.0],
			['gender' => 'other', 'category' => 'c', 'hourly' => 20.0, 'variable' => 0.0],
			['gender' => 'man', 'category' => 'c', 'hourly' => 30.0, 'variable' => 0.0],
		];

		$quartiles = (new PayQuartiles())->split(people: $people);

		$this->assertCount(4, $quartiles);
		$shares = array_map(static fn (array $row): float => $row['women'] + $row['men'], $quartiles);
		// Two ranked people: quartiles 2 and 4 hold one each, quartiles 1 and 3 hold none and show 0 and 0.
		$this->assertSame([0.0, 100.0, 0.0, 100.0], $shares);
	}//end testOtherOrUnknownGendersAreLeftOut()

	/**
	 * Nobody ranked gives four empty quartiles.
	 *
	 * @return void
	 */
	public function testNobodyGivesFourEmptyQuartiles(): void {
		$quartiles = (new PayQuartiles())->split(people: []);

		$this->assertCount(4, $quartiles);
		$this->assertSame(0.0, $quartiles[0]['women']);
		$this->assertSame(0.0, $quartiles[3]['men']);
	}//end testNobodyGivesFourEmptyQuartiles()
}//end class
