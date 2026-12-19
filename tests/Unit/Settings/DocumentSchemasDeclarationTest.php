<?php

/**
 * The ReceiptExtraction, Expense and Jaaropgaaf schemas as the merged
 * register fragments declare them.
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
 * @spec openspec/specs/receipt-ocr/spec.md
 * @spec openspec/specs/payslip-pdf-docudesk/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the docudesk-facing schemas.
 */
class DocumentSchemasDeclarationTest extends TestCase {

	private const UUID = '3f2b8c1e-6a4d-4e0b-9c71-2d5e8f1a7b40';

	/**
	 * Every seed object of one schema, across the register, its fragments and the mock register.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function seeds(string $schema): array {
		$root = dirname(__DIR__, 3);
		$files = array_merge([$root . '/lib/Settings/humaniq_register.json', $root . '/lib/Settings/humaniq_mock_register.json'], (glob($root . '/lib/Settings/register.d/*.json') ?: []));
		$out = [];
		foreach ($files as $file) {
			$register = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
			foreach (($register['components']['objects'] ?? []) as $object) {
				if (($object['@self']['schema'] ?? '') === $schema) {
					unset($object['@self']);
					$out[] = $object;
				}
			}
		}

		return $out;
	}//end seeds()

	/**
	 * Expense carries vendor and vatAmount, ReceiptExtraction exists, and the
	 * minimal extraction record validates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/receipt-ocr/spec.md
	 */
	public function testTheReceiptFragmentMergesAndValidates(): void {
		$expense = RegisterSchemaValidator::schema('Expense');
		self::assertArrayHasKey('vendor', $expense['properties']);
		self::assertArrayHasKey('vatAmount', $expense['properties']);

		self::assertSame([], RegisterSchemaValidator::errors('ReceiptExtraction', ['expenseId' => self::UUID, 'status' => 'extracted']));
		self::assertNotSame([], RegisterSchemaValidator::errors('ReceiptExtraction', ['expenseId' => self::UUID, 'status' => 'done']), 'control: an undeclared status is refused');
	}//end testTheReceiptFragmentMergesAndValidates()

	/**
	 * An Expense written without vendor or vatAmount stays valid: both are
	 * optional and nullable, and every seeded claim validates without them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/receipt-ocr/spec.md
	 */
	public function testExistingExpensesStayValidWithoutTheNewFields(): void {
		$expense = RegisterSchemaValidator::schema('Expense');
		self::assertNotContains('vendor', ($expense['required'] ?? []));
		self::assertNotContains('vatAmount', ($expense['required'] ?? []));

		// OpenRegister's `file` type is not JSON Schema: leave those properties
		// (the receipt) out of the validation, the rest is checked as declared.
		$fileProps = array_keys(array_filter($expense['properties'], static fn (array $prop): bool => ($prop['type'] ?? null) === 'file'));
		$declared = $expense;
		$declared['properties'] = array_diff_key($expense['properties'], array_flip($fileProps));
		$declared['required'] = array_values(array_diff(($expense['required'] ?? []), $fileProps));

		$seeds = $this->seeds('Expense');
		self::assertNotEmpty($seeds);
		foreach ($seeds as $claim) {
			$claim = array_diff_key($claim, array_flip(array_merge($fileProps, ['vendor', 'vatAmount'])));
			// The import resolves `@ref:<slug>` to the referenced object's uuid.
			$claim = array_map(static fn (mixed $value): mixed => (is_string($value) === true && str_starts_with($value, '@ref:') === true) ? self::UUID : $value, $claim);
			self::assertSame([], RegisterSchemaValidator::errorsAgainst($declared, $claim), (string) json_encode($claim));
			self::assertSame([], RegisterSchemaValidator::errorsAgainst($declared, array_merge($claim, ['vendor' => null, 'vatAmount' => null])));
		}
	}//end testExistingExpensesStayValidWithoutTheNewFields()

	/**
	 * The Jaaropgaaf schema exists and the spec's minimal record validates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md
	 */
	public function testAMinimalJaaropgaafValidates(): void {
		self::assertSame(
			[],
			RegisterSchemaValidator::errors('Jaaropgaaf', ['employeeId' => self::UUID, 'year' => 2026, 'totalGrossPay' => 3800, 'totalLoonheffing' => 1102])
		);
	}//end testAMinimalJaaropgaafValidates()

	/**
	 * EmploymentContract.aanzegdOn validates as a date, and a contract
	 * without it stays valid: optional and nullable.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hr-signals/spec.md
	 */
	public function testTheAanzegdOnFieldIsAnOptionalNullableDate(): void {
		$contract = RegisterSchemaValidator::schema('EmploymentContract');
		self::assertNotContains('aanzegdOn', ($contract['required'] ?? []));

		$declared = ['required' => [], 'properties' => ['aanzegdOn' => $contract['properties']['aanzegdOn']]];
		self::assertSame([], RegisterSchemaValidator::errorsAgainst($declared, ['aanzegdOn' => '2026-06-25']));
		self::assertSame([], RegisterSchemaValidator::errorsAgainst($declared, ['aanzegdOn' => null]));
		self::assertSame([], RegisterSchemaValidator::errorsAgainst($declared, ['employeeId' => self::UUID]), 'a contract without the field');
		self::assertNotSame([], RegisterSchemaValidator::errorsAgainst($declared, ['aanzegdOn' => 'next week']), 'control: not a date');
	}//end testTheAanzegdOnFieldIsAnOptionalNullableDate()

}//end class
