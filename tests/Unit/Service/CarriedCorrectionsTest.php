<?php

/**
 * Unit tests for CarriedCorrections::stamp() and ::forReturn().
 *
 * A correction is stamped with the return that carries it once, and never
 * without a return.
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
 * @spec openspec/specs/loonaangifte-correction/spec.md#REQ-LHC-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CarriedCorrections;
use OCA\Humaniq\Service\RecordStoreInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Stamping the carrying return.
 */
#[CoversClass(\OCA\Humaniq\Service\CarriedCorrections::class)]
class CarriedCorrectionsTest extends TestCase {

	/**
	 * A correction is stamped with its carrier; one already stamped with the
	 * same return, or a stamp without a return, writes nothing.
	 *
	 * @return void
	 */
	public function testAStampIsWrittenOnceAndNeverWithoutAReturn(): void {
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->expects($this->once())->method('save')
			->with(['period' => '2026-03', 'carriedBy' => 'filing-apr'], 'LoonaangifteFiling', 'corr-1')
			->willReturn(new \stdClass());
		$corrections = new CarriedCorrections($gateway);

		$corrections->stamp(['id' => 'corr-1', 'period' => '2026-03'], '');
		$corrections->stamp(['id' => 'corr-1', 'period' => '2026-03', 'carriedBy' => 'filing-apr'], 'filing-apr');
		$corrections->stamp(['id' => 'corr-1', 'period' => '2026-03'], 'filing-apr');
	}//end testAStampIsWrittenOnceAndNeverWithoutAReturn()

	/**
	 * Only ready corrections routed to the next return, for an earlier period
	 * of the same year, with their tree and not carried by another return,
	 * travel with it, ordered by period.
	 *
	 * @return void
	 */
	public function testOnlyEarlierSameYearReadyCorrectionsTravelInPeriodOrder(): void {
		$ready = ['correctionRoute' => 'volgende-aangifte', 'status' => 'klaargezet', 'correctionTree' => []];
		$rows = [
			'march'        => (['id' => 'c-mar', 'period' => '2026-03'] + $ready),
			'february'     => (['id' => 'c-feb', 'period' => '2026-02', 'carriedBy' => 'filing-apr'] + $ready),
			'lastYear'     => (['id' => 'c-dec', 'period' => '2025-12'] + $ready),
			'samePeriod'   => (['id' => 'c-apr', 'period' => '2026-04'] + $ready),
			'otherCarrier' => (['id' => 'c-jan', 'period' => '2026-01', 'carriedBy' => 'filing-feb'] + $ready),
			'draft'        => (['id' => 'c-draft', 'period' => '2026-01', 'status' => 'concept'] + $ready),
			'ownReturn'    => (['id' => 'c-own', 'period' => '2026-01', 'correctionRoute' => 'eigen-aangifte'] + $ready),
			'noTree'       => ['id' => 'c-tree', 'period' => '2026-01', 'correctionRoute' => 'volgende-aangifte', 'status' => 'bevestigd'],
		];
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->method('findFiltered')
			->with('LoonaangifteFiling', ['administrationId' => 'adm-1', 'filingType' => 'correctie'])
			->willReturn(array_values($rows));

		$carried = (new CarriedCorrections($gateway))->forReturn(['id' => 'filing-apr', 'administrationId' => 'adm-1', 'period' => '2026-04']);

		$this->assertSame(['c-feb', 'c-mar'], array_column($carried, 'id'));
	}//end testOnlyEarlierSameYearReadyCorrectionsTravelInPeriodOrder()
}//end class
