<?php

/**
 * LoonaangifteRender: the state of one wage-tax filing being rendered.
 *
 * @category Tests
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

use OCA\Humaniq\Service\LoonaangifteRender;
use PHPUnit\Framework\TestCase;

/**
 * A render starts with no filing, an empty period and two empty dates, and
 * keeps what the render steps write into it.
 *
 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
 */
class LoonaangifteRenderTest extends TestCase {

	/**
	 * A fresh render holds nothing yet, and its dates are a pair of empty days.
	 *
	 * @return void
	 */
	public function testStartsEmpty(): void {
		$render = new LoonaangifteRender();

		self::assertSame([], $render->filing);
		self::assertSame('', $render->period);
		self::assertSame(['', ''], $render->dates);
		self::assertSame([], $render->year);
		self::assertSame([], $render->current);
		self::assertSame([], $render->stored);
		self::assertSame([], $render->corrections);
	}//end testStartsEmpty()

	/**
	 * The filing, period, dates, year, period data and corrections stay as written, in order.
	 *
	 * @return void
	 */
	public function testKeepsWhatTheStepsWrite(): void {
		$render = new LoonaangifteRender();
		$render->filing = ['id' => 'filing-3', 'status' => 'draft'];
		$render->period = '2026-11';
		$render->dates = ['2026-11-01', '2026-11-30'];
		$render->year = ['version' => '2026', 'xsd' => 'loonaangifte-2026.xsd'];
		$render->current = ['run' => ['id' => 'run-1']];
		$render->stored = ['hash' => 'abc'];
		$render->corrections = [['period' => '2026-09'], ['period' => '2026-10']];

		self::assertSame('filing-3', $render->filing['id']);
		self::assertSame('2026-11', $render->period);
		self::assertSame('2026-11-01', $render->dates[0]);
		self::assertSame('2026-11-30', $render->dates[1]);
		self::assertSame('loonaangifte-2026.xsd', $render->year['xsd']);
		self::assertSame('run-1', $render->current['run']['id']);
		self::assertSame('abc', $render->stored['hash']);
		self::assertSame(['2026-09', '2026-10'], array_column($render->corrections, 'period'));
	}//end testKeepsWhatTheStepsWrite()

	/**
	 * Two renders do not share their state.
	 *
	 * @return void
	 */
	public function testRendersDoNotShareState(): void {
		$first = new LoonaangifteRender();
		$second = new LoonaangifteRender();
		$first->corrections[] = ['period' => '2026-08'];
		$first->dates[0] = '2026-08-01';

		self::assertSame([], $second->corrections);
		self::assertSame(['', ''], $second->dates);
	}//end testRendersDoNotShareState()
}//end class
