<?php

/**
 * Declaration and source-scan tests for the payroll GL post surface.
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
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the PayrollGLPost schema and the same-instance rule.
 */
class PayrollGlPostDeclarationTest extends TestCase {

	/**
	 * The merged fragments declare PayrollGLPost and the minimal pending
	 * record of the spec validates against it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
	 */
	public function testAPendingGlPostValidates(): void {
		$schema = RegisterSchemaValidator::schema('PayrollGLPost');
		self::assertSame('object', ($schema['type'] ?? 'object'));

		self::assertSame(
			[],
			RegisterSchemaValidator::errors(
				'PayrollGLPost',
				['payrollRunId' => '3f2b8c1e-6a4d-4e0b-9c71-2d5e8f1a7b40', 'period' => '2026-05', 'status' => 'pending']
			)
		);

	}//end testAPendingGlPostValidates()

	/**
	 * A status outside the declared enum is rejected, the declared ones are not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
	 */
	public function testAnUnknownStatusIsRejected(): void {
		$record = ['payrollRunId' => '3f2b8c1e-6a4d-4e0b-9c71-2d5e8f1a7b40', 'period' => '2026-05', 'status' => 'done'];
		self::assertNotSame([], RegisterSchemaValidator::errors('PayrollGLPost', $record), 'status "done" must be an enum violation');

		foreach (['pending', 'posted', 'failed', 'skipped-no-shillinq'] as $status) {
			$record['status'] = $status;
			self::assertSame([], RegisterSchemaValidator::errors('PayrollGLPost', $record), $status . ' is a declared status');
		}

	}//end testAnUnknownStatusIsRejected()

	/**
	 * The GL post service and its command reach shillinq only through
	 * OpenRegister's ObjectService: no HTTP client of any kind.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
	 */
	public function testTheOnlyChannelToShillinqIsTheObjectService(): void {
		$root = dirname(__DIR__, 3);
		foreach (['lib/Service/PayrollGLPostService.php', 'lib/Command/GlPostRunCommand.php'] as $file) {
			$source = (string) file_get_contents($root . '/' . $file);
			foreach (['IClientService', 'IClient', 'curl_', 'GuzzleHttp', 'file_get_contents(\'http', 'fopen(\'http', 'stream_context_create'] as $needle) {
				self::assertStringNotContainsString($needle, $source, $file . ' must not carry ' . $needle);
			}
		}

		$service = (string) file_get_contents($root . '/lib/Service/PayrollGLPostService.php');
		self::assertStringContainsString('use ResolvesObjectService;', $service);
		$trait = (string) file_get_contents($root . '/lib/Support/ResolvesObjectService.php');
		self::assertStringContainsString("'OCA\\OpenRegister\\Service\\ObjectService'", $trait);

	}//end testTheOnlyChannelToShillinqIsTheObjectService()

}//end class
