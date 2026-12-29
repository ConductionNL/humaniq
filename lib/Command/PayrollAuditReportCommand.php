<?php

/**
 * Payroll Audit Report Command
 *
 * `occ humaniq:payroll:audit-report <runId>`: requests the defensible audit
 * report of one payroll run (REQ-AUDP-004) and prints its status, the number
 * of payslips and the audit-trail chain verdict. Without docudesk it prints
 * `skipped-no-docudesk` and exits 0, because a missing docudesk is not an
 * error of the run.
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
 * @spec openspec/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Command;

use OCA\Humaniq\Service\PayrollAuditReportService;
use Override;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ command that requests the audit report of one payroll run.
 *
 * @spec openspec/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
 */
class PayrollAuditReportCommand extends Command {

	/**
	 * @param PayrollAuditReportService $reports Requests the run's audit report.
	 */
	public function __construct(
		private readonly PayrollAuditReportService $reports,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
	 */
	#[Override]
	protected function configure(): void {
		$this->setName('humaniq:payroll:audit-report')
			->setDescription('Render the audit report of one payroll run: its payslips\' provenance and the audit-trail chain check. The chain check reads the audit trail, which OpenRegister only lets an administrator or auditor do; without one it reports the chain as not verified.')
			->addArgument('runId', InputArgument::REQUIRED, 'The PayrollRun id.');
	}//end configure()

	/**
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int 0 when the report was generated or skipped without docudesk, 1 when it failed.
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$result = $this->reports->request(runId: trim((string)$input->getArgument('runId')));

		$output->writeln(sprintf('status: %s', $result['status']));
		if (isset($result['auditReport']) === true) {
			$valid = ($result['auditReport']['chainVerification']['valid'] ?? null);
			$output->writeln(sprintf('payslips: %d', count((array)($result['auditReport']['payslips'] ?? []))));
			$output->writeln(sprintf('chain: %s', match ($valid) { true => 'valid', false => 'broken', default => 'not verified' }));
		}

		if (isset($result['error']) === true) {
			$output->writeln('<error>' . $result['error'] . '</error>');
		}

		return ($result['status'] === 'failed' ? 1 : 0);
	}//end execute()
}//end class
