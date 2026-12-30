<?php

/**
 * Unit tests for CostAdditionQuery: the agreement, contract and date of one hourly-cost question.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/employer-hourly-cost-rate/spec.md#Requirement:-The-cost-rate-is-served-over-HTTP-and-never-persisted
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CostAdditionQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * CostAdditionQuery starts empty and keeps what it is given.
 *
 * @spec openspec/specs/employer-hourly-cost-rate/spec.md#Requirement:-The-cost-rate-is-served-over-HTTP-and-never-persisted
 */
#[CoversClass(CostAdditionQuery::class)]
final class CostAdditionQueryTest extends TestCase {

	/**
	 * A new query names no agreement, contract or date.
	 *
	 * @return void
	 */
	public function testANewOneIsEmpty(): void {
		$run = new CostAdditionQuery();

		$this->assertSame(expected: '', actual: $run->claId);
		$this->assertSame(expected: '', actual: $run->contractId);
		$this->assertSame(expected: '', actual: $run->onDate);
	}//end testANewOneIsEmpty()

	/**
	 * The agreement, contract and date are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesWhatItIsGiven(): void {
		$run = new CostAdditionQuery();

		$run->claId      = 'cla-metal';
		$run->contractId = 'contract-9';
		$run->onDate     = '2027-01-01';

		$this->assertSame(expected: 'cla-metal', actual: $run->claId);
		$this->assertSame(expected: 'contract-9', actual: $run->contractId);
		$this->assertSame(expected: '2027-01-01', actual: $run->onDate);
	}//end testItCarriesWhatItIsGiven()
}//end class
