<?php

/**
 * The GL post reaches shillinq only through OpenRegister's ObjectService.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Source scan of the GL post service and command.
 *
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
 */
class PayrollGLPostSameInstanceTest extends TestCase {

	/**
	 * Neither the service nor the command holds an HTTP client; the channel is ObjectService from the container.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-glpost-shillinq/spec.md#scenario-same-instance-only
	 */
	public function testNoHttpClientReachesShillinq(): void {
		$root = dirname(__DIR__, 3) . '/lib/';
		$sources = [
			'Service/PayrollGLPostService.php',
			'Command/GlPostRunCommand.php',
		];

		foreach ($sources as $relative) {
			$code = (string)file_get_contents($root . $relative);
			$this->assertNotSame('', $code, $relative . ' is unreadable');
			foreach (['IClientService', 'curl_init', 'curl_exec', 'GuzzleHttp', 'file_get_contents(\'http', 'file_get_contents("http'] as $needle) {
				$this->assertStringNotContainsString($needle, $code, $relative . ' must not use ' . $needle);
			}
		}

		$service = (string)file_get_contents($root . 'Service/PayrollGLPostService.php');
		$this->assertStringContainsString('ResolvesObjectService', $service, 'the only channel is ObjectService resolved from the container');
	}//end testNoHttpClientReachesShillinq()
}//end class
