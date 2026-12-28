<?php

/**
 * Unit tests for WkrAggregate, the per-administration-and-year WKR buckets.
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
 * @spec openspec/specs/wkr-administration/spec.md#REQ-WKR-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\WkrAggregate;
use PHPUnit\Framework\TestCase;

/**
 * Tests for WkrAggregate.
 */
class WkrAggregateTest extends TestCase {

	/**
	 * Selecting a bucket opens it with every field at zero.
	 *
	 * @return void
	 */
	public function testSelectingABucketOpensItAtZero(): void {
		$aggregate = (new WkrAggregate())->selectBucket('ADM-001', 2026);

		self::assertSame(
			['ADM-001' => [2026 => ['loonsom' => 0.0, 'payslipWkrUsed' => 0.0, 'vrijeRuimteDeclared' => 0.0, 'eindheffingDeclared' => 0.0]]],
			$aggregate->toArray()
		);
	}//end testSelectingABucketOpensItAtZero()

	/**
	 * Amounts add up in the selected bucket only, and reselecting keeps what was added.
	 *
	 * @return void
	 */
	public function testAmountsAddUpPerAdministrationAndYear(): void {
		$aggregate = new WkrAggregate();
		$aggregate->selectBucket('ADM-001', 2026)->add('loonsom', 1000.0)->add('loonsom', 250.5);
		$aggregate->selectBucket('ADM-001', 2025)->add('loonsom', 10.0);
		$aggregate->selectBucket('ADM-002', 2026)->add('payslipWkrUsed', 7.0);
		$aggregate->selectBucket('ADM-001', 2026)->add('payslipWkrUsed', 3.0);

		$buckets = $aggregate->toArray();
		self::assertSame(1250.5, $buckets['ADM-001'][2026]['loonsom']);
		self::assertSame(3.0, $buckets['ADM-001'][2026]['payslipWkrUsed']);
		self::assertSame(10.0, $buckets['ADM-001'][2025]['loonsom']);
		self::assertSame(0.0, $buckets['ADM-002'][2026]['loonsom']);
		self::assertSame(7.0, $buckets['ADM-002'][2026]['payslipWkrUsed']);
	}//end testAmountsAddUpPerAdministrationAndYear()

	/**
	 * Declared costs land on the field of their category; another category is ignored.
	 *
	 * @return void
	 */
	public function testDeclaredCostsLandOnTheirCategoryField(): void {
		$aggregate = (new WkrAggregate())->selectBucket('ADM-001', 2026)
			->addDeclared('vrije-ruimte', 120.0)
			->addDeclared('eindheffing', 30.0)
			->addDeclared('vrije-ruimte', 5.0)
			->addDeclared('gerichte-vrijstelling', 999.0);

		$bucket = $aggregate->toArray()['ADM-001'][2026];
		self::assertSame(125.0, $bucket['vrijeRuimteDeclared']);
		self::assertSame(30.0, $bucket['eindheffingDeclared']);
		self::assertSame(['loonsom', 'payslipWkrUsed', 'vrijeRuimteDeclared', 'eindheffingDeclared'], array_keys($bucket));
	}//end testDeclaredCostsLandOnTheirCategoryField()
}//end class
