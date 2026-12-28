<?php

/**
 * Net Pay Run Command
 *
 * `occ humaniq:netpay:run [--period YYYY-MM]` — the MVP trigger for
 * payroll-sepa-netpay-shillinq (design.md D8): hands off every payable
 * (approved/posted) PayrollRun's payslips as a draft SEPA PaymentRun into
 * shillinq's PaymentRun register (optionally filtered to one wage period),
 * printing one outcome line per run plus a summary. No automatic lifecycle
 * hook exists yet — PayrollRun transitions are plain data edits today, so
 * this command is run on operator demand until
 * `humaniq-rule-compliance-enforcement` wires guards/events.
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
 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Command;

use OCA\Humaniq\Kernel\Contracts\PayrollNetPayServiceInterface;
use Override;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ command that hands payable payroll runs off to shillinq as draft SEPA
 * PaymentRuns.
 */
class NetPayRunCommand extends Command {

	use TrimmedOptions;

	/**
	 * @param PayrollNetPayServiceInterface $service The net-pay service.
	 */
	public function __construct(
		private readonly PayrollNetPayServiceInterface $service,
	) {
		parent::__construct();

	}//end __construct()

	/**
	 * Declare the command name, description and CLI options.
	 *
	 * @spec exclude Symfony Console plumbing — declares only this command's name, description and options; the SEPA net-pay behaviour those options drive is specified at openspec/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-007, cited on execute() below.
	 *
	 * @return void
	 */
	#[Override]
	protected function configure(): void {
		$this->setName('humaniq:netpay:run')
			->setDescription('Hand off each payable PayrollRun\'s payslips as a draft SEPA PaymentRun into shillinq (MVP trigger; run on operator demand).')
			->addOption('period', null, InputOption::VALUE_REQUIRED, 'Only process runs for this wage period (YYYY-MM).');

	}//end configure()

	/**
	 * @param InputInterface $input Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int 0 when every selected run ends created/skipped-no-shillinq, 1 when any ends failed.
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-007
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$period = $this->trimmedOption($input, 'period');

		$results = $this->service->processPayableRuns($period);

		$output->writeln('<info>Humaniq payroll net pay</info>');

		if ($results === []) {
			$output->writeln('  geen betaalbare loonruns geselecteerd' . ($period !== null ? ' voor periode ' . $period : '') . '.');
			return 0;
		}

		return (new OutcomeReport($output, '  %d run(s) verwerkt, %d mislukt.'))->exitCode($results, self::describeOutcome(...));
	}//end execute()

	/**
	 * The report line for one run's outcome.
	 *
	 * @param array<string, mixed> $result The outcome.
	 * @param string               $status The outcome's status.
	 *
	 * @return string
	 */
	private static function describeOutcome(array $result, string $status): string {
		return sprintf('  run %s: %s — %s', (string)$result['runId'], $status, (string)$result['message']);

	}//end describeOutcome()

}//end class
