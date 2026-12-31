<?php

/**
 * Tests for TrimmedOptions.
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
 * @spec exclude helper trait, no behavioural spec surface.
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use OCA\Humaniq\Command\TrimmedOptions;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * Tests for TrimmedOptions.
 */
#[CoversTrait(TrimmedOptions::class)]
class TrimmedOptionsTest extends TestCase {

	/**
	 * Read the `name` option from an input carrying the given value.
	 *
	 * @param mixed $value The option value.
	 *
	 * @return string|null
	 */
	private function read(mixed $value): ?string {
		$input = new ArrayInput(['--name' => $value], new InputDefinition([new InputOption('name', null, InputOption::VALUE_OPTIONAL)]));
		$host  = new class {
			use TrimmedOptions;

			/**
			 * Public door to the trait method.
			 *
			 * @param InputInterface $input Console input.
			 *
			 * @return string|null
			 */
			public function run(InputInterface $input): ?string {
				return $this->trimmedOption($input, 'name');
			}//end run()
		};

		return $host->run($input);
	}//end read()

	/**
	 * A padded string comes back trimmed.
	 *
	 * @return void
	 */
	public function testPaddedValueIsTrimmed(): void {
		$this->assertSame('abc', $this->read('  abc '));
	}//end testPaddedValueIsTrimmed()

	/**
	 * A blank string gives null.
	 *
	 * @return void
	 */
	public function testBlankValueGivesNull(): void {
		$this->assertNull($this->read('   '));
	}//end testBlankValueGivesNull()

	/**
	 * A missing option or one that is no string gives null.
	 *
	 * @return void
	 */
	public function testNonStringGivesNull(): void {
		$this->assertNull($this->read(null));
		$this->assertNull($this->read(12));
	}//end testNonStringGivesNull()
}//end class
