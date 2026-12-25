<?php

/**
 * Declaration tests for the payroll core schema: the versioned tax tables and the additive register fields.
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
 * @spec openspec/specs/payroll-core-schema/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the nl-2026 tables file and the Employee, PayrollRun and Payslip additions.
 */
class PayrollCoreSchemaDeclarationTest extends TestCase {

	/**
	 * The decoded nl-2026 table.
	 *
	 * @return array<string, mixed>
	 */
	private function tables(): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Standards/tables/nl-2026.json');
		return json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);
	}//end tables()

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
	 * Walk the tables and count the parameter leaves that lack a field.
	 *
	 * @param mixed              $node    Current node.
	 * @param string             $path    Path for the failure message.
	 * @param int                $leaves  Number of leaves seen (by reference).
	 * @param array<int, string> $missing Leaves missing a field (by reference).
	 *
	 * @return void
	 */
	private function walk(mixed $node, string $path, int &$leaves, array &$missing): void {
		if (is_array($node) === false) {
			return;
		}
		if (array_key_exists('value', $node) && (array_key_exists('source', $node) || array_key_exists('verified', $node))) {
			$leaves++;
			foreach (['value', 'source', 'verified'] as $field) {
				if (array_key_exists($field, $node) === false) {
					$missing[] = $path . ' lacks ' . $field;
				}
			}
		}
		foreach ($node as $key => $child) {
			$this->walk($child, $path . '/' . $key, $leaves, $missing);
		}
	}//end walk()

	/**
	 * The tables file is versioned JSON and every parameter leaf carries value, source and verified.
	 *
	 * @return void
	 */
	public function testTheTablesFileIsVersionedAndEveryLeafIsSourced(): void {
		$tables = $this->tables();

		self::assertSame('nl-2026', $tables['id']);
		self::assertSame('NL', $tables['jurisdiction']);
		self::assertSame(2026, $tables['year']);

		$leaves  = 0;
		$missing = [];
		$this->walk($tables['parameters'], 'parameters', $leaves, $missing);
		self::assertGreaterThan(50, $leaves, 'the walk must see the parameter leaves');
		self::assertSame([], $missing);
	}//end testTheTablesFileIsVersionedAndEveryLeafIsSourced()

	/**
	 * The employer-specific Whk premium is an explicit placeholder that names the document to substitute.
	 *
	 * @return void
	 */
	public function testThePlaceholderWhkNamesTheDocumentToSubstitute(): void {
		$whk = $this->tables()['parameters']['werknemersverzekeringen']['whk'] ?? null;
		self::assertNotNull($whk);

		self::assertTrue($whk['placeholder']);
		self::assertStringContainsString('Whk-beschikking', $whk['checkAgainst']);
	}//end testThePlaceholderWhkNamesTheDocumentToSubstitute()

	/**
	 * SCHEMA.md documents that a new year is a data-only change.
	 *
	 * @return void
	 */
	public function testANewYearIsDocumentedAsADataOnlyChange(): void {
		$doc = (string) file_get_contents(dirname(__DIR__, 3) . '/lib/Standards/tables/SCHEMA.md');

		self::assertStringContainsString('A new tax year is a **data-only** change', $doc);
		self::assertStringContainsString('{jurisdiction}-{year}.json', $doc);
	}//end testANewYearIsDocumentedAsADataOnlyChange()

	/**
	 * The loonheffingskorting election defaults to applied, so existing employees stay valid.
	 *
	 * @return void
	 */
	public function testExistingEmployeesKeepTheKortingAppliedByDefault(): void {
		$field = $this->schema('Employee')['properties']['loonheffingskortingToegepast'];

		self::assertSame('boolean', $field['type']);
		self::assertTrue($field['default']);
		self::assertNotContains('loonheffingskortingToegepast', $this->schema('Employee')['required']);
	}//end testExistingEmployeesKeepTheKortingAppliedByDefault()

	/**
	 * The engine traceability pair on PayrollRun is nullable, so a hand-entered run stays valid.
	 *
	 * @return void
	 */
	public function testAHandEnteredRunIsUntouchedByTheEngineContract(): void {
		$run = $this->schema('PayrollRun');

		foreach (['calculatedAt', 'engineVersion'] as $field) {
			self::assertTrue($run['properties'][$field]['nullable']);
			self::assertNotContains($field, $run['required']);
		}
	}//end testAHandEnteredRunIsUntouchedByTheEngineContract()

	/**
	 * The arbeidskorting record and run reference are nullable, and the reference resolves to PayrollRun.
	 *
	 * @return void
	 */
	public function testPayslipsGainOnlyNullableArbeidskortingAndARunReference(): void {
		$payslip = $this->schema('Payslip');

		self::assertTrue($payslip['properties']['arbeidskorting']['nullable']);
		self::assertTrue($payslip['properties']['payrollRunId']['nullable']);
		self::assertSame('PayrollRun', $payslip['properties']['payrollRunId']['$ref']);
		self::assertSame('uuid', $payslip['properties']['payrollRunId']['format']);
		self::assertNotContains('arbeidskorting', $payslip['required']);
		self::assertNotContains('payrollRunId', $payslip['required']);
	}//end testPayslipsGainOnlyNullableArbeidskortingAndARunReference()
}//end class
