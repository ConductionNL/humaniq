<?php

/**
 * Handoff employee view test
 *
 * The payroll handoff view of one employee: the latest employment contract
 * feeds the contract slice and dates a contract mutation, and a leave
 * mutation is dated on the employee's end date.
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HandoffEmployeeView;
use OCA\Humaniq\Service\HandoffPeriodItems;
use OCA\Humaniq\Service\RecordStoreInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Contract and leave mutations carry their own source and date.
 */
#[CoversClass(\OCA\Humaniq\Service\HandoffEmployeeView::class)]
#[UsesClass(\OCA\Humaniq\Service\HandoffPeriodItems::class)]
class HandoffEmployeeViewTest extends TestCase {

	/**
	 * The view over a store holding the given contracts.
	 *
	 * @param list<array<string, mixed>> $contracts The employee's contracts.
	 *
	 * @return HandoffEmployeeView
	 */
	private function view(array $contracts): HandoffEmployeeView {
		$store = $this->createMock(RecordStoreInterface::class);
		$store->method('findFiltered')->willReturnCallback(
			static fn (string $schema, array $filters): array => match ($schema) {
				'EmploymentContract' => ($filters['employeeId'] === 'emp-1' ? $contracts : []),
				default => [],
			}
		);

		return new HandoffEmployeeView($store, new HandoffPeriodItems($store));
	}//end view()

	/**
	 * The state last sent for an employee, as the view would have built it.
	 *
	 * @param array<string, mixed> $contract The contract slice.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function sent(array $contract): array {
		return [
			'salary' => ['grossMonthlySalary' => 3000.0],
			'bank-account' => ['iban' => 'NL00BANK0123456789'],
			'tax-settings' => ['taxTableColor' => 'wit', 'loonheffingskortingToegepast' => true],
			'leave' => ['endDate' => null],
			'contract' => $contract,
		];
	}//end sent()

	/**
	 * A changed contract is a contract mutation sourced and dated on the latest contract.
	 *
	 * @return void
	 */
	public function testAChangedContractIsDatedOnTheLatestContract(): void {
		$view = $this->view(
			[
				['id' => 'ctr-old', 'startDate' => '2024-01-01', 'type' => 'temporary', 'hoursPerWeek' => 24],
				['id' => 'ctr-new', 'startDate' => '2026-05-01', 'type' => 'permanent', 'hoursPerWeek' => 36, 'cao' => 'CAO-X'],
				['id' => 'ctr-mid', 'startDate' => '2025-01-01', 'type' => 'temporary', 'hoursPerWeek' => 32],
			]
		);
		$employee = ['id' => 'emp-1', 'grossMonthlySalary' => 3000, 'iban' => 'NL00BANK0123456789', 'taxTableColor' => 'wit', 'loonheffingskortingToegepast' => true];

		$mutations = $view->differences($employee, self::sent(['type' => 'temporary', 'hoursPerWeek' => 24.0, 'hourlyWage' => null, 'cao' => null, 'caoSchaal' => null]), '2026-06');

		self::assertCount(1, $mutations);
		self::assertSame(['contract', 'EmploymentContract', 'ctr-new', '2026-05-01'], [$mutations[0]['kind'], $mutations[0]['sourceSchema'], $mutations[0]['sourceId'], $mutations[0]['effectiveDate']]);
		self::assertSame(
			[
				'type' => ['old' => 'temporary', 'new' => 'permanent'],
				'hoursPerWeek' => ['old' => 24.0, 'new' => 36.0],
				'cao' => ['old' => null, 'new' => 'CAO-X'],
			],
			$mutations[0]['fields']
		);
	}//end testAChangedContractIsDatedOnTheLatestContract()

	/**
	 * A new end date is a leave mutation dated on that end date; without contracts nothing else changes.
	 *
	 * @return void
	 */
	public function testALeaveIsDatedOnTheEndDate(): void {
		$employee = ['id' => 'emp-2', 'grossMonthlySalary' => 3000, 'iban' => 'NL00BANK0123456789', 'taxTableColor' => 'wit', 'loonheffingskortingToegepast' => true, 'endDate' => '2026-06-15'];

		$mutations = $this->view([])->differences($employee, self::sent(['type' => null, 'hoursPerWeek' => null, 'hourlyWage' => null, 'cao' => null, 'caoSchaal' => null]), '2026-06');

		self::assertSame(
			[['employeeId' => 'emp-2', 'kind' => 'leave', 'effectiveDate' => '2026-06-15', 'fields' => ['endDate' => ['old' => null, 'new' => '2026-06-15']], 'sourceSchema' => 'Employee', 'sourceId' => 'emp-2', 'sentState' => ['leave' => ['endDate' => '2026-06-15']]]],
			$mutations
		);
	}//end testALeaveIsDatedOnTheEndDate()
}//end class
