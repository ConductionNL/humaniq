<?php

/**
 * Unit tests for HireMatchRun: the wanted hires, the employees and the matches of one hire-to-employee run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/hire-to-employee/spec.md#REQ-HTE-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HireMatchRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * HireMatchRun starts empty and keeps what it is given.
 *
 * @spec openspec/specs/hire-to-employee/spec.md#REQ-HTE-002
 */
#[CoversClass(HireMatchRun::class)]
final class HireMatchRunTest extends TestCase {

	/**
	 * A new run wants nothing, sees no employees and has found no match.
	 *
	 * @return void
	 */
	public function testANewOneIsEmpty(): void {
		$run = new HireMatchRun();

		$this->assertSame(expected: [], actual: $run->wanted);
		$this->assertSame(expected: [], actual: $run->employees);
		$this->assertSame(expected: [], actual: $run->found);
	}//end testANewOneIsEmpty()

	/**
	 * The wanted hires, the employees and the matches are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesWhatItIsGiven(): void {
		$run = new HireMatchRun();

		$run->wanted    = ['cand-1' => 'Jane Doe'];
		$run->employees = [['id' => 'emp-1', 'name' => 'Jane Doe']];
		$run->found     = ['cand-1' => ['id' => 'emp-1', 'name' => 'Jane Doe']];

		$this->assertSame(expected: ['cand-1' => 'Jane Doe'], actual: $run->wanted);
		$this->assertSame(expected: [['id' => 'emp-1', 'name' => 'Jane Doe']], actual: $run->employees);
		$this->assertSame(expected: ['cand-1' => ['id' => 'emp-1', 'name' => 'Jane Doe']], actual: $run->found);
	}//end testItCarriesWhatItIsGiven()
}//end class
