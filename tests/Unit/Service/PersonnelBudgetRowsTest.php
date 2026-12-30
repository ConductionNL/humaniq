<?php

/**
 * Unit tests for PersonnelBudgetRows.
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
 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AbsenceProgression;
use OCA\Humaniq\Service\PersonnelBudgetRows;
use PHPUnit\Framework\TestCase;

/**
 * Spans apply from their first to their last day, and rows are found by id.
 *
 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
 */
class PersonnelBudgetRowsTest extends TestCase {

	/**
	 * Both ends of a span are inclusive; a missing end does not limit it.
	 *
	 * @return void
	 */
	public function testASpanRunsFromItsFirstToItsLastDay(): void {
		$rows = new PersonnelBudgetRows(new AbsenceProgression());

		$this->assertTrue($rows->runsOn(['2026-03-01', '2026-03-31'], '2026-03-01'));
		$this->assertTrue($rows->runsOn(['2026-03-01', '2026-03-31'], '2026-03-31'));
		$this->assertFalse($rows->runsOn(['2026-03-01', '2026-03-31'], '2026-02-28'));
		$this->assertFalse($rows->runsOn(['2026-03-01', '2026-03-31'], '2026-04-01'));
		$this->assertTrue($rows->runsOn([null, null], '2026-04-01'));
		$this->assertTrue($rows->runsOn(['2026-03-01', null], '2030-01-01'));
	}//end testASpanRunsFromItsFirstToItsLastDay()

	/**
	 * A contract runs on the days between its start and end date.
	 *
	 * @return void
	 */
	public function testAContractRunsBetweenItsStartAndEndDate(): void {
		$rows = new PersonnelBudgetRows(new AbsenceProgression());
		$contract = ['startDate' => '2026-01-01', 'endDate' => '2026-06-30'];

		$this->assertTrue($rows->contractRunsOn($contract, '2026-06-30'));
		$this->assertFalse($rows->contractRunsOn($contract, '2026-07-01'));
	}//end testAContractRunsBetweenItsStartAndEndDate()

	/**
	 * A row is found by id; a blank or unknown id finds nothing.
	 *
	 * @return void
	 */
	public function testARowIsFoundByIdAndABlankIdFindsNothing(): void {
		$rows = new PersonnelBudgetRows(new AbsenceProgression());
		$list = [['id' => 'a', 'name' => 'first'], ['id' => 'b', 'name' => 'second']];

		$this->assertSame('second', $rows->find($list, 'b')['name']);
		$this->assertSame([], $rows->find($list, ''));
		$this->assertSame([], $rows->find($list, 'c'));
	}//end testARowIsFoundByIdAndABlankIdFindsNothing()

}//end class
