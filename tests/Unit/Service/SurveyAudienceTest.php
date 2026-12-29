<?php

/**
 * Unit tests for SurveyAudience's per-employee lookups.
 *
 * The department and contract type on a day, and the null answer when the
 * employee has none on that day.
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
 * @spec openspec/specs/engagement-surveys/spec.md#REQ-SRV-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\OrgResolutionService;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\Humaniq\Service\SurveyAudience;
use OCA\Humaniq\Service\UnitMembership;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Department and contract type on a day.
 */
#[CoversClass(\OCA\Humaniq\Service\SurveyAudience::class)]
#[UsesClass(\OCA\Humaniq\Service\OrgResolutionService::class)]
class SurveyAudienceTest extends TestCase {

	/**
	 * The audience over one employee's assignments and contracts.
	 *
	 * @return SurveyAudience
	 */
	private function audience(): SurveyAudience {
		$rows = [
			'OrgAssignment' => [
				['employeeId' => 'emp-1', 'orgUnitId' => 'unit-old', 'startDate' => '2024-01-01', 'endDate' => '2025-12-31'],
				['employeeId' => 'emp-1', 'orgUnitId' => 'unit-now', 'startDate' => '2026-01-01'],
			],
			'EmploymentContract' => [
				['employeeId' => 'emp-1', 'type' => 'temporary', 'startDate' => '2024-01-01', 'endDate' => '2025-12-31'],
				['employeeId' => 'emp-1', 'type' => 'permanent', 'startDate' => '2026-01-01', 'endDate' => ''],
			],
		];
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->method('findFiltered')->willReturnCallback(
			static fn (string $schema, array $filters): array => array_values(
				array_filter(($rows[$schema] ?? []), static fn (array $row): bool => $row['employeeId'] === $filters['employeeId'])
			)
		);

		return new SurveyAudience($gateway, new UnitMembership(), new OrgResolutionService());
	}//end audience()

	/**
	 * The department on the day is the active placement's; before any
	 * placement there is none.
	 *
	 * @return void
	 */
	public function testTheUnitOnTheDay(): void {
		$audience = $this->audience();

		$this->assertSame('unit-now', $audience->unitOf('emp-1', '2026-06-01'));
		$this->assertSame('unit-old', $audience->unitOf('emp-1', '2025-06-01'));
		$this->assertNull($audience->unitOf('emp-1', '2023-06-01'));
		$this->assertNull($audience->unitOf('emp-2', '2026-06-01'));
	}//end testTheUnitOnTheDay()

	/**
	 * The contract type on the day; before any contract there is none.
	 *
	 * @return void
	 */
	public function testTheContractTypeOnTheDay(): void {
		$audience = $this->audience();

		$this->assertSame('permanent', $audience->contractTypeOf('emp-1', '2026-06-01'));
		$this->assertSame('temporary', $audience->contractTypeOf('emp-1', '2025-06-01'));
		$this->assertNull($audience->contractTypeOf('emp-1', '2023-06-01'));
	}//end testTheContractTypeOnTheDay()
}//end class
