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
	 * The set leaves the fields humaniq stamps itself to humaniq.
	 *
	 * A leave request is created as a draft and its process fields are written by
	 * the server; an employee's managerUserId follows from the units. Declaring
	 * them only makes the install report them as written but not kept.
	 *
	 * @return void
	 */
	public function testServerStampedFieldsAreNotDeclared(): void {
		$objects = $this->objects();
		foreach (self::of(objects: $objects, schema: 'LeaveRequest') as $key => $request) {
			foreach (['status', 'submittedAt', 'approvedBy', 'approvedAt', 'rejectionReason', 'decisions'] as $field) {
				$this->assertArrayNotHasKey(key: $field, array: $request['data'], message: $key.' '.$field);
			}
		}

		foreach (self::of(objects: $objects, schema: 'Employee') as $key => $employee) {
			$this->assertArrayNotHasKey(key: 'managerUserId', array: $employee['data'], message: $key);
		}
	}//end testServerStampedFieldsAreNotDeclared()

	/**
	 * Every leave request is moved to its state by one change of its own.
	 *
	 * @return void
	 */
	public function testEveryLeaveRequestReachesItsStateByAChange(): void {
		$set      = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/zuidwaard.json'), true);
		$requests = self::of(objects: $this->objects(), schema: 'LeaveRequest');
		$states   = [];
		foreach (($set['changes'] ?? []) as $change) {
			$this->assertSame(expected: 'LeaveRequest', actual: $change['schema'], message: $change['key']);
			$this->assertArrayHasKey(key: $change['object'], array: $requests, message: $change['key']);
			$this->assertArrayNotHasKey(key: $change['object'], array: $states, message: $change['key']);
			$states[$change['object']] = $change['set']['status'];
			if ($change['set']['status'] === 'rejected') {
				$this->assertNotEmpty(actual: ($change['set']['rejectionReason'] ?? ''), message: $change['key']);
			}
		}

		$this->assertSame(expected: array_keys($requests), actual: array_keys($states));
		$counts = array_count_values($states);
		ksort($counts);
		$this->assertSame(expected: ['approved' => 2, 'rejected' => 1, 'submitted' => 2], actual: $counts);
	}//end testEveryLeaveRequestReachesItsStateByAChange()

	/**
	 * Kees Rozendaal's F-gassen certificate runs out in about five weeks and his
	 * recertification is booked before that day, as the start pages and the
	 * employee file board say.
	 *
	 * @return void
	 */
	public function testKeesFgasCertificateRunsOutAfterItsBookedRecertification(): void {
		$objects  = $this->objects();
		$current  = $objects['zw-opleiding-kees-fgassen']['data'];
		$renewal  = $objects['zw-opleiding-kees-fgassen-herhaling']['data'];
		$dayOf    = static fn (string $value): int => (int) preg_replace(pattern: '/^\{\{date:(-?\d+)\}\}$/', replacement: '$1', subject: $value);
		$validEnd = $dayOf($current['validUntil']);

		$this->assertSame(expected: 'gevolgd', actual: $current['status']);
		$this->assertGreaterThan(expected: 0, actual: $validEnd);
		$this->assertLessThanOrEqual(expected: 42, actual: $validEnd);
		$this->assertSame(expected: $current['employeeId'], actual: $renewal['employeeId']);
		$this->assertSame(expected: 'gepland', actual: $renewal['status']);
		$this->assertSame(expected: $current['competenceCode'], actual: $renewal['competenceCode']);
		$this->assertLessThan(expected: $validEnd, actual: $dayOf($renewal['plannedOn']));
	}//end testKeesFgasCertificateRunsOutAfterItsBookedRecertification()
}//end class
