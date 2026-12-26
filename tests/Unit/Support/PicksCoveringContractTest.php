<?php

/**
 * PicksCoveringContract unit tests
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

use OCA\Humaniq\Service\CompProposalBuilder;
use OCA\Humaniq\Support\PicksCoveringContract;
use PHPUnit\Framework\TestCase;

/**
 * The contract that covers a date, read through CompProposalBuilder::covering(),
 * which answers PicksCoveringContract::coveringOn().
 *
 * @see PicksCoveringContract
 */
class PicksCoveringContractTest extends TestCase {

	/**
	 * The covering contract of the given contracts on the given date.
	 *
	 * @param array<int, array<string, mixed>> $contracts The contracts.
	 * @param string                           $onDate    The date, YYYY-MM-DD.
	 *
	 * @return array<string, mixed>|null
	 */
	private function covering(array $contracts, string $onDate): ?array {
		return (new CompProposalBuilder())->covering(contracts: $contracts, onDate: $onDate);
	}//end covering()

	/**
	 * A contract covers the dates from its start up to and including its end; an open end runs on.
	 *
	 * @return void
	 */
	public function testAContractCoversItsOwnDatesInclusive(): void {
		$closed = ['id' => 'c-1', 'startDate' => '2026-01-01', 'endDate' => '2026-06-30'];
		$open   = ['id' => 'c-2', 'startDate' => '2026-01-01', 'endDate' => ' '];

		self::assertSame(expected: $closed, actual: $this->covering(contracts: [$closed], onDate: '2026-01-01'));
		self::assertSame(expected: $closed, actual: $this->covering(contracts: [$closed], onDate: '2026-06-30'));
		self::assertNull(actual: $this->covering(contracts: [$closed], onDate: '2025-12-31'));
		self::assertNull(actual: $this->covering(contracts: [$closed], onDate: '2026-07-01'));
		self::assertSame(expected: $open, actual: $this->covering(contracts: [$open], onDate: '2030-01-01'));
	}//end testAContractCoversItsOwnDatesInclusive()

	/**
	 * A contract without a start date covers nothing.
	 *
	 * @return void
	 */
	public function testAContractWithoutAStartCoversNothing(): void {
		self::assertNull(actual: $this->covering(contracts: [['id' => 'c-1', 'endDate' => '2030-01-01']], onDate: '2026-01-01'));
		self::assertNull(actual: $this->covering(contracts: [], onDate: '2026-01-01'));
	}//end testAContractWithoutAStartCoversNothing()

	/**
	 * Of two contracts that both run on the date, the one that started last covers it, whatever their order.
	 *
	 * @return void
	 */
	public function testTheLatestStartWinsWhenContractsOverlap(): void {
		$old = ['id' => 'old', 'startDate' => '2025-01-01', 'endDate' => ''];
		$new = ['id' => 'new', 'startDate' => '2026-03-01', 'endDate' => ''];

		self::assertSame(expected: 'new', actual: $this->covering(contracts: [$old, $new], onDate: '2026-04-01')['id']);
		self::assertSame(expected: 'new', actual: $this->covering(contracts: [$new, $old], onDate: '2026-04-01')['id']);
		self::assertSame(expected: 'old', actual: $this->covering(contracts: [$old, $new], onDate: '2026-02-01')['id']);
	}//end testTheLatestStartWinsWhenContractsOverlap()

}//end class
