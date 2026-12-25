<?php

/**
 * OCC command: humaniq:leave:clear-import-approvals.
 *
 * Lists, and with --apply clears, the approver, approval time and decision a
 * historic import stamped on leave requests as if the importing account
 * approved them now (REQ-LVM-H02). A dry run by default.
 *
 * @category Command
 * @package  OCA\Humaniq\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Command;

use OCA\Humaniq\Service\LeaveImportApprovalRepair;
use Override;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Clears the approvals an import invented on historic leave; a dry run unless --apply.
 *
 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-never-invents-an-approval-req-lvm-h02
 */
class LeaveClearImportApprovalsCommand extends Command {

	/**
	 * Constructor.
	 *
	 * @param LeaveImportApprovalRepair $repair Finds and clears the stamps.
	 */
	public function __construct(
		private readonly LeaveImportApprovalRepair $repair,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, description and options.
	 *
	 * @return void
	 */
	#[Override]
	protected function configure(): void {
		$this->setName(name: 'humaniq:leave:clear-import-approvals')
			->setDescription(description: 'List (or with --apply clear) the approvals a historic import stamped on leave requests')
			->addOption(name: 'by', shortcut: null, mode: InputOption::VALUE_REQUIRED, description: 'The importing account the stamps name', default: 'admin')
			->addOption(name: 'apply', shortcut: null, mode: InputOption::VALUE_NONE, description: 'Write the change; without it nothing is written');
	}//end configure()

	/**
	 * List the candidates, and clear them with --apply.
	 *
	 * @param InputInterface  $input  The options.
	 * @param OutputInterface $output The list.
	 *
	 * @return int 0
	 *
	 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-never-invents-an-approval-req-lvm-h02
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$by   = (string)$input->getOption('by');
		$rows = $this->repair->candidates(by: $by);
		foreach ($rows as $row) {
			$output->writeln(sprintf('%s  %s  approvedAt %s', (string)($row['id'] ?? ''), (string)($row['status'] ?? ''), (string)($row['approvedAt'] ?? '')));
		}

		if ($input->getOption('apply') !== true) {
			$output->writeln(sprintf('%d leave requests carry an import stamp by %s. Nothing was written; run again with --apply.', count($rows), $by));
			return self::SUCCESS;
		}

		$output->writeln(sprintf('Cleared the import stamp on %d leave requests.', $this->repair->apply(rows: $rows, by: $by)));
		return self::SUCCESS;
	}//end execute()
}//end class
