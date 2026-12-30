<?php

/**
 * CostAllocationRun unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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
 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CostAllocationRun;
use PHPUnit\Framework\TestCase;

/**
 * A cost allocation run starts blank and each one keeps its own values.
 *
 * @covers \OCA\Humaniq\Service\CostAllocationRun
 */
class CostAllocationRunTest extends TestCase {

	/**
	 * A new run has no run id, period, administration or inputs.
	 *
	 * @return void
	 */
	public function testANewRunIsBlank(): void {
		$run = new CostAllocationRun();

		$this->assertSame('', $run->runId);
		$this->assertSame('', $run->period);
		$this->assertSame('', $run->administrationId);
		$this->assertSame([], $run->inputs);
	}//end testANewRunIsBlank()

	/**
	 * What is set on a run is read back, and two runs do not share state.
	 *
	 * @return void
	 */
	public function testEachRunKeepsItsOwnValues(): void {
		$run = new CostAllocationRun();
		$run->runId            = 'run-1';
		$run->period           = '2026-11';
		$run->administrationId = 'adm-1';
		$run->inputs           = ['costCentres' => ['cc-1' => 0.6, 'cc-2' => 0.4]];

		$other = new CostAllocationRun();

		$this->assertSame('run-1', $run->runId);
		$this->assertSame('2026-11', $run->period);
		$this->assertSame('adm-1', $run->administrationId);
		$this->assertSame(['costCentres' => ['cc-1' => 0.6, 'cc-2' => 0.4]], $run->inputs);
		$this->assertSame('', $other->runId);
		$this->assertSame([], $other->inputs);
	}//end testEachRunKeepsItsOwnValues()
}//end class
