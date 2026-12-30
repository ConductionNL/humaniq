<?php

/**
 * Unit tests for NumericOps.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll\Dsl\Ops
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
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll\Dsl\Ops;

use OCA\Humaniq\Payroll\Dsl\Ops\NumericOps;
use OCA\Humaniq\Payroll\Dsl\Ops\StepOpInterface;
use OCA\Humaniq\Payroll\Dsl\RefResolver;
use OCA\Humaniq\Payroll\Dsl\Rounder;
use OCA\Humaniq\Payroll\Dsl\Vocabulary;
use PHPUnit\Framework\TestCase;

/**
 * The numeric ops are all registered, each under its own name, and the
 * vocabulary adds the match, expression and PHP ops to them.
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-002
 */
class NumericOpsTest extends TestCase {

	/**
	 * Eight numeric ops with distinct names.
	 *
	 * @return void
	 */
	public function testTheEightNumericOpsHaveDistinctNames(): void {
		$ops = (new NumericOps(new RefResolver(), new Rounder()))->ops();
		$names = array_map(static fn (StepOpInterface $op): string => $op->name(), $ops);

		$this->assertCount(8, $ops);
		$this->assertSame($names, array_values(array_unique($names)));
	}//end testTheEightNumericOpsHaveDistinctNames()

	/**
	 * The vocabulary registers the numeric ops and the three others.
	 *
	 * @return void
	 */
	public function testTheVocabularyRegistersElevenOps(): void {
		$names = (new Vocabulary())->ops()->names();
		$numeric = array_map(
			static fn (StepOpInterface $op): string => $op->name(),
			(new NumericOps(new RefResolver(), new Rounder()))->ops()
		);

		$this->assertCount(11, $names);
		$this->assertSame([], array_diff($numeric, $names));
	}//end testTheVocabularyRegistersElevenOps()

}//end class
