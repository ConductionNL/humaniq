<?php

/**
 * Documents Generate Command
 *
 * `occ humaniq:documents:generate [--type <t>] [--employee <id>] [--period
 * <YYYY-MM>] [--year <YYYY>]` -- the MVP trigger for humaniq-docudesk-documents
 * (design.md D7), widened by payslip-pdf-docudesk (design.md D5): with no
 * options, processes the `nl-contract-schriftelijk` backlog (every permanent,
 * written EmploymentContract without an active arbeidsovereenkomst
 * document). A letter documentType other than arbeidsovereenkomst has no
 * backlog semantics and requires `--employee`. `--type loonstrook` has real
 * backlog semantics -- every Payslip lacking an active loonstrook document,
 * optionally narrowed by `--period`/`--employee`. `--type jaaropgaaf`
 * REQUIRES `--year` and aggregates-then-renders per employee with payslips
 * in that year. No automatic lifecycle hook exists yet -- this command is
 * run on operator demand (or via the EmploymentContractDetail/PayslipDetail
 * page action, for a single subject) until a lifecycle hook lands.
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
 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-007
 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Command;

use OCA\Humaniq\Kernel\Contracts\HrDocumentServiceInterface;
use Override;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ command that generates standard HR documents via docudesk.
 */
class DocumentsGenerateCommand extends Command {

	use TrimmedOptions;

	/**
	 * Valid `--type` values (GeneratedDocument.documentType enum).
	 *
	 * @var string[]
	 */
	private const DOCUMENT_TYPES = [
		'arbeidsovereenkomst',
		'aanbiedingsbrief',
		'werkgeversverklaring',
		'getuigschrift',
		'loonstrook',
		'jaaropgaaf',
	];

	/**
	 * Outcome statuses that count as a failure for the command's exit code.
	 *
	 * @var string[]
	 */
	private const FAILURE_STATUSES = ['failed', 'usage-error'];

	/**
	 * @param HrDocumentServiceInterface $service         The document-generation service.
	 * @param PrivilegedSessionResolver  $sessionResolver Establishes the --as-user session the run renders as.
	 */
	public function __construct(
		private readonly HrDocumentServiceInterface $service,
		private readonly PrivilegedSessionResolver $sessionResolver,
	) {
		parent::__construct();

	}//end __construct()

	/**
	 * Declare the command name, description and CLI options.
	 *
	 * @spec exclude Symfony Console plumbing — declares only this command's name, description and options; the generation behaviour those options drive is specified at openspec/specs/humaniq-docudesk-documents/spec.md#REQ-HDD-007 and openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-003, both cited on execute() below.
	 *
	 * @return void
	 */
	#[Override]
	protected function configure(): void {
		$this->setName('humaniq:documents:generate')
			->setDescription('Generate standard HR documents via docudesk (default: backlog of permanent written contracts missing an arbeidsovereenkomst).')
			->addOption('type', null, InputOption::VALUE_REQUIRED, 'Document type (arbeidsovereenkomst|aanbiedingsbrief|werkgeversverklaring|getuigschrift|loonstrook|jaaropgaaf).')
			->addOption('employee', null, InputOption::VALUE_REQUIRED, 'Restrict to one Employee id (required for employee-level letter types).')
			->addOption('period', null, InputOption::VALUE_REQUIRED, 'Restrict the loonstrook backlog to one YYYY-MM period (--type loonstrook only).')
			->addOption('year', null, InputOption::VALUE_REQUIRED, 'The year to aggregate/render (--type jaaropgaaf only; required for that type).')
			->addOption('as-user', null, InputOption::VALUE_REQUIRED, 'The Nextcloud administrator uid the run renders as. A console process has no user, and docudesk\'s templates are readable only by a signed-in user.');

	}//end configure()

	/**
	 * @param InputInterface $input Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int 0 when every attempt ends generated/already-generated/skipped-no-docudesk, 1 when any ends failed/usage-error.
	 *
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-007
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-003
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$type = $this->trimmedOption($input, 'type');

		if ($type !== null && in_array($type, self::DOCUMENT_TYPES, true) === false) {
			$output->writeln('<error>Onbekend documenttype "' . $type . '".</error>');
			return 1;
		}

		// A console process has no user, and docudesk refuses its templates to
		// an anonymous reader: without a session every attempt fails. The
		// option stays optional so the command line REQ-HDD-007 names still runs.
		if ($input->getOption('as-user') !== null && $this->sessionResolver->refuses($input, $output) === true) {
			return 1;
		}

		$results = $this->service->generateBacklog(
			$type,
			$this->trimmedOption($input, 'employee'),
			$this->trimmedOption($input, 'period'),
			$this->trimmedOption($input, 'year')
		);

		$output->writeln('<info>Humaniq documentgeneratie</info>');

		if ($results === []) {
			$output->writeln('  geen contracten geselecteerd voor de backlog.');
			return 0;
		}

		return (new BacklogReport($output, self::FAILURE_STATUSES))->exitCode($results, self::describeAttempt(...));
	}//end execute()

	/**
	 * The report line for one generation attempt.
	 *
	 * @param array<string, mixed> $result The attempt.
	 * @param string               $status The attempt's status.
	 *
	 * @return string
	 */
	private static function describeAttempt(array $result, string $status): string {
		$contractBit = $result['contractId'] !== null ? (' / contract ' . $result['contractId']) : '';

		return sprintf(
			'  employee %s%s (%s): %s — %s',
			(string)$result['employeeId'],
			$contractBit,
			(string)$result['documentType'],
			$status,
			(string)$result['message']
		);

	}//end describeAttempt()

}//end class
