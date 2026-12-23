<?php

/**
 * Unit tests for HoursDedupeMigrationEntriesCommand.
 *
 * Pins the CLI contract: dry run by default, --apply removes, the counts and
 * sample lines are printed, and a failed removal or refused plan exits 1.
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use OCA\Humaniq\Command\HoursDedupeMigrationEntriesCommand;
use OCA\Humaniq\Service\MigrationEntryCleanupService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests for HoursDedupeMigrationEntriesCommand.
 *
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-004
 */
class HoursDedupeMigrationEntriesCommandTest extends TestCase {

	/**
	 * Run the command against a cleanup double returning the given report.
	 *
	 * @param array<string, mixed>|\Throwable $result The report, or an exception to throw.
	 * @param array<string, mixed> $options The command options.
	 * @param bool $expectedDryRun The dry-run flag the service must receive.
	 *
	 * @return array{0: int, 1: string} The exit code and the output.
	 */
	private function runCommand(array|\Throwable $result, array $options, bool $expectedDryRun): array {
		$cleanup = $this->createMock(MigrationEntryCleanupService::class);
		$call = $cleanup->expects($this->once())->method('run')->with($expectedDryRun);
		if ($result instanceof \Throwable) {
			$call->willThrowException($result);
		} else {
			$call->willReturn($result);
		}

		$command = new HoursDedupeMigrationEntriesCommand($cleanup);
		$output = new BufferedOutput();
		$code = $command->run(new ArrayInput($options), $output);

		return [$code, $output->fetch()];
	}//end runCommand()

	/**
	 * Build a report.
	 *
	 * @param int $failed The failed count.
	 *
	 * @return array<string, mixed>
	 */
	private function report(int $failed = 0): array {
		return [
			'timesheets' => 4,
			'migrationEntries' => 6,
			'aggregates' => 5,
			'notAggregate' => 1,
			'duplicates' => 2,
			'shadowed' => 1,
			'removed' => 3,
			'failed' => $failed,
			'samples' => ['duplicates' => ['u1', 'u2'], 'shadowed' => [], 'notAggregate' => ['u9']],
		];
	}//end report()

	/**
	 * Without --apply the service gets a dry run and the output says so.
	 *
	 * @return void
	 */
	public function testDryRunPrintsCountsAndSamples(): void {
		[$code, $text] = $this->runCommand($this->report(), [], true);

		$this->assertSame(0, $code);
		$this->assertStringContainsString('dry run', $text);
		$this->assertStringContainsString('timesheets=4 migrationEntries=6 aggregates=5 notAggregate=1 duplicates=2 shadowed=1 removed=3 failed=0', $text);
		$this->assertStringContainsString('sample duplicates: u1, u2', $text);
		$this->assertStringContainsString('sample notAggregate: u9', $text);
		$this->assertStringNotContainsString('sample shadowed', $text, 'An empty sample list is not printed.');
	}//end testDryRunPrintsCountsAndSamples()

	/**
	 * With --apply the service is told to write.
	 *
	 * @return void
	 */
	public function testApplyPassesDryRunFalse(): void {
		[$code, $text] = $this->runCommand($this->report(), ['--apply' => true], false);

		$this->assertSame(0, $code);
		$this->assertStringNotContainsString('dry run', $text);
	}//end testApplyPassesDryRunFalse()

	/**
	 * A failed removal exits 1 and says how many.
	 *
	 * @return void
	 */
	public function testFailedRemovalExitsOne(): void {
		[$code, $text] = $this->runCommand($this->report(2), ['--apply' => true], false);

		$this->assertSame(1, $code);
		$this->assertStringContainsString('2 entries could not be removed', $text);
	}//end testFailedRemovalExitsOne()

	/**
	 * A refused plan prints the reason and exits 1.
	 *
	 * @return void
	 */
	public function testRefusedPlanExitsOne(): void {
		[$code, $text] = $this->runCommand(new \RuntimeException('plan refused'), [], true);

		$this->assertSame(1, $code);
		$this->assertStringContainsString('plan refused', $text);
	}//end testRefusedPlanExitsOne()

}//end class
