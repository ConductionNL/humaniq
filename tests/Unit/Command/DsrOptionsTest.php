<?php

/**
 * Unit tests for DsrOptions, the shared option reading of the AVG data-subject-request commands.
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
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use OCA\Humaniq\Command\DsrOptions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests for DsrOptions.
 */
class DsrOptionsTest extends TestCase {

	/**
	 * An input with the two options the DSR commands declare.
	 *
	 * @param array<string, mixed> $options The given options, e.g. ['--employee' => 'emp-1'].
	 *
	 * @return ArrayInput
	 */
	private static function input(array $options): ArrayInput {
		return new ArrayInput(
			$options,
			new InputDefinition(
				[
					new InputOption('employee', null, InputOption::VALUE_REQUIRED),
					new InputOption('dsr-request-id', null, InputOption::VALUE_REQUIRED),
				]
			)
		);
	}//end input()

	/**
	 * The employee id is trimmed; a missing or blank one is refused in Dutch on the output.
	 *
	 * @return void
	 */
	public function testTheEmployeeIsRequired(): void {
		$output = new BufferedOutput();
		self::assertSame('emp-1', (new DsrOptions())->requiredEmployeeId(self::input(['--employee' => ' emp-1 ']), $output));
		self::assertSame('', $output->fetch());

		self::assertNull((new DsrOptions())->requiredEmployeeId(self::input(['--employee' => '  ']), $output));
		self::assertSame("--employee is verplicht.\n", $output->fetch());
		self::assertNull((new DsrOptions())->requiredEmployeeId(self::input([]), $output));
		self::assertSame("--employee is verplicht.\n", $output->fetch());
	}//end testTheEmployeeIsRequired()

	/**
	 * The request id is optional: trimmed when given, null when missing or blank.
	 *
	 * @return void
	 */
	public function testTheRequestIdIsOptional(): void {
		self::assertSame('dsr-9', (new DsrOptions())->dsrRequestId(self::input(['--dsr-request-id' => ' dsr-9 '])));
		self::assertNull((new DsrOptions())->dsrRequestId(self::input(['--dsr-request-id' => ' '])));
		self::assertNull((new DsrOptions())->dsrRequestId(self::input([])));
	}//end testTheRequestIdIsOptional()
}//end class
