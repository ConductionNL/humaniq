<?php

/**
 * AvgDsrRectifyRequest unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Command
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
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use OCA\Humaniq\Command\AvgDsrRectifyRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;

/**
 * Reading and validating the rectify command's options.
 */
class AvgDsrRectifyRequestTest extends TestCase {

	/**
	 * Build a request from option values.
	 *
	 * @param string $employee Employee option
	 * @param string $dsr      DSR request id option
	 * @param string $changes  Changes option (JSON)
	 *
	 * @return AvgDsrRectifyRequest
	 */
	private function request(string $employee, string $dsr, string $changes): AvgDsrRectifyRequest {
		$definition = new InputDefinition(
			[
				new InputOption('employee', null, InputOption::VALUE_REQUIRED),
				new InputOption('dsr-request-id', null, InputOption::VALUE_REQUIRED),
				new InputOption('changes', null, InputOption::VALUE_REQUIRED),
			]
		);
		$input = new ArrayInput(
			['--employee' => $employee, '--dsr-request-id' => $dsr, '--changes' => $changes],
			$definition
		);
		return AvgDsrRectifyRequest::fromInput($input);
	}

	/**
	 * Options are trimmed and the changes decoded.
	 *
	 * @return void
	 */
	public function testFromInputTrimsAndDecodes(): void {
		$request = $this->request(' e1 ', ' d1 ', '{"phone":"06"}');
		$this->assertSame('e1', $request->employeeId);
		$this->assertSame('d1', $request->dsrRequestId);
		$this->assertSame(['phone' => '06'], $request->changes);
		$this->assertNull($request->inputError());
	}

	/**
	 * A missing employee is refused first.
	 *
	 * @return void
	 */
	public function testMissingEmployeeIsRefused(): void {
		$this->assertSame('--employee is verplicht.', $this->request('', 'd1', '{"a":1}')->inputError());
		$this->assertSame('--employee is verplicht.', $this->request('  ', '', '{}')->inputError());
	}

	/**
	 * A missing DSR request id is refused.
	 *
	 * @return void
	 */
	public function testMissingDsrIdIsRefused(): void {
		$this->assertSame('--dsr-request-id is verplicht.', $this->request('e1', '', '{"a":1}')->inputError());
	}

	/**
	 * Empty, invalid or scalar changes are refused.
	 *
	 * @return void
	 */
	public function testEmptyOrInvalidChangesAreRefused(): void {
		$message = '--changes moet een niet-lege JSON-object zijn.';
		$this->assertSame($message, $this->request('e1', 'd1', '{}')->inputError());
		$this->assertSame($message, $this->request('e1', 'd1', 'not json')->inputError());
		$this->assertSame($message, $this->request('e1', 'd1', '"text"')->inputError());
	}
}
