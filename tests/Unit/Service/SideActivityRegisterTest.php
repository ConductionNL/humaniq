<?php

/**
 * Unit tests for SideActivityRegister.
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
 * @spec openspec/specs/secondment-and-side-activities/spec.md#REQ-SEC-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\HumaniqRoles;
use OCA\Humaniq\Service\SideActivityRegister;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Placing side-activity reports and deriving the attestation.
 */
#[CoversClass(\OCA\Humaniq\Service\SideActivityRegister::class)]
final class SideActivityRegisterTest extends TestCase {

	/**
	 * A report naming an unknown employee, or filed by an account that has no
	 * employee with an id, is refused.
	 *
	 * @return void
	 */
	public function testAReportWithoutAnEmployeeIsRefused(): void {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('findObjectData')->with('emp-404', 'Employee')->willReturn(null);
		$gateway->expects(self::once())->method('findEmployeeByUserId')->with('anna')->willReturn(['nextcloudUserId' => 'anna', 'id' => ' ']);
		$gateway->expects(self::never())->method('uniqueManagerUserIdFor');
		$register = new SideActivityRegister($gateway, $this->createMock(HumaniqRoles::class));

		$expected = ['stamps' => [], 'error' => 'There is no employee record for this side activity.'];
		self::assertSame($expected, $register->place(['employeeId' => 'emp-404', 'description' => 'x'], 'anna', '2026-12-08'));
		self::assertSame($expected, $register->place(['description' => 'x'], 'anna', '2026-12-08'));
	}//end testAReportWithoutAnEmployeeIsRefused()

	/**
	 * Attesting without an employee id, for an unknown employee, or when the
	 * flag already matches the register, writes nothing.
	 *
	 * @return void
	 */
	public function testAttestWritesOnlyAChangedFlag(): void {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('findObjectData')->willReturnCallback(
			static fn (string $id): ?array => ['emp-same' => ['firstName' => 'A', SideActivityRegister::FLAG => true], 'emp-stale' => ['firstName' => 'B', SideActivityRegister::FLAG => false]][$id] ?? null
		);
		$gateway->method('findFiltered')->willReturn([['status' => 'gemeld']]);
		$gateway->expects(self::once())->method('save')
			->with(['firstName' => 'B', SideActivityRegister::FLAG => true], 'Employee', 'emp-stale')
			->willReturn(new \stdClass());
		$register = new SideActivityRegister($gateway, $this->createMock(HumaniqRoles::class));

		$register->attest('');
		$register->attest('emp-404');
		$register->attest('emp-same');
		$register->attest('emp-stale');
	}//end testAttestWritesOnlyAChangedFlag()
}//end class
