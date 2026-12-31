<?php

/**
 * Unit tests for the PicksCoveringContract trait.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use OCA\Humaniq\Support\PicksCoveringContract;
use PHPUnit\Framework\TestCase;

/**
 * The contract covering a date is the latest-starting one that runs on it.
 */
class PicksCoveringContractTest extends TestCase {

	/**
	 * Pick the covering contract through the trait's private static helper.
	 *
	 * @param array  $contracts Contract rows.
	 * @param string $onDate    Date to cover (Y-m-d).
	 *
	 * @return array|null The covering contract, or null.
	 */
	private function pick(array $contracts, string $onDate): ?array {
		$probe = new class {
			use PicksCoveringContract;

			/**
			 * Expose the trait's helper.
			 *
			 * @param array  $contracts Contract rows.
			 * @param string $onDate    Date to cover.
			 *
			 * @return array|null
			 */
			public function run(array $contracts, string $onDate): ?array {
				return self::coveringOn(contracts: $contracts, onDate: $onDate);
			}
		};

		return $probe->run($contracts, $onDate);
	}//end pick()

	/**
	 * No contracts means nothing covers the date.
	 *
	 * @return void
	 */
	public function testNoContractsCoverNothing(): void {
		$this->assertNull($this->pick([], '2026-06-01'));
	}//end testNoContractsCoverNothing()

	/**
	 * A contract that has not started yet, or has ended, does not cover the date.
	 *
	 * @return void
	 */
	public function testContractsOutsideTheDateAreIgnored(): void {
		$contracts = [
			['id' => 'future', 'startDate' => '2027-01-01'],
			['id' => 'ended', 'startDate' => '2025-01-01', 'endDate' => '2025-12-31'],
			['id' => 'nostart', 'startDate' => ''],
		];

		$this->assertNull($this->pick($contracts, '2026-06-01'));
	}//end testContractsOutsideTheDateAreIgnored()

	/**
	 * An open-ended contract and a contract ending on the date both cover it.
	 *
	 * @return void
	 */
	public function testOpenEndedAndLastDayContractsCover(): void {
		$open = ['id' => 'open', 'startDate' => '2026-01-01', 'endDate' => '  '];
		$this->assertSame('open', $this->pick([$open], '2026-06-01')['id']);

		$last = ['id' => 'last', 'startDate' => '2026-01-01', 'endDate' => '2026-06-01'];
		$this->assertSame('last', $this->pick([$last], '2026-06-01')['id']);
	}//end testOpenEndedAndLastDayContractsCover()

	/**
	 * With two contracts running, the one that started later wins, in any order.
	 *
	 * @return void
	 */
	public function testTheLatestStartingContractWins(): void {
		$old = ['id' => 'old', 'startDate' => '2024-01-01'];
		$new = ['id' => 'new', 'startDate' => '2026-03-01'];

		$this->assertSame('new', $this->pick([$old, $new], '2026-06-01')['id']);
		$this->assertSame('new', $this->pick([$new, $old], '2026-06-01')['id']);
	}//end testTheLatestStartingContractWins()
}//end class
