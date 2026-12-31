<?php

/**
 * Unit tests for TrimmedOptions, the shared option reading of the occ commands.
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
 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use OCA\Humaniq\Command\TrimmedOptions;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;

/**
 * Tests for TrimmedOptions.
 */
#[CoversTrait(TrimmedOptions::class)]
class TrimmedOptionsTest extends TestCase {

	/**
	 * The trait's reader, called on a command-shaped object.
	 *
	 * @param array<string, mixed> $options The given options, e.g. ['--period' => '2026-01'].
	 * @param string               $name    The option to read.
	 *
	 * @return string|null
	 */
	private static function read(array $options, string $name): ?string {
		$input   = new ArrayInput($options, new InputDefinition([new InputOption('period', null, InputOption::VALUE_REQUIRED)]));
		$command = new class () {
			use TrimmedOptions;

			/**
			 * Opens the protected reader to the test.
			 *
			 * @param ArrayInput $input Console input.
			 * @param string     $name  The option name.
			 *
			 * @return string|null
			 */
			public function read(ArrayInput $input, string $name): ?string {
				return $this->trimmedOption($input, $name);
			}//end read()
		};

		return $command->read($input, $name);
	}//end read()

	/**
	 * A value is trimmed; a blank or absent option reads as null.
	 *
	 * @return void
	 */
	public function testAValueIsTrimmedAndABlankOneIsAbsent(): void {
		self::assertSame('2026-01', self::read(['--period' => '  2026-01 '], 'period'));
		self::assertNull(self::read(['--period' => '   '], 'period'));
		self::assertNull(self::read([], 'period'));
	}//end testAValueIsTrimmedAndABlankOneIsAbsent()
}//end class
