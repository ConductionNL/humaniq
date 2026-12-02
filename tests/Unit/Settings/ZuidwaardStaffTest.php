<?php

/**
 * The zuidwaard example set: the people of a fictitious installer hang together.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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
 * @spec exclude example-set data integrity; no requirement covers the demo fragment
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads lib/Settings/example-sets/zuidwaard.json.
 */
class ZuidwaardStaffTest extends TestCase {

	/**
	 * The set's objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(): array {
		$set = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/zuidwaard.json'), true);
		$this->assertSame(expected: 'zuidwaard', actual: $set['set']);

		return array_column($set['objects'], null, 'key');
	}//end objects()

	/**
	 * The objects of one schema.
	 *
	 * @param array<string, array<string, mixed>> $objects The set's objects
	 * @param string                              $schema  The schema
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function of(array $objects, string $schema): array {
		return array_filter($objects, static fn (array $o): bool => $o['schema'] === $schema);
	}//end of()

	/**
	 * Every employee has one contract and one holiday balance for this year, for their own account.
	 *
	 * @return void
	 */
	public function testEveryEmployeeHasAContractAndABalance(): void {
		$objects   = $this->objects();
		$employees = self::of(objects: $objects, schema: 'Employee');
		$this->assertCount(expectedCount: 10, haystack: $employees);
		foreach ($employees as $key => $employee) {
			$ref = '{{object:'.$key.'.id}}';
			foreach (['EmploymentContract', 'LeaveBalance'] as $schema) {
				$mine = array_values(array_filter(self::of(objects: $objects, schema: $schema), static fn (array $o): bool => $o['data']['employeeId'] === $ref));
				$this->assertCount(expectedCount: 1, haystack: $mine, message: $key.' '.$schema);
				$this->assertSame(expected: $employee['data']['nextcloudUserId'], actual: $mine[0]['data']['userId'], message: $key.' '.$schema);
			}
		}
	}//end testEveryEmployeeHasAContractAndABalance()

	/**
	 * A fixed-term or bbl contract ends, a bbl contract names its school, and nobody has a BSN or an IBAN.
	 *
	 * @return void
	 */
	public function testContractsAreComplete(): void {
		$objects = $this->objects();
		foreach (self::of(objects: $objects, schema: 'EmploymentContract') as $key => $contract) {
			$data = $contract['data'];
			if (in_array($data['type'], ['temporary', 'bbl'], true) === true) {
				$this->assertArrayHasKey(key: 'endDate', array: $data, message: $key);
			}

			if ($data['type'] === 'bbl') {
				$this->assertTrue(condition: $data['bpvOvereenkomstOndertekend'], message: $key);
				$this->assertNotEmpty(actual: $data['bpvSchoolNaam'], message: $key);
			}
		}

		foreach (self::of(objects: $objects, schema: 'Employee') as $key => $employee) {
			$this->assertArrayNotHasKey(key: 'bsn', array: $employee['data'], message: $key);
			$this->assertArrayNotHasKey(key: 'iban', array: $employee['data'], message: $key);
		}
	}//end testContractsAreComplete()

	/**
	 * A decided leave request was decided by the employee's own manager.
	 *
	 * @return void
	 */
	public function testLeaveIsDecidedByTheManager(): void {
		$objects = $this->objects();
		$decided = 0;
		foreach (self::of(objects: $objects, schema: 'LeaveRequest') as $key => $request) {
			$data = $request['data'];
			if (isset($data['approvedBy']) === false) {
				$this->assertSame(expected: 'submitted', actual: $data['status'], message: $key);
				continue;
			}

			$decided++;
			$this->assertSame(expected: $data['managerUserId'], actual: $data['approvedBy'], message: $key);
			$employeeKey = substr($data['employeeId'], strlen('{{object:'), -strlen('.id}}'));
			$this->assertSame(expected: $objects[$employeeKey]['data']['managerUserId'], actual: $data['managerUserId'], message: $key);
		}

		$this->assertSame(expected: 3, actual: $decided);
	}//end testLeaveIsDecidedByTheManager()
}//end class
