<?php

/**
 * Declaration and source-scan tests for the net-pay surface.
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
 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the IBAN property, the payment batch schema and the same-instance rule.
 */
class PayrollNetPayDeclarationTest extends TestCase {

	/**
	 * Decode a register fragment.
	 *
	 * @param string $file Fragment file name.
	 *
	 * @return array<string, mixed>
	 */
	private function schemas(string $file): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/' . $file);
		return json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['components']['schemas'];
	}//end schemas()

	/**
	 * The IBAN and account-holder name are optional and nullable, so existing employees stay valid.
	 *
	 * @return void
	 */
	public function testExistingEmployeesStayValid(): void {
		$employee = $this->schemas('hr-objects.json')['Employee'];

		self::assertNotContains('iban', $employee['required']);
		self::assertTrue($employee['properties']['iban']['nullable']);
		self::assertArrayHasKey('tenaamstelling', $employee['properties']);
		self::assertTrue($employee['properties']['tenaamstelling']['nullable']);
		self::assertNotContains('tenaamstelling', $employee['required']);
	}//end testExistingEmployeesStayValid()

	/**
	 * The IBAN pattern rejects a malformed value and accepts a real shape.
	 *
	 * @return void
	 */
	public function testAMalformedIbanFailsThePattern(): void {
		$pattern = '/' . $this->schemas('hr-objects.json')['Employee']['properties']['iban']['pattern'] . '/';

		self::assertSame(0, preg_match($pattern, 'not-an-iban'));
		self::assertSame(0, preg_match($pattern, 'nl91abna0417164300'));
		self::assertSame(1, preg_match($pattern, 'NL91ABNA0417164300'));
	}//end testAMalformedIbanFailsThePattern()

	/**
	 * The payment batch is declared with three required fields and a closed status enum without "paid".
	 *
	 * @return void
	 */
	public function testThePaymentBatchSchemaHasAClosedStatusWithoutPaid(): void {
		$batch = $this->schemas('hr-paybatch.json')['PayrollPaymentBatch'];

		self::assertSame(['payrollRunId', 'period', 'status'], $batch['required']);
		self::assertSame('pending', $batch['properties']['status']['default']);
		self::assertContains('pending', $batch['properties']['status']['enum']);
		self::assertContains('created', $batch['properties']['status']['enum']);
		self::assertNotContains('paid', $batch['properties']['status']['enum']);
	}//end testThePaymentBatchSchemaHasAClosedStatusWithoutPaid()

	/**
	 * The net-pay service has no HTTP client and no SEPA XML writer.
	 *
	 * @return void
	 */
	public function testNoHttpClientAndNoSepaXmlIsShipped(): void {
		$source = (string) file_get_contents(dirname(__DIR__, 3) . '/lib/Service/PayrollNetPayService.php');

		self::assertStringContainsString('ObjectService', $source, 'the scan must be reading the net-pay service');
		foreach (['IClientService', 'curl_init', 'GuzzleHttp', 'DOMDocument', 'XMLWriter', 'SimpleXMLElement', '<Document', 'CstmrCdtTrfInitn'] as $needle) {
			self::assertStringNotContainsString($needle, $source, 'the net-pay service must not contain ' . $needle);
		}
	}//end testNoHttpClientAndNoSepaXmlIsShipped()
}//end class
