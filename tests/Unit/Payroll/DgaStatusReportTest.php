<?php

/**
 * Unit tests for DgaStatusReport.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll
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
 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\DgaStatusReport;
use OCA\Humaniq\Payroll\TaxTables;
use PHPUnit\Framework\TestCase;

/**
 * The DGA status figures: verdict, annualised salary, year norm and justification.
 */
final class DgaStatusReportTest extends TestCase {

	/**
	 * The year norm of the newest loaded tables, as the report must show it.
	 *
	 * @return int
	 */
	private static function newestNorm(): int {
		$ids = TaxTables::availableIds();
		return ($ids === []) ? 0 : TaxTables::load(max($ids))->gebruikelijkloon()['jaarnormCents'];
	}//end newestNorm()

	/**
	 * A DGA paid below the norm without a justification does not meet it.
	 *
	 * @return void
	 */
	public function testADgaBelowTheNormWithoutJustificationDoesNotMeetIt(): void {
		$report = (new DgaStatusReport())->forEmployee(employee: ['isDga' => true, 'grossMonthlySalary' => 100, 'gebruikelijkloonJustification' => '  ']);

		$this->assertTrue(condition: $report['isDga']);
		$this->assertSame(expected: 120000, actual: $report['grossAnnualSalaryCents']);
		$this->assertSame(expected: self::newestNorm(), actual: $report['jaarnormCents']);
		$this->assertGreaterThan(minimum: 0, actual: $report['jaarnormCents']);
		$this->assertFalse(condition: $report['met']);
		$this->assertNull(actual: $report['justification']);
	}//end testADgaBelowTheNormWithoutJustificationDoesNotMeetIt()

	/**
	 * A justification exempts the DGA and is shown trimmed.
	 *
	 * @return void
	 */
	public function testAJustificationMeetsTheNormAndIsShown(): void {
		$report = (new DgaStatusReport())->forEmployee(employee: ['isDga' => true, 'gebruikelijkloonJustification' => ' Approved by the tax office ']);

		$this->assertTrue(condition: $report['met']);
		$this->assertSame(expected: 'Approved by the tax office', actual: $report['justification']);
		$this->assertSame(expected: 0, actual: $report['grossAnnualSalaryCents']);
	}//end testAJustificationMeetsTheNormAndIsShown()

	/**
	 * A salary above the norm meets it.
	 *
	 * @return void
	 */
	public function testASalaryAboveTheNormMeetsIt(): void {
		$monthly = (int)ceil((self::newestNorm() / 100) / 12) + 1000;
		$report  = (new DgaStatusReport())->forEmployee(employee: ['isDga' => true, 'grossMonthlySalary' => $monthly]);

		$this->assertTrue(condition: $report['met']);
		$this->assertSame(expected: $monthly * 1200, actual: $report['grossAnnualSalaryCents']);
	}//end testASalaryAboveTheNormMeetsIt()
}//end class
