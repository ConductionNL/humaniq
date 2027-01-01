<?php

/**
 * Unit tests for PackSelfTestRun: the pack, tables, fixture map and vector position of one pack self-test.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use Error;
use OCA\Humaniq\Payroll\JurisdictionPack;
use OCA\Humaniq\Payroll\PackSelfTestRun;
use OCA\Humaniq\Payroll\TaxTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A self-test run starts at the first vector with no fixture map, and needs its pack and tables set.
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-005
 */
#[CoversClass(PackSelfTestRun::class)]
#[UsesClass(\OCA\Humaniq\Payroll\JurisdictionPack::class)]
#[UsesClass(\OCA\Humaniq\Payroll\TaxTables::class)]
final class PackSelfTestRunTest extends TestCase {

	/**
	 * A new run is at the first vector and maps no fixtures.
	 *
	 * @return void
	 */
	public function testANewRunStartsAtTheFirstVector(): void {
		$run = new PackSelfTestRun();

		$this->assertSame(expected: 0, actual: $run->index);
		$this->assertSame(expected: [], actual: $run->map);
	}//end testANewRunStartsAtTheFirstVector()

	/**
	 * The pack has no default, so a run that was never given one cannot test anything.
	 *
	 * @return void
	 */
	public function testThePackMustBeSetBeforeItIsRead(): void {
		$run = new PackSelfTestRun();

		$this->expectException(exception: Error::class);
		$run->pack->packId();
	}//end testThePackMustBeSetBeforeItIsRead()

	/**
	 * The pack, tables, fixture map and position are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesThePackTablesAndPosition(): void {
		$pack   = new JurisdictionPack(data: ['id' => 'nl-2026']);
		$tables = TaxTables::load('nl-2026');

		$run         = new PackSelfTestRun();
		$run->pack   = $pack;
		$run->tables = $tables;
		$run->map    = ['monthly-standard' => 'fixtures/monthly-standard.json'];
		$run->index  = 3;

		$this->assertSame(expected: $pack, actual: $run->pack);
		$this->assertSame(expected: 'nl-2026', actual: $run->pack->packId());
		$this->assertSame(expected: $tables, actual: $run->tables);
		$this->assertSame(expected: ['monthly-standard' => 'fixtures/monthly-standard.json'], actual: $run->map);
		$this->assertSame(expected: 3, actual: $run->index);
	}//end testItCarriesThePackTablesAndPosition()
}//end class
