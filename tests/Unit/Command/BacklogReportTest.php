<?php

/**
 * Unit tests for BacklogReport, the per-attempt lines and exit code of the document backlog command.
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
 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use OCA\Humaniq\Command\BacklogReport;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Tests for BacklogReport.
 */
class BacklogReportTest extends TestCase {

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
	 * Each attempt gets its line, failures in error tags, then the Dutch summary; any failure exits 1.
	 *
	 * @return void
	 */
	public function testFailuresAreMarkedAndCounted(): void {
		$lines  = [];
		$report = new BacklogReport($this->capturingOutput($lines), ['failed', 'skipped-no-docudesk']);

		$code = $report->exitCode(
			[['id' => 'a', 'status' => 'generated'], ['id' => 'b', 'status' => 'failed'], ['id' => 'c', 'status' => 'skipped-no-docudesk']],
			static fn (array $result, string $status): string => $result['id'] . ' ' . $status
		);

		self::assertSame(1, $code);
		self::assertSame(['a generated', '<error>b failed</error>', '<error>c skipped-no-docudesk</error>', '  3 poging(en) verwerkt, 2 mislukt.'], $lines);
	}//end testFailuresAreMarkedAndCounted()

	/**
	 * Without failures, or without attempts, the command exits 0.
	 *
	 * @return void
	 */
	public function testNoFailuresExitZero(): void {
		$lines  = [];
		$report = new BacklogReport($this->capturingOutput($lines), ['failed']);

		self::assertSame(0, $report->exitCode([['status' => 'generated']], static fn (array $result, string $status): string => $status));
		self::assertSame(0, $report->exitCode([], static fn (array $result, string $status): string => $status));
		self::assertSame(['generated', '  1 poging(en) verwerkt, 0 mislukt.', '  0 poging(en) verwerkt, 0 mislukt.'], $lines);
	}//end testNoFailuresExitZero()
}//end class
