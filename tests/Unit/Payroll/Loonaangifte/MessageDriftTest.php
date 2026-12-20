<?php

/**
 * Unit tests for MessageDrift, the check that a built loonaangifte message still matches its run.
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
 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll\Loonaangifte;

use OCA\Humaniq\Payroll\Loonaangifte\MessageDrift;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MessageDrift.
 */
class MessageDriftTest extends TestCase {

	/**
	 * A filing whose message was built from run-1 as calculated at noon with 1234.56 loonheffing.
	 *
	 * @param array<string, mixed> $overrides Fields to replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function filing(array $overrides=[]): array {
		return array_merge(
			['messageXml' => '<Loonaangifte/>', 'messageRunId' => 'run-1', 'messageRunCalculatedAt' => '2026-05-25T12:00:00Z', 'messageRunTotalLoonheffing' => 1234.56],
			$overrides
		);
	}//end filing()

	/**
	 * A context holding run-1.
	 *
	 * @param array<string, mixed> $run Fields of run-1.
	 *
	 * @return array<string, mixed>
	 */
	private static function context(array $run): array {
		return ['payroll' => ['runsById' => ['run-1' => $run]]];
	}//end context()

	/**
	 * The unchanged run matches, also within half a cent of loonheffing.
	 *
	 * @return void
	 */
	public function testAnUnchangedRunMatches(): void {
		self::assertTrue(MessageDrift::matchesRun(self::filing(), self::context(['calculatedAt' => '2026-05-25T12:00:00Z', 'totalLoonheffing' => '1234.56'])));
		self::assertTrue(MessageDrift::matchesRun(self::filing(), self::context(['calculatedAt' => '2026-05-25T12:00:00Z', 'totalLoonheffing' => 1234.564])));
	}//end testAnUnchangedRunMatches()

	/**
	 * A recalculated run or a changed total is drift.
	 *
	 * @return void
	 */
	public function testARecalculatedRunOrAChangedTotalDrifts(): void {
		self::assertFalse(MessageDrift::matchesRun(self::filing(), self::context(['calculatedAt' => '2026-05-26T08:00:00Z', 'totalLoonheffing' => 1234.56])));
		self::assertFalse(MessageDrift::matchesRun(self::filing(), self::context(['calculatedAt' => '2026-05-25T12:00:00Z', 'totalLoonheffing' => 1234.57])));
	}//end testARecalculatedRunOrAChangedTotalDrifts()

	/**
	 * A run that is gone from the loaded runs is drift.
	 *
	 * @return void
	 */
	public function testAVanishedRunDrifts(): void {
		self::assertFalse(MessageDrift::matchesRun(self::filing(['messageRunId' => 'run-2']), self::context(['calculatedAt' => '2026-05-25T12:00:00Z'])));
	}//end testAVanishedRunDrifts()

	/**
	 * Nothing to compare (no message, no run id, or no runs loaded) is not drift.
	 *
	 * @return void
	 */
	public function testNothingToCompareIsNoDrift(): void {
		$changed = self::context(['calculatedAt' => 'other', 'totalLoonheffing' => 0]);
		self::assertTrue(MessageDrift::matchesRun(self::filing(['messageXml' => "  \n"]), $changed));
		self::assertTrue(MessageDrift::matchesRun(self::filing(['messageRunId' => '']), $changed));
		self::assertTrue(MessageDrift::matchesRun(self::filing(), ['payroll' => []]));
	}//end testNothingToCompareIsNoDrift()
}//end class
