<?php

/**
 * Unit tests for AwfReviewRecords.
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
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AwfReviewRecords;
use OCA\Humaniq\Service\AwfReviewService;
use OCA\Humaniq\Service\RecordStoreInterface;
use PHPUnit\Framework\TestCase;

/**
 * The review reads contracts by employee, sealed runs and settled payslips.
 *
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
 */
class AwfReviewRecordsTest extends TestCase {

	/**
	 * Build the records over a store that serves rows per schema.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema The rows.
	 *
	 * @return AwfReviewRecords
	 */
	private function records(array $rowsBySchema): AwfReviewRecords {
		$store = $this->createMock(RecordStoreInterface::class);
		$store->method('loadAll')->willReturnCallback(static fn (string $schema): array => ($rowsBySchema[$schema] ?? []));

		return new AwfReviewRecords($store);
	}//end records()

	/**
	 * A contract naming its employee by id, slug or number lands under the employee id.
	 *
	 * @return void
	 */
	public function testContractsAreGroupedUnderTheEmployeeIdHoweverTheyNameIt(): void {
		$records = $this->records(
			[
				'Employee' => [['id' => 'e1', '@self' => ['slug' => 'jan'], 'employeeNumber' => ' 17 ']],
				'EmploymentContract' => [
					['id' => 'c1', 'employeeId' => 'e1'],
					['id' => 'c2', 'employeeId' => 'jan'],
					['id' => 'c3', 'employeeId' => '17'],
					['id' => 'c4', 'employeeId' => 'unknown'],
				],
			]
		);

		$byEmployee = $records->contractsByEmployee();

		$this->assertSame(['e1'], array_keys($byEmployee));
		$this->assertSame(['c1', 'c2', 'c3'], array_column($byEmployee['e1'], 'id'));
	}//end testContractsAreGroupedUnderTheEmployeeIdHoweverTheyNameIt()

	/**
	 * Payslips group by employee and skip those without one.
	 *
	 * @return void
	 */
	public function testPayslipsAreGroupedByEmployee(): void {
		$byEmployee = $this->records(['Payslip' => [['id' => 'p1', 'employeeId' => 'e1'], ['id' => 'p2', 'employeeId' => 'e1'], ['id' => 'p3']]])->payslipsByEmployee();

		$this->assertSame(['e1'], array_keys($byEmployee));
		$this->assertCount(2, $byEmployee['e1']);
	}//end testPayslipsAreGroupedByEmployee()

	/**
	 * Only approved, posted and paid runs are sealed.
	 *
	 * @return void
	 */
	public function testOnlyRunsPastDraftAreSealed(): void {
		$sealed = $this->records(['PayrollRun' => [['id' => 'r1', 'status' => 'draft'], ['id' => 'r2', 'status' => 'approved'], ['id' => 'r3', 'status' => 'paid']]])->sealedRunIds();

		$this->assertSame(['r2', 'r3'], array_keys($sealed));
	}//end testOnlyRunsPastDraftAreSealed()

	/**
	 * Only the Awf review's own adjustments mark a payslip as reviewed.
	 *
	 * @return void
	 */
	public function testOnlyReviewAdjustmentsMarkAPayslipAsReviewed(): void {
		$done = $this->records(
			[
				'PayrollAdjustment' => [
					['correctionType' => AwfReviewService::CORRECTION_TYPE, 'originalPayslipId' => 'p1'],
					['correctionType' => 'other', 'originalPayslipId' => 'p2'],
				],
			]
		)->reviewedPayslipIds();

		$this->assertSame(['p1'], array_keys($done));
	}//end testOnlyReviewAdjustmentsMarkAPayslipAsReviewed()

}//end class
