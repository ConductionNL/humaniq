<?php

/**
 * HandoffCompilation unit tests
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
 * @spec openspec/specs/payroll-external-bureau-handoff/spec.md#REQ-PXB-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HandoffCompilation;
use PHPUnit\Framework\TestCase;

/**
 * The state of one handoff being compiled starts empty and keeps what the exchange service sets.
 *
 * @covers \OCA\Humaniq\Service\HandoffCompilation
 */
class HandoffCompilationTest extends TestCase {

	/**
	 * A new compilation names no administration, period or account and holds no handoff.
	 *
	 * @return void
	 */
	public function testANewCompilationStartsEmpty(): void {
		$run = new HandoffCompilation();

		self::assertSame('', $run->administrationId);
		self::assertSame('', $run->period);
		self::assertSame('', $run->userId);
		self::assertSame([], $run->handoffs);
		self::assertNull($run->current);
		self::assertSame('', $run->handoffId);
	}

	/**
	 * Every field keeps what it is given.
	 *
	 * @return void
	 */
	public function testTheFieldsKeepWhatTheServiceSetsThem(): void {
		$run                   = new HandoffCompilation();
		$run->administrationId = 'adm-1';
		$run->period           = '2026-03';
		$run->userId           = 'alice';
		$run->handoffs         = [['id' => 'h1']];
		$run->current          = ['id' => 'h1'];
		$run->handoffId        = 'h1';

		self::assertSame('adm-1', $run->administrationId);
		self::assertSame('2026-03', $run->period);
		self::assertSame('alice', $run->userId);
		self::assertSame([['id' => 'h1']], $run->handoffs);
		self::assertSame(['id' => 'h1'], $run->current);
		self::assertSame('h1', $run->handoffId);
	}

	/**
	 * Two compilations do not share state.
	 *
	 * @return void
	 */
	public function testTwoCompilationsDoNotShareState(): void {
		$first         = new HandoffCompilation();
		$first->period = '2026-01';

		self::assertSame('', (new HandoffCompilation())->period);
	}
}
