<?php

/**
 * CorrectionComparison unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll\Loonaangifte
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

namespace OCA\Humaniq\Tests\Unit\Payroll\Loonaangifte;

use OCA\Humaniq\Payroll\Loonaangifte\CorrectionComparison;
use PHPUnit\Framework\TestCase;

/**
 * One comparison of the received stand with the current relationships starts empty and keeps what is collected.
 *
 * @covers \OCA\Humaniq\Payroll\Loonaangifte\CorrectionComparison
 */
class CorrectionComparisonTest extends TestCase {

	/**
	 * A new comparison holds nothing received, no lines, no initial trees and no withdrawals.
	 *
	 * @return void
	 */
	public function testANewComparisonStartsEmpty(): void {
		$comparison = new CorrectionComparison();

		self::assertSame([], $comparison->received);
		self::assertSame([], $comparison->lines);
		self::assertSame([], $comparison->initial);
		self::assertSame([], $comparison->withdrawn);
	}

	/**
	 * The comparison keeps what the correction builder collects in each list.
	 *
	 * @return void
	 */
	public function testTheListsKeepWhatIsCollected(): void {
		$comparison            = new CorrectionComparison();
		$comparison->received  = ['k1' => ['key' => 'k1']];
		$comparison->lines     = [['type' => 'correction']];
		$comparison->initial   = [['tree' => 'a']];
		$comparison->withdrawn = [['key' => 'k2']];

		self::assertSame(['k1' => ['key' => 'k1']], $comparison->received);
		self::assertSame([['type' => 'correction']], $comparison->lines);
		self::assertSame([['tree' => 'a']], $comparison->initial);
		self::assertSame([['key' => 'k2']], $comparison->withdrawn);
	}

	/**
	 * Two comparisons do not share state.
	 *
	 * @return void
	 */
	public function testTwoComparisonsDoNotShareState(): void {
		$first        = new CorrectionComparison();
		$first->lines = [['type' => 'correction']];

		self::assertSame([], (new CorrectionComparison())->lines);
	}
}
