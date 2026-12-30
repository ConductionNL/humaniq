<?php

/**
 * Unit test for CorrectionRender: the record of one correction being made starts empty.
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
 * @spec openspec/specs/loonaangifte-correction/spec.md#REQ-LHC-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CorrectionRender;
use PHPUnit\Framework\TestCase;

/**
 * A new correction render holds nothing yet, and each one keeps its own values.
 */
class CorrectionRenderTest extends TestCase {

	/**
	 * Every field starts empty so a half-built correction never reads a stale value.
	 *
	 * @return void
	 */
	public function testANewRenderHoldsNothing(): void {
		$render = new CorrectionRender();

		$this->assertSame(expected: [], actual: $render->correction);
		$this->assertSame(expected: '', actual: $render->period);
		$this->assertSame(expected: ['', ''], actual: $render->dates);
		$this->assertSame(expected: [], actual: $render->year);
		$this->assertSame(expected: [], actual: $render->current);
		$this->assertSame(expected: [], actual: $render->stored);
	}//end testANewRenderHoldsNothing()

	/**
	 * The values set on one render stay on it and do not leak into the next.
	 *
	 * @return void
	 */
	public function testEachRenderKeepsItsOwnValues(): void {
		$first = new CorrectionRender();
		$first->correction = ['id' => 'corr-1'];
		$first->period = '2026-03';
		$first->dates = ['2026-03-01', '2026-03-31'];
		$first->year = ['version' => '2026'];
		$first->current = ['administration' => 'adm-1'];
		$first->stored = ['reason' => 'late salary'];

		$second = new CorrectionRender();

		$this->assertSame(expected: ['id' => 'corr-1'], actual: $first->correction);
		$this->assertSame(expected: ['2026-03-01', '2026-03-31'], actual: $first->dates);
		$this->assertSame(expected: ['reason' => 'late salary'], actual: $first->stored);
		$this->assertSame(expected: [], actual: $second->correction);
		$this->assertSame(expected: '', actual: $second->period);
		$this->assertSame(expected: ['', ''], actual: $second->dates);
		$this->assertSame(expected: [], actual: $second->year);
		$this->assertSame(expected: [], actual: $second->current);
		$this->assertSame(expected: [], actual: $second->stored);
	}//end testEachRenderKeepsItsOwnValues()
}//end class
