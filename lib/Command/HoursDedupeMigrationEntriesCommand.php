<?php

/**
 * Humaniq Hours Dedupe Migration Entries Command
 *
 * `occ humaniq:hours:dedupe-migration-entries [--apply]`: removes the surplus
 * aggregate time entries that earlier, non-idempotent runs of the
 * MigrateHoursProcess repair step created. Dated `origin: "migration"` rows
 * (the per-worklog load, the Tempo sync) are never removed. Without `--apply`
 * it is a dry run: it prints the counts per reason with sample uuids and
 * writes nothing. A plan that would remove a dated entry is refused. Which rows count as
 * surplus is documented on MigrationEntryCleanupService.
 *
 * @category Command
 * @package  OCA\Humaniq\Command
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

namespace OCA\Humaniq\Command;

use OCA\Humaniq\Service\MigrationEntryCleanupService;
use Override;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Dry-run-first removal of surplus migration time entries.
 *
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-004
 */
class HoursDedupeMigrationEntriesCommand extends Command {

	/**
	 * Constructor.
	 *
	 * @param MigrationEntryCleanupService $cleanup The cleanup service.
	 */
	public function __construct(
		private readonly MigrationEntryCleanupService $cleanup,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Configure the command.
	 *
	 * @return void
	 */
	#[Override]
	protected function configure(): void {
		$this->setName('humaniq:hours:dedupe-migration-entries')
			->setDescription('Remove the surplus aggregate entries left by earlier non-idempotent repair runs (dry run unless --apply). Exits 1 when an entry failed or the plan was refused.')
			->addOption('apply', null, InputOption::VALUE_NONE, 'Remove the surplus entries; without it nothing is written.');
	}//end configure()

	/**
	 * Run the cleanup and print its counts.
	 *
	 * @param InputInterface $input The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int 0 on success, 1 when an entry could not be removed, the entries could not be read or the plan was refused.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-004
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$apply = ($input->getOption('apply') === true);

		try {
			$report = $this->cleanup->run(dryRun: $apply === false);
		} catch (\RuntimeException $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}

		$output->writeln($apply === true ? '<info>Migration entry cleanup</info>' : '<info>Migration entry cleanup (dry run, nothing written; pass --apply to remove)</info>');
		$this->writeReport($output, $report);

		if ($report['failed'] > 0) {
			$output->writeln(sprintf('<error>%d entries could not be removed; see the log.</error>', $report['failed']));
			return 1;
		}

		return 0;
	}//end execute()

	/**
	 * Write the counts line and the sample lines of a cleanup report.
	 *
	 * @param OutputInterface $output The command output.
	 * @param array<string, mixed> $report The report from the cleanup service.
	 *
	 * @return void
	 */
	private function writeReport(OutputInterface $output, array $report): void {
		$output->writeln(sprintf(
			'  timesheets=%d migrationEntries=%d aggregates=%d notAggregate=%d duplicates=%d shadowed=%d removed=%d failed=%d',
			$report['timesheets'],
			$report['migrationEntries'],
			$report['aggregates'],
			$report['notAggregate'],
			$report['duplicates'],
			$report['shadowed'],
			$report['removed'],
			$report['failed']
		));
		foreach ($report['samples'] as $reason => $uuids) {
			if ($uuids !== []) {
				$output->writeln(sprintf('  sample %s: %s', $reason, implode(', ', $uuids)));
			}
		}
	}//end writeReport()

}//end class
