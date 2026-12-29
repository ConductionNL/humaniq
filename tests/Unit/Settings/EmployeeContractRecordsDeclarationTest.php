<?php

/**
 * Declaration tests for the employee and contract records: required fields, the IBAN shape and the employee link.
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
 * @spec openspec/specs/employee-and-contract-records/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Pins the parts of the Employee and EmploymentContract schemas that OpenRegister validates on every save.
 */
class EmployeeContractRecordsDeclarationTest extends TestCase {

	/**
	 * A schema from the hr-objects fragment.
	 *
	 * @param string $name Schema name.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(string $name): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-objects.json');
		return json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['components']['schemas'][$name];
	}//end schema()

	/**
	 * The IBAN pattern as a PCRE expression.
	 *
	 * @return string
	 */
	private function ibanPattern(): string {
		return '/' . $this->schema('Employee')['properties']['iban']['pattern'] . '/';
	}//end ibanPattern()

	/**
	 * REQ-ECR-001, "A record without a last name is refused": lastName and startDate are required.
	 *
	 * @return void
	 */
	public function testAnEmployeeNeedsALastNameAndAStartDate(): void {
		$required = $this->schema('Employee')['required'];
		$this->assertEqualsCanonicalizing(['lastName', 'startDate'], $required);
		$this->assertArrayHasKey('lastName', $this->schema('Employee')['properties']);
	}//end testAnEmployeeNeedsALastNameAndAStartDate()

	/**
	 * REQ-ECR-002, "A contract without an employee is refused": employeeId, type and startDate are required.
	 *
	 * @return void
	 */
	public function testAContractNeedsAnEmployeeATypeAndAStartDate(): void {
		$this->assertEqualsCanonicalizing(
			['employeeId', 'type', 'startDate'],
			$this->schema('EmploymentContract')['required']
		);
	}//end testAContractNeedsAnEmployeeATypeAndAStartDate()

	/**
	 * REQ-ECR-003, "A malformed IBAN is refused": the declared pattern rejects NL12 3456.
	 *
	 * @return void
	 */
	public function testAMalformedIbanDoesNotMatchThePattern(): void {
		$pattern = $this->ibanPattern();
		$this->assertSame(0, preg_match($pattern, 'NL12 3456'));
		$this->assertSame(0, preg_match($pattern, 'nl91abna0417164300'));
		$this->assertSame(0, preg_match($pattern, 'NL9'));
	}//end testAMalformedIbanDoesNotMatchThePattern()

	/**
	 * REQ-ECR-003, "A well-formed IBAN with a wrong checksum is accepted": only the shape is checked.
	 *
	 * @return void
	 */
	public function testAnIbanWithAWrongCheckDigitStillMatchesThePattern(): void {
		$pattern = $this->ibanPattern();
		$this->assertSame(1, preg_match($pattern, 'NL91ABNA0417164300'), 'a valid IBAN matches');
		$this->assertSame(1, preg_match($pattern, 'NL00ABNA0417164300'), 'a wrong check digit still matches');
	}//end testAnIbanWithAWrongCheckDigitStillMatchesThePattern()

	/**
	 * REQ-ECR-004, "A contract points at its employee by UUID": employeeId is a UUID reference, and no BSN is copied.
	 *
	 * @return void
	 */
	public function testAContractReferencesItsEmployeeByUuidAndHoldsNoBsn(): void {
		$properties = $this->schema('EmploymentContract')['properties'];
		$this->assertSame('Employee', $properties['employeeId']['$ref']);
		$this->assertSame('uuid', $properties['employeeId']['format']);
		$this->assertArrayNotHasKey('bsn', $properties);
	}//end testAContractReferencesItsEmployeeByUuidAndHoldsNoBsn()

	/**
	 * REQ-ECR-004: the BSN is an ordinary property with no pattern, so no key or identifier carries it.
	 *
	 * @return void
	 */
	public function testTheBsnIsAnOrdinaryPropertyWithNoPattern(): void {
		$bsn = $this->schema('Employee')['properties']['bsn'];
		$this->assertSame('string', $bsn['type']);
		$this->assertArrayNotHasKey('pattern', $bsn);
	}//end testTheBsnIsAnOrdinaryPropertyWithNoPattern()
}//end class
