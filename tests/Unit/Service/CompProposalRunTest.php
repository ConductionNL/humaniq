<?php

/**
 * Unit tests for CompProposalRun.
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CompProposalRun;
use PHPUnit\Framework\TestCase;

/**
 * A proposal run starts empty and keeps what a step writes to it, separately per run.
 */
class CompProposalRunTest extends TestCase {

	public function testAFreshRunIsEmptyAndNotADryRun(): void {
		$run = new CompProposalRun();

		$this->assertSame('', $run->cycleId);
		$this->assertSame('', $run->callerUid);
		$this->assertFalse($run->dryRun);
		$this->assertSame([], $run->cycle);
		$this->assertSame([], $run->selection);
		$this->assertSame([], $run->existing);
		$this->assertSame([], $run->contracts);
		$this->assertSame([], $run->outcome);
	}

	public function testWhatAStepWritesIsKeptOnThatRunOnly(): void {
		$first  = new CompProposalRun();
		$second = new CompProposalRun();

		$first->cycleId = 'cycle-1';
		$first->dryRun  = true;
		$first->outcome = ['created' => 2];

		$this->assertSame('cycle-1', $first->cycleId);
		$this->assertTrue($first->dryRun);
		$this->assertSame(['created' => 2], $first->outcome);
		$this->assertSame('', $second->cycleId);
		$this->assertFalse($second->dryRun);
		$this->assertSame([], $second->outcome);
	}
}
