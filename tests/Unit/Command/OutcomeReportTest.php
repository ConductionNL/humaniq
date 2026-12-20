<?php

/**
 * Unit tests for OutcomeReport, the per-outcome lines and exit code of the posting commands.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Command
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
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use OCA\Humaniq\Command\OutcomeReport;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Tests for OutcomeReport.
 */
class OutcomeReportTest extends TestCase {

	/**
	 * An output that keeps every written line.
	 *
	 * @param array<int, string> $lines Receives the lines.
	 *
	 * @return OutputInterface
	 */
	private function capturingOutput(array &$lines): OutputInterface {
		$output = $this->createMock(OutputInterface::class);
		$output->method('writeln')->willReturnCallback(
			static function (string|iterable $message) use (&$lines): void {
				$lines[] = (string)$message;
			}
		);
		return $output;
	}//end output()

	/**
	 * By default only 'failed' fails; the summary is the given format with the counts.
	 *
	 * @return void
	 */
	public function testOnlyFailedFailsByDefault(): void {
		$lines  = [];
		$report = new OutcomeReport($this->capturingOutput($lines), '%d run(s), %d failed');
		$code   = $report->exitCode(
			[['status' => 'posted'], ['status' => 'skipped'], ['status' => 'failed']],
			static fn (array $outcome, string $status): string => 'run ' . $status
		);

		self::assertSame(1, $code);
		self::assertSame(['run posted', 'run skipped', '<error>run failed</error>', '3 run(s), 1 failed'], $lines);
	}//end testOnlyFailedFailsByDefault()

	/**
	 * failingOn returns a copy with its own failure statuses and leaves the original alone.
	 *
	 * @return void
	 */
	public function testFailingOnReturnsAnAdjustedCopy(): void {
		$lines    = [];
		$report   = new OutcomeReport($this->capturingOutput($lines), '%d/%d');
		$stricter = $report->failingOn(['failed', 'skipped']);
		$describe = static fn (array $outcome, string $status): string => $status;

		self::assertNotSame($report, $stricter);
		self::assertSame(1, $stricter->exitCode([['status' => 'skipped']], $describe));
		self::assertSame(0, $report->exitCode([['status' => 'skipped']], $describe));
		self::assertSame(['<error>skipped</error>', '1/1', 'skipped', '1/0'], $lines);
	}//end testFailingOnReturnsAnAdjustedCopy()
}//end class
