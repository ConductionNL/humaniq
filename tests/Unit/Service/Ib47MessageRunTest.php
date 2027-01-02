<?php

/**
 * Unit tests for Ib47MessageRun.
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

use OCA\Humaniq\Service\Ib47MessageRun;
use PHPUnit\Framework\TestCase;

/**
 * A third-party report run starts empty and keeps what a step writes to it, separately per run.
 */
class Ib47MessageRunTest extends TestCase {

	/**
	 * A new run holds nothing yet.
	 *
	 * @return void
	 */
	public function testAFreshRunIsEmptyAndHasNoCurrentReport(): void {
		$run = new Ib47MessageRun();

		$this->assertSame('', $run->administrationId);
		$this->assertSame(0, $run->year);
		$this->assertSame('', $run->userId);
		$this->assertNull($run->current);
		$this->assertSame([], $run->administration);
		$this->assertSame([], $run->totals);
		$this->assertSame([], $run->lines);
		$this->assertSame([], $run->findings);
	}

	/**
	 * Two runs do not share state.
	 *
	 * @return void
	 */
	public function testWhatAStepWritesIsKeptOnThatRunOnly(): void {
		$first  = new Ib47MessageRun();
		$second = new Ib47MessageRun();

		$first->year    = 2026;
		$first->current = ['id' => 'r1'];
		$first->lines[] = ['code' => 'A'];

		$this->assertSame(2026, $first->year);
		$this->assertSame(['id' => 'r1'], $first->current);
		$this->assertCount(1, $first->lines);
		$this->assertSame(0, $second->year);
		$this->assertNull($second->current);
		$this->assertSame([], $second->lines);
	}
}
