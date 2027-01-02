<?php

/**
 * HR Document Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Generates the standard Dutch HR documents (arbeidsovereenkomst,
 * aanbiedingsbrief, werkgeversverklaring, getuigschrift) plus, since
 * payslip-pdf-docudesk, the loonstrook (per-Payslip) and jaaropgaaf
 * (per-employee-year aggregate) PDFs, by invoking docudesk's template/rendering
 * engine same-instance and duck-typed (humaniq-docudesk-documents design.md D1).
 * humaniq holds no Twig, mPDF, template, or versioning machinery of its own: the
 * only artefact this service writes on the humaniq side is a `GeneratedDocument`
 * record logging the handoff -- which template, for whom, the outcome, and
 * where the file landed -- and, for jaaropgaaf, a `Jaaropgaaf` aggregate record
 * upserted from the employee's Payslips before rendering (payslip-pdf-docudesk
 * design.md D2/D4). Rendering itself happens inside docudesk's sandbox
 * (`OCA\DocuDesk\Service\DocumentService::generateDocument()`), resolved
 * exclusively by string FQCN through the DI container -- no compile-time
 * import, no composer/info.xml dependency on docudesk.
 *
 * Availability is duck-typed (ADR-046 philosophy, mirroring
 * `OCA\Humaniq\Service\PayrollGLPostService`): when docudesk is not installed, or
 * its services cannot be resolved, the attempt is recorded
 * `skipped-no-docudesk` and is retryable by a later `occ humaniq:documents:generate`
 * or the EmploymentContractDetail/PayslipDetail page action (design.md D5).
 * humaniq carries zero composer/info.xml dependency on docudesk.
 *
 * Template selection is config-first, discovery-second, and fails closed
 * (design.md D3): a configured docudesk template UUID always wins; otherwise
 * exactly one `namespace: "humaniq"` template whose `category` matches the
 * documentType is used -- zero or multiple matches record the attempt `failed`
 * with a diagnostic, and nothing renders (never guess between templates that
 * produce legal paper).
 *
 * Idempotency (design.md D6, widened by payslip-pdf-docudesk design.md D4):
 * at most one GeneratedDocument in `{pending, generated}` per idempotency key,
 * where the key is per documentType family -- the four letter types key on
 * (contractId, documentType), or (employeeId, documentType) when contractId is
 * null; loonstrook keys on (payslipId, documentType); jaaropgaaf keys on
 * (jaaropgaafId, documentType). An existing `generated` record is a no-op; a
 * stale `pending` record is superseded (marked `failed`) before a fresh
 * attempt starts. `failed`/`skipped-no-docudesk` never block a retry.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * hrmq#99 (consume-not-rebuild correction, hole #1): a generated loonstrook/
 * jaaropgaaf PDF is its own `GeneratedDocument` object and, once matched by
 * OpenRegister's PII index, is otherwise erase-eligible on its own -- even
 * when the Payslip it renders is correctly retention-locked. `generateLoonstrook()`/
 * `generateJaaropgaaf()` now check whether their SOURCE (the resolved
 * Payslip, or -- for jaaropgaaf -- any Payslip the aggregate covers) is
 * currently under active OpenRegister retention (`PayrollRetentionGuardService
 * ::isUnderActiveRetention()`) and, if so, place the SAME legal hold on the
 * newly created `GeneratedDocument` (`PayrollRetentionGuardService
 * ::inheritLegalHold()`) -- never a bespoke `retainedUntil` field on
 * `GeneratedDocument` (that was the original, since-revised
 * `document-dossier-avg` proposal's shape).
 *
 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md
 * @spec openspec/specs/payslip-pdf-docudesk/spec.md
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\Humaniq\Kernel\Contracts\HrDocumentServiceInterface;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\Humaniq\Support\FleetAppId;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Support\ResolvesObjectService;
use OCA\Humaniq\Support\NormalisesRows;
use Override;

/**
 * Renders standard HR documents via docudesk and stores the result.
 *
 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-002
 * @spec openspec/specs/absence-deadlines-and-signals/spec.md#REQ-ADS-002
 */
class HrDocumentService implements HrDocumentServiceInterface {

	use ConvertsRowsToArrays;
	use ResolvesObjectService;
	use NormalisesRows;

	/**
	 * The app id docudesk registers under (IAppManager::isInstalled probe).
	 *
	 * @var string
	 */
	private const DOCUMENT_APP = 'filinq';

	/**
	 * OpenRegister's file-storage service (read-only reuse, not docudesk).
	 *
	 * @var string
	 */
	private const OBJECT_FILE_SERVICE_FQCN = 'OCA\OpenRegister\Service\FileService';

	/**
	 * This app's own generation-log schema.
	 *
	 * @var string
	 */
	// `Hr`-prefixed because a schema slug is global per organisation and filinq
	// ships a `generatedDocument` too: `SchemaMapper::find()` matches
	// `LOWER(slug)`, so whichever row it reached first answered for both. The
	// two are different records — filinq's is the rendered document
	// (templateId, format, dataRefs), this one is the HR log of what was
	// rendered for whom (employeeId, contractId, payslipId, jaaropgaafId).
	private const GENERATED_DOCUMENT_SCHEMA = 'HrGeneratedDocument';

	/**
	 * @var string
	 */
	private const EMPLOYEE_SCHEMA = 'Employee';

	/**
	 * The statement totals an opening balance adds to, by the balance field
	 * that carries each (payroll-period-edge-cases D6).
	 *
	 * @var array<string, string>
	 */
	private const OPENING_BALANCE_TOTALS = [
		'totalGrossPay' => 'grossWage',
		'totalLoonheffing' => 'loonheffing',
		'totalZvwWithheld' => 'zvwWithheld',
		'totalPensionContribution' => 'pensionContribution',
		'totalVakantiegeldReserved' => 'vakantiegeldReserved',
	];

	/**
	 * @var string
	 */
	private const CONTRACT_SCHEMA = 'EmploymentContract';

	/**
	 * The Payslip schema -- a loonstrook's subject (payslip-pdf-docudesk).
	 *
	 * @var string
	 */
	private const PAYSLIP_SCHEMA = 'Payslip';

	/**
	 * The Jaaropgaaf totals, in the statement's field order.
	 *
	 * @var array<int, string>
	 */
	private const JAAROPGAAF_TOTALS = [
		'totalGrossPay',
		'totalLoonheffing',
		'totalNettoPay',
		'totalZvwWithheld',
		'totalPensionContribution',
		'totalVakantiegeldReserved',
	];

	/**
	 * The Jaaropgaaf totals that are a plain sum of one Payslip field.
	 *
	 * @var array<string, string>
	 */
	private const JAAROPGAAF_SUMMED_FIELDS = [
		'totalGrossPay'             => 'grossPay',
		'totalLoonheffing'          => 'loonheffing',
		'totalNettoPay'             => 'nettoPay',
		'totalPensionContribution'  => 'pensionContribution',
		'totalVakantiegeldReserved' => 'vakantiegeldReserved',
	];

	/**
	 * The Jaaropgaaf schema -- a jaaropgaaf's subject (payslip-pdf-docudesk).
	 *
	 * @var string
	 */
	private const JAAROPGAAF_SCHEMA = 'Jaaropgaaf';

	/**
	 * The documentType the occ backlog processes by default (design.md D7).
	 *
	 * @var string
	 */
	private const BACKLOG_DOCUMENT_TYPE = 'arbeidsovereenkomst';

	/**
	 * The loonstrook documentType (payslip-pdf-docudesk design.md D1).
	 *
	 * @var string
	 */
	private const LOONSTROOK_DOCUMENT_TYPE = 'loonstrook';

	/**
	 * The jaaropgaaf documentType (payslip-pdf-docudesk design.md D1).
	 *
	 * @var string
	 */
	private const JAAROPGAAF_DOCUMENT_TYPE = 'jaaropgaaf';

	/**
	 * GeneratedDocument statuses that count as "active" for the
	 * at-most-one-per-(contract|employee, documentType) invariant (design.md D6).
	 *
	 * @var string[]
	 */
	private const ACTIVE_STATUSES = ['pending', 'generated'];

	/**
	 * Document types that are never deduplicated: each confirmed request makes
	 * a new GeneratedDocument and earlier ones stay. An employer statement is
	 * dated and each application needs a fresh one
	 * (documents-employer-statement-from-the-contract D2).
	 *
	 * @var string[]
	 *
	 * @spec openspec/specs/humaniq-docudesk-documents/spec.md#REQ-HDD-012
	 */
	private const NEVER_DEDUPLICATED = ['werkgeversverklaring'];

	/**
	 * Max rows loaded per register scan.
	 *
	 * @var int
	 */
	private const LIMIT = 10000;

	/**
	 * @param ContainerInterface $container DI container for lazy ObjectService/docudesk/FileService resolution.
	 * @param IAppManager $appManager To duck-type-probe docudesk's presence.
	 * @param SettingsService $settingsService Register slug, template config, and employer block.
	 * @param PayrollRetentionGuardService $retentionGuard Reads a source's already-known retention ceiling and inherits a legal hold onto a generated PDF (hrmq#99 hole #1).
	 * @param LoggerInterface $logger Logger.
	 * @param DocudeskTemplates $docudesk docudesk service resolution, template selection and render options.
	 * @param UwvNotificationData $uwvData The 42-week notification's fields.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly SettingsService $settingsService,
		private readonly PayrollRetentionGuardService $retentionGuard,
		private readonly LoggerInterface $logger,
		private readonly DocudeskTemplates $docudesk,
		private readonly UwvNotificationData $uwvData = new UwvNotificationData(),
	) {

	}//end __construct()

	/**
	 * The occ backlog trigger (design.md D7, widened by payslip-pdf-docudesk
	 * design.md D5): with no options, every permanent written
	 * EmploymentContract is processed for `arbeidsovereenkomst`
	 * (already-documented contracts simply no-op via the idempotency
	 * pre-check). A non-default letter documentType has no backlog semantics
	 * and requires `$employeeId`. `loonstrook` has real backlog semantics --
	 * every Payslip lacking an active loonstrook document, optionally
	 * narrowed by `$period` and/or `$employeeId`. `jaaropgaaf` REQUIRES
	 * `$year` and processes every employee with at least one payslip in that
	 * year (or just `$employeeId`), aggregating then rendering per employee.
	 * Option misuse -- `$period` with any type but loonstrook, `$year` with
	 * any type but jaaropgaaf, `jaaropgaaf` without `$year`, or a non-backlog
	 * letter type without `$employeeId` -- returns a single `usage-error`
	 * outcome and generates nothing.
	 *
	 * @param string|null $documentType Restrict/switch the documentType, or null for the default backlog.
	 * @param string|null $employeeId Restrict to one Employee id.
	 * @param string|null $period Restrict the loonstrook backlog to one YYYY-MM period.
	 * @param string|null $year The year to aggregate/backlog for the jaaropgaaf documentType.
	 *
	 * @return array<int, array<string, mixed>> One outcome array per attempt.
	 *
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-007
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-003
	 */
	#[Override]
	public function generateBacklog(
		string|null $documentType = null,
		string|null $employeeId = null,
		string|null $period = null,
		string|null $year = null,
	): array {
		$type = self::trimmedOrNull($documentType) ?? self::BACKLOG_DOCUMENT_TYPE;
		$employeeId = self::trimmedOrNull($employeeId);
		$period = self::trimmedOrNull($period);
		$yearText = self::trimmedOrNull($year);
		$yearInt = $yearText !== null ? (int)$yearText : null;

		$usageError = self::backlogUsageError(type: $type, given: ['period' => $period, 'year' => $yearInt]);
		if ($usageError !== null) {
			return [$this->outcome(['documentType' => $type], ['status' => 'usage-error', 'message' => $usageError])];
		}

		return $this->backlogFor(type: $type, scope: ['employeeId' => $employeeId, 'period' => $period, 'year' => (int)$yearInt]);
	}//end generateBacklog()

	/**
	 * The backlog run of one document type.
	 *
	 * @param string               $type  The document type.
	 * @param array<string, mixed> $scope `employeeId` (restrict to one Employee id, or null), `period` (the loonstrook period, or null) and `year` (the jaaropgaaf year).
	 *
	 * @return array<int, array<string, mixed>> One outcome array per attempt.
	 */
	private function backlogFor(string $type, array $scope): array {
		return match ($type) {
			self::LOONSTROOK_DOCUMENT_TYPE => $this->loonstrookBacklog($scope['employeeId'], $scope['period']),
			self::JAAROPGAAF_DOCUMENT_TYPE => $this->jaaropgaafBacklog($scope['employeeId'], $scope['year']),
			self::BACKLOG_DOCUMENT_TYPE => $this->contractBacklog($scope['employeeId']),
			default => $this->singleDocument(type: $type, employeeId: $scope['employeeId']),
		};
	}//end backlogFor()

	/**
	 * One document of a type without backlog semantics, which needs an employee.
	 *
	 * @param string      $type       The document type.
	 * @param string|null $employeeId The Employee id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function singleDocument(string $type, ?string $employeeId): array {
		if ($employeeId === null) {
			return [
				$this->outcome(['documentType' => $type], ['status' => 'usage-error', 'message' => sprintf('Documenttype "%s" heeft geen backlog-semantiek en vereist --employee.', $type)]),
			];
		}

		return [$this->generate($employeeId, null, $type, null)];
	}//end singleDocument()

	/**
	 * The trimmed value, or null when it is null or blank.
	 *
	 * @param string|null $value The raw option value.
	 *
	 * @return string|null
	 */
	private static function trimmedOrNull(?string $value): ?string {
		if ($value === null || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end trimmedOrNull()

	/**
	 * The usage error a backlog option combination earns, or null when the
	 * options fit the document type: `--period` only with loonstrook,
	 * `--year` only with jaaropgaaf, and jaaropgaaf never without `--year`.
	 * The first rule broken wins, in that order.
	 *
	 * @param string                                   $type  The resolved document type.
	 * @param array{period: string|null, year: int|null} $given The trimmed period and the year options.
	 *
	 * @return string|null The message, or null.
	 */
	private static function backlogUsageError(string $type, array $given): ?string {
		$broken = array_keys(
			array_filter(
				[
					'--period is alleen geldig bij --type loonstrook.' => ($given['period'] !== null && $type !== self::LOONSTROOK_DOCUMENT_TYPE),
					'--year is alleen geldig bij --type jaaropgaaf.'    => ($given['year'] !== null && $type !== self::JAAROPGAAF_DOCUMENT_TYPE),
					'Documenttype "jaaropgaaf" vereist --year.'         => ($type === self::JAAROPGAAF_DOCUMENT_TYPE && $given['year'] === null),
				]
			)
		);

		return ($broken[0] ?? null);
	}//end backlogUsageError()

	/**
	 * The default arbeidsovereenkomst backlog: every eligible contract with
	 * an employee and an id, each through generate()'s own idempotency check.
	 *
	 * @param string|null $employeeId Restrict to one Employee id, or null for all.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function contractBacklog(?string $employeeId): array {
		$results = [];
		foreach ($this->eligibleBacklogContracts($employeeId) as $contract) {
			$contractEmployeeId = trim((string)($contract['employeeId'] ?? ''));
			$contractId = (string)($contract['id'] ?? $contract['@self']['id'] ?? '');
			if ($contractEmployeeId === '' || $contractId === '') {
				continue;
			}

			$results[] = $this->generate($contractEmployeeId, $contractId, self::BACKLOG_DOCUMENT_TYPE, null);
		}

		return $results;
	}//end contractBacklog()

	/**
	 * The loonstrook backlog (payslip-pdf-docudesk design.md D5): every
	 * Payslip lacking an active loonstrook document, optionally narrowed by
	 * employee and/or period. Does NOT pre-filter already-documented
	 * payslips -- `generateLoonstrook()`'s own idempotency pre-check turns
	 * those into a no-op outcome, so there is a single source of truth for
	 * "already generated".
	 *
	 * @param string|null $employeeId Restrict to one Employee id, or null for all.
	 * @param string|null $period Restrict to one YYYY-MM period, or null for all.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function loonstrookBacklog(string|null $employeeId, string|null $period): array {
		$results = [];
		foreach ($this->loadAll(self::PAYSLIP_SCHEMA) as $payslip) {
			$payslipId = (string)($payslip['id'] ?? $payslip['@self']['id'] ?? '');
			if ($payslipId !== '' && self::payslipMatches(payslip: $payslip, filter: [$employeeId, $period]) === true) {
				$results[] = $this->generateLoonstrook($payslipId, null);
			}
		}

		return $results;
	}//end loonstrookBacklog()

	/**
	 * Whether the payslip is of the employee and period asked for (null = any).
	 *
	 * @param array<string, mixed>               $payslip The payslip.
	 * @param array{0: string|null, 1: string|null} $filter  The employee id and the period.
	 *
	 * @return bool
	 */
	private static function payslipMatches(array $payslip, array $filter): bool {
		[$employeeId, $period] = $filter;
		return ($employeeId === null || trim((string)($payslip['employeeId'] ?? '')) === $employeeId)
			&& ($period === null || (string)($payslip['period'] ?? '') === $period);
	}//end payslipMatches()

	/**
	 * The jaaropgaaf backlog (payslip-pdf-docudesk design.md D5): every
	 * employee with at least one Payslip in `$year`, optionally narrowed to
	 * one employee -- per employee: aggregate (upsert) then render.
	 *
	 * @param string|null $employeeId Restrict to one Employee id, or null for all.
	 * @param int $year The year to aggregate/render.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function jaaropgaafBacklog(?string $employeeId, int $year): array {
		$employeeIds = $this->jaaropgaafEmployeeIds($year);
		if ($employeeId !== null) {
			$employeeIds = array_values(array_intersect($employeeIds, [$employeeId]));
		}

		$results = [];
		foreach ($employeeIds as $eachEmployeeId) {
			$results[] = $this->generateJaaropgaaf($eachEmployeeId, $year, null);
		}

		return $results;
	}//end jaaropgaafBacklog()

	/**
	 * Generate one document: idempotency pre-check, duck-typed availability
	 * probe, template selection (config-first/discovery-second/fail-closed),
	 * the docudesk render call, and storing the returned binary via
	 * OpenRegister's FileService -- recording the outcome on a
	 * `GeneratedDocument` at every step (design.md D2-D6).
	 *
	 * @param string $employeeId The Employee this document is for.
	 * @param string|null $contractId The EmploymentContract it evidences, or null for employee-level types.
	 * @param string $documentType One of arbeidsovereenkomst/aanbiedingsbrief/werkgeversverklaring/getuigschrift.
	 * @param string|null $userId The acting Nextcloud user id, or null for 'system' (occ context).
	 *
	 * @return array<string, mixed> Outcome: {employeeId, contractId, documentType, status, message, generatedDocumentId}.
	 *
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-002
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-003
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-004
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-005
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-006
	 */
	#[Override]
	public function generate(string $employeeId, ?string $contractId, string $documentType, ?string $userId = null): array {
		return $this->generateInternal(new HrDocumentRequest(subject: new HrDocumentSubject(employeeId: $employeeId, contractId: $contractId), documentType: $documentType, userId: $userId));
	}//end generate()

	/**
	 * Generate a `documentType: loonstrook` document for one Payslip
	 * (payslip-pdf-docudesk design.md D3/D6): resolves the Payslip, takes its
	 * `employeeId`, and renders with `dataRefs = [Employee, Payslip]`
	 * (`contractId` stays null); idempotency keys on (payslipId,
	 * documentType).
	 *
	 * @param string $payslipId The Payslip id.
	 * @param string|null $userId The acting Nextcloud user id, or null for 'system'.
	 *
	 * @return array<string, mixed> Outcome: {employeeId, contractId, documentType, status, message, generatedDocumentId}.
	 *
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-002
	 */
	#[Override]
	public function generateLoonstrook(string $payslipId, ?string $userId = null): array {
		$payslipId = trim($payslipId);
		if ($payslipId === '') {
			return $this->outcome(['documentType' => self::LOONSTROOK_DOCUMENT_TYPE], ['status' => 'failed', 'message' => 'Geen payslipId opgegeven; genereren is geweigerd.']);
		}

		$payslip = $this->findPayslip($payslipId);
		if ($payslip === null) {
			return $this->outcome(['documentType' => self::LOONSTROOK_DOCUMENT_TYPE], ['status' => 'failed', 'message' => 'Payslip niet gevonden: ' . $payslipId]);
		}

		$employeeId = trim((string)($payslip['employeeId'] ?? ''));
		if ($employeeId === '') {
			return $this->outcome(['documentType' => self::LOONSTROOK_DOCUMENT_TYPE], ['status' => 'failed', 'message' => 'Payslip heeft geen gekoppelde medewerker: ' . $payslipId]);
		}

		$outcome = $this->generateInternal(new HrDocumentRequest(subject: new HrDocumentSubject(employeeId: $employeeId, payslipId: $payslipId), documentType: self::LOONSTROOK_DOCUMENT_TYPE, userId: $userId));
		$this->inheritRetentionIfSourceHeld($outcome, self::PAYSLIP_SCHEMA, $payslipId, 'Payslip ' . $payslipId);

		return $outcome;
	}//end generateLoonstrook()

	/**
	 * The employees with at least one payslip in the year: the ones a year's
	 * annual statements cover (payroll-annual-statement-action D2).
	 *
	 * @param int $year The year.
	 *
	 * @return array<int, string> Employee ids, each once.
	 *
	 * @spec openspec/specs/payroll-annual-statement-action/spec.md#REQ-JAO-002
	 */
	#[Override]
	public function jaaropgaafEmployeeIds(int $year): array {
		$employeeIds = [];
		foreach ($this->loadAll(self::PAYSLIP_SCHEMA) as $payslip) {
			$payslipEmployeeId = trim((string)($payslip['employeeId'] ?? ''));
			if ($payslipEmployeeId === '' || str_starts_with((string)($payslip['period'] ?? ''), $year . '-') === false) {
				continue;
			}

			$employeeIds[$payslipEmployeeId] = true;
		}

		return array_map('strval', array_keys($employeeIds));
	}//end jaaropgaafEmployeeIds()

	/**
	 * Generate a `documentType: jaaropgaaf` document for one employee-year
	 * (payslip-pdf-docudesk design.md D3/D4/D6): first upserts the employee's
	 * `Jaaropgaaf` aggregate for `$year` (idempotent per employee+year), then
	 * renders with `dataRefs = [Employee, Jaaropgaaf]`; idempotency keys on
	 * (jaaropgaafId, documentType). Zero payslips in the year yields a
	 * `failed` outcome with no aggregate write.
	 *
	 * @param string $employeeId The Employee id.
	 * @param int $year The kalenderjaar to aggregate/render.
	 * @param string|null $userId The acting Nextcloud user id, or null for 'system'.
	 *
	 * @return array<string, mixed> Outcome: {employeeId, contractId, documentType, status, message, generatedDocumentId}.
	 *
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-003
	 */
	#[Override]
	public function generateJaaropgaaf(string $employeeId, int $year, ?string $userId = null): array {
		$employeeId = trim($employeeId);
		if ($employeeId === '') {
			return $this->outcome(['documentType' => self::JAAROPGAAF_DOCUMENT_TYPE], ['status' => 'failed', 'message' => 'Geen employeeId opgegeven; genereren is geweigerd.']);
		}

		$aggregate = $this->upsertJaaropgaaf($employeeId, $year);
		if ($aggregate === null) {
			return $this->outcome(['documentType' => self::JAAROPGAAF_DOCUMENT_TYPE, 'employeeId' => $employeeId], ['status' => 'failed', 'message' => sprintf('Geen payslips gevonden voor medewerker %s in %d; jaaropgaaf is niet aangemaakt.', $employeeId, $year)]);
		}

		$jaaropgaafId = (string)($aggregate['id'] ?? $aggregate['@self']['id'] ?? '');
		if ($jaaropgaafId === '') {
			return $this->outcome(['documentType' => self::JAAROPGAAF_DOCUMENT_TYPE, 'employeeId' => $employeeId], ['status' => 'failed', 'message' => 'De aangemaakte jaaropgaaf heeft geen id.']);
		}

		$outcome = $this->generateInternal(new HrDocumentRequest(subject: new HrDocumentSubject(employeeId: $employeeId, jaaropgaafId: $jaaropgaafId), documentType: self::JAAROPGAAF_DOCUMENT_TYPE, userId: $userId));
		$this->inheritRetentionIfAnyPayslipHeld($outcome, $employeeId, $year);

		return $outcome;
	}//end generateJaaropgaaf()

	/**
	 * Generate the 42-week notification to UWV for one sickness case
	 * (absence-deadlines-and-signals design.md D3): the case, the employee,
	 * the contract covering the first sick day and the administration are
	 * reduced to the notification's fields by UwvNotificationData and handed
	 * to the renderer as ad-hoc data; the document is filed as an
	 * HrGeneratedDocument linked to the case. A recovered case, or one whose
	 * notification is already done, is refused and nothing is created.
	 * Nothing is transmitted.
	 *
	 * @param string $caseId The SickLeaveCase id; the caller has resolved it under its own RBAC.
	 * @param string|null $userId The acting Nextcloud user id.
	 *
	 * @return array<string, mixed> The outcome.
	 *
	 * @spec openspec/specs/absence-deadlines-and-signals/spec.md#REQ-ADS-002
	 */
	#[Override]
	public function generateUwvNotification(string $caseId, string|null $userId = null): array {
		$type = UwvNotificationData::DOCUMENT_TYPE;
		$case = ($this->rowById('SickLeaveCase', $caseId) ?? []);
		$refusal = $this->uwvData->refusal($case);
		if ($refusal !== null) {
			return $this->outcome(['documentType' => $type, 'employeeId' => (string)($case['employeeId'] ?? '')], $refusal);
		}

		$employeeId = trim((string)$case['employeeId']);
		$contracts = array_values(array_filter($this->loadAll(self::CONTRACT_SCHEMA), static fn (array $row): bool => trim((string)($row['employeeId'] ?? '')) === $employeeId));
		$contract = $this->uwvData->coveringContract($contracts, (string)$case['firstSickDay']);
		$administration = $this->administrationOf(case: $case);
		$data = $this->uwvData->build($case, ($this->rowById(self::EMPLOYEE_SCHEMA, $employeeId) ?? []), $contract, $administration);
		$contractId = ($contract === null ? null : (string)($contract['id'] ?? ''));

		$subject = new HrDocumentSubject(employeeId: $employeeId, contractId: $contractId);
		return $this->generateInternal(new HrDocumentRequest(subject: $subject, documentType: $type, userId: $userId, extra: ['sickLeaveCaseId' => $caseId, 'adHocData' => ['uwvMelding' => $data]]));
	}//end generateUwvNotification()

	/**
	 * The administration a sick-leave case belongs to; the last match wins, empty when none.
	 *
	 * @param array<string, mixed> $case The SickLeaveCase.
	 *
	 * @return array<string, mixed>
	 */
	private function administrationOf(array $case): array {
		$administration = [];
		foreach ($this->loadAll('hrAdministration') as $row) {
			if ((string)($row['administrationId'] ?? '') === trim((string)($case['administrationId'] ?? ''))) {
				$administration = $row;
			}
		}

		return $administration;
	}//end administrationOf()

	/**
	 * The shared generation pipeline for every documentType (design.md
	 * D2-D6, payslip-pdf-docudesk design.md D3/D6): idempotency pre-check
	 * (keyed per documentType family), duck-typed availability probe,
	 * template selection (config-first/discovery-second/fail-closed), the
	 * docudesk render call, and storing the returned binary via
	 * OpenRegister's FileService -- recording the outcome on a
	 * `GeneratedDocument` at every step.
	 *
	 * @param HrDocumentRequest $request The document to generate.
	 *
	 * @return array<string, mixed> Outcome: {employeeId, contractId, documentType, status, message, generatedDocumentId}.
	 *
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-002
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-003
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-004
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-005
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md#REQ-HDD-006
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-002
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-003
	 * @spec openspec/specs/absence-deadlines-and-signals/spec.md#REQ-ADS-002
	 */
	private function generateInternal(HrDocumentRequest $request): array {
		$request = new HrDocumentRequest(subject: $request->subject->normalised(), documentType: $request->documentType, userId: $request->userId, extra: $request->extra);
		$result = $this->runGeneration($request);
		$subject = $request->subject;

		return $this->outcome(['documentType' => $request->documentType, 'employeeId' => $subject->employeeId, 'contractId' => $subject->contractId], $result);
	}//end generateInternal()

	/**
	 * The generation steps of one request, up to the first exit.
	 *
	 * @param HrDocumentRequest $request The normalised request.
	 *
	 * @return array{status: string, message: string, document: array<string, mixed>|null}
	 *
	 * @spec openspec/specs/humaniq-docudesk-documents/spec.md#REQ-HDD-012
	 */
	private function runGeneration(HrDocumentRequest $request): array {
		if ($request->subject->employeeId === '') {
			return ['status' => 'failed', 'message' => 'Geen employeeId opgegeven; genereren is geweigerd.', 'document' => null];
		}

		$existing = $this->reuseOrSupersede($request);
		if ($existing !== null) {
			return $existing;
		}

		if ($this->docudeskAvailable() === false) {
			return $this->skippedNoDocudesk($request);
		}

		$selected = $this->selectTemplate($request->documentType);
		if ($selected['error'] !== null) {
			return $this->noTemplate(request: $request, error: (string)$selected['error']);
		}

		$doc = $this->createGeneratedDocument(array_merge($request->documentFields(), ['templateRef' => $selected['templateId'], 'status' => 'pending']));

		return $this->renderAndStore($request, ['doc' => $doc, 'templateId' => $selected['templateId']]);
	}//end runGeneration()

	/**
	 * Record a failed attempt for a request no template could be selected for.
	 *
	 * @param HrDocumentRequest $request The normalised request.
	 * @param string            $error   Why no template was selected.
	 *
	 * @return array{status: string, message: string, document: array<string, mixed>|null}
	 */
	private function noTemplate(HrDocumentRequest $request, string $error): array {
		$doc = $this->createGeneratedDocument(array_merge($request->documentFields(), ['status' => 'failed', 'errorMessage' => $error]));

		return ['status' => 'failed', 'message' => $error, 'document' => $doc];
	}//end noTemplate()

	/**
	 * Reuse the already generated document of the request, or supersede a stale pending attempt.
	 *
	 * @param HrDocumentRequest $request The normalised request.
	 *
	 * @return array{status: string, message: string, document: array<string, mixed>|null}|null The already-generated outcome, or null to carry on with a fresh attempt.
	 *
	 * @spec openspec/specs/humaniq-docudesk-documents/spec.md#REQ-HDD-012
	 */
	private function reuseOrSupersede(HrDocumentRequest $request): array|null {
		if (in_array($request->documentType, self::NEVER_DEDUPLICATED, true) === true) {
			return null;
		}

		$active = $this->activeDocumentFor($request);
		if ($active === null) {
			return null;
		}

		if ((string)($active['status'] ?? '') === 'generated') {
			return ['status' => 'already-generated', 'message' => 'Er bestaat al een gegenereerd document; geen nieuwe poging nodig.', 'document' => $active];
		}

		// Stale pending -- supersede, then fall through to a fresh attempt (design.md D6).
		$this->saveGeneratedDocument(
			$active,
			['status' => 'failed', 'errorMessage' => 'Verlopen pending-poging vervangen door een nieuwe poging.']
		);

		return null;
	}//end reuseOrSupersede()

	/**
	 * Record the attempt as skipped because docudesk is not available.
	 *
	 * @param HrDocumentRequest $request The normalised request.
	 *
	 * @return array{status: string, message: string, document: array<string, mixed>|null}
	 *
	 * @spec openspec/specs/humaniq-docudesk-documents/spec.md#REQ-HDD-012
	 */
	private function skippedNoDocudesk(HrDocumentRequest $request): array {
		$doc = $this->createGeneratedDocument(
			array_merge(
				$request->documentFields(),
				[
					'status' => 'skipped-no-docudesk',
					'errorMessage' => 'Docudesk is niet geïnstalleerd of de renderer kon niet worden geladen; deze poging kan later opnieuw worden uitgevoerd.',
				]
			)
		);

		return ['status' => 'skipped-no-docudesk', 'message' => (string)$doc['errorMessage'], 'document' => $doc];
	}//end skippedNoDocudesk()

	/**
	 * Render a pending GeneratedDocument through docudesk and store the PDF on it.
	 *
	 * @param HrDocumentRequest $request The normalised request.
	 * @param array{doc: array<string, mixed>, templateId: mixed} $pending The pending GeneratedDocument and the selected template.
	 *
	 * @return array{status: string, message: string, document: array<string, mixed>|null}
	 */
	private function renderAndStore(HrDocumentRequest $request, array $pending): array {
		$doc = $pending['doc'];
		$rendered = $this->renderContent(request: $request, templateId: $pending['templateId']);
		if (isset($rendered['failure']) === true) {
			return $this->failGeneration($doc, $rendered['failure']);
		}

		return $this->storeRendered(request: $request, pending: ['doc' => $doc, 'content' => $rendered['content']]);
	}//end renderAndStore()

	/**
	 * Store the rendered binary on the GeneratedDocument and mark it generated.
	 *
	 * @param HrDocumentRequest                                  $request The normalised request.
	 * @param array{doc: array<string, mixed>, content: string} $pending The pending GeneratedDocument and the rendered content.
	 *
	 * @return array{status: string, message: string, document: array<string, mixed>|null}
	 */
	private function storeRendered(HrDocumentRequest $request, array $pending): array {
		['doc' => $doc, 'content' => $content] = $pending;
		$fileName = $this->fileName($request->documentType, $request->subject->employeeId);
		$docId = (string)($doc['id'] ?? $doc['@self']['id'] ?? '');

		try {
			$filePath = $this->storeFile($docId, $fileName, $content);
		} catch (\Throwable $e) {
			return $this->failGeneration($doc, 'Opslaan van het gegenereerde bestand is mislukt: ' . $e->getMessage());
		}

		return $this->markGenerated($doc, $filePath);
	}//end storeRendered()

	/**
	 * Render the request's document through docudesk.
	 *
	 * @param HrDocumentRequest $request    The normalised request.
	 * @param mixed             $templateId The selected template.
	 *
	 * @return array{content?: string, failure?: string} The content, or why there is none.
	 */
	private function renderContent(HrDocumentRequest $request, mixed $templateId): array {
		$options = $this->buildOptions($request->documentType, $request->userId);
		$options['adHocData'] = array_merge($options['adHocData'], ($request->extra['adHocData'] ?? []));

		try {
			$rendered = $this->documentService()->generateDocument($templateId, $this->buildDataRefs($request->subject), $options);
		} catch (\Throwable $e) {
			return ['failure' => 'Genereren via docudesk is mislukt: ' . $e->getMessage()];
		}

		$content = (string)($rendered['content'] ?? '');

		return ($content === '' ? ['failure' => 'Docudesk leverde geen documentinhoud terug.'] : ['content' => $content]);
	}//end renderContent()

	/**
	 * Mark a GeneratedDocument as generated with its stored file path.
	 *
	 * @param array<string, mixed> $doc      The GeneratedDocument.
	 * @param string               $filePath The stored file path.
	 *
	 * @return array{status: string, message: string, document: array<string, mixed>|null}
	 */
	private function markGenerated(array $doc, string $filePath): array {
		$doc = $this->saveGeneratedDocument(
			$doc,
			[
				'status' => 'generated',
				'filePath' => $filePath,
				'generatedAt' => gmdate('Y-m-d\TH:i:s\Z'),
				'errorMessage' => null,
			]
		);

		return ['status' => 'generated', 'message' => 'Document gegenereerd en opgeslagen.', 'document' => $doc];
	}//end markGenerated()

	/**
	 * Attach the rendered content to the document and return its path.
	 *
	 * @param string $docId The document object id.
	 * @param string $fileName The file name to store under.
	 * @param string $content The rendered content.
	 *
	 * @return string The stored file's path, or the file name when it has none.
	 */
	private function storeFile(string $docId, string $fileName, string $content): string {
		$file = $this->fileService()->addFile(
			target: new FileTarget(object: $docId),
			upload: new FileUpload(fileName: $fileName, content: $content, share: false)
		);

		return (is_object($file) === true && method_exists($file, 'getPath') === true) ? (string)$file->getPath() : $fileName;
	}//end storeFile()

	/**
	 * Record a failed attempt on its GeneratedDocument.
	 *
	 * @param array<string, mixed> $doc The GeneratedDocument.
	 * @param string $message The error message.
	 *
	 * @return array{status: string, message: string, document: array<string, mixed>|null}
	 */
	private function failGeneration(array $doc, string $message): array {
		$doc = $this->saveGeneratedDocument($doc, ['status' => 'failed', 'errorMessage' => $message]);
		return ['status' => 'failed', 'message' => (string)$doc['errorMessage'], 'document' => $doc];
	}//end failGeneration()

	/**
	 * The permanent, written EmploymentContracts eligible for the default
	 * backlog (design.md D7), optionally restricted to one employee. Does NOT
	 * pre-filter already-documented contracts -- `generate()`'s own
	 * idempotency pre-check turns those into a no-op outcome, so there is a
	 * single source of truth for "already generated".
	 *
	 * @param string|null $employeeId Restrict to one Employee id, or null for all.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function eligibleBacklogContracts(string|null $employeeId): array {
		$out = [];
		foreach ($this->loadAll(self::CONTRACT_SCHEMA) as $contract) {
			if (self::isBacklogContract(contract: $contract, employeeId: $employeeId) === true) {
				$out[] = $contract;
			}
		}

		return $out;
	}//end eligibleBacklogContracts()

	/**
	 * Whether a contract is a permanent, written contract, of the employee
	 * when one is given.
	 *
	 * @param array<string, mixed> $contract   The EmploymentContract.
	 * @param string|null          $employeeId Restrict to one Employee id, or null for all.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md
	 */
	private static function isBacklogContract(array $contract, string|null $employeeId): bool {
		if ((string)($contract['type'] ?? '') !== 'permanent' || ($contract['writtenContract'] ?? false) !== true) {
			return false;
		}

		return $employeeId === null || trim((string)($contract['employeeId'] ?? '')) === $employeeId;
	}//end isBacklogContract()

	/**
	 * Resolve one Payslip by id (payslip-pdf-docudesk).
	 *
	 * @param string $payslipId The Payslip id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findPayslip(string $payslipId): ?array {
		return $this->rowById(self::PAYSLIP_SCHEMA, $payslipId);
	}//end findPayslip()

	/**
	 * One row of a schema by id, as a plain array, or null.
	 *
	 * @param string $schema The schema.
	 * @param string $id The object id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function rowById(string $schema, string $id): ?array {
		foreach ($this->loadAll($schema) as $row) {
			if ((string)($row['id'] ?? $row['@self']['id'] ?? '') === $id) {
				return $row;
			}
		}

		return null;
	}//end rowById()

	/**
	 * hrmq#99 hole #1: when the single named source object (a Payslip) is
	 * currently under active OpenRegister retention, inherit the SAME legal
	 * hold onto the just-created `GeneratedDocument` -- never a bespoke
	 * `retainedUntil` field on the document itself. A no-op when generation
	 * did not produce a `generatedDocumentId` (failed/skipped outcome) or the
	 * source cannot be resolved.
	 *
	 * @param array<string, mixed> $outcome The outcome `generateInternal()` returned.
	 * @param string $sourceSchema The source object's schema (e.g. `Payslip`).
	 * @param string $sourceId The source object's id.
	 * @param string $sourceDescription A short, non-PII description of the source for the hold reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
	 */
	private function inheritRetentionIfSourceHeld(array $outcome, string $sourceSchema, string $sourceId, string $sourceDescription): void {
		$docId = (string)($outcome['generatedDocumentId'] ?? '');
		if ($docId === '') {
			return;
		}

		$sourceEntity = $this->findEntity($sourceSchema, $sourceId);
		if ($sourceEntity === null || $this->retentionGuard->isUnderActiveRetention($sourceEntity) === false) {
			return;
		}

		$docEntity = $this->findEntity(self::GENERATED_DOCUMENT_SCHEMA, $docId);
		if ($docEntity === null) {
			return;
		}

		$this->retentionGuard->inheritLegalHold($docEntity, self::GENERATED_DOCUMENT_SCHEMA, $sourceDescription);

	}//end inheritRetentionIfSourceHeld()

	/**
	 * hrmq#99 hole #1, jaaropgaaf variant: a jaaropgaaf aggregates every
	 * Payslip in one (employeeId, year) window, so its `GeneratedDocument`
	 * inherits a legal hold when ANY of those Payslips is currently under
	 * active OpenRegister retention.
	 *
	 * @param array<string, mixed> $outcome The outcome `generateInternal()` returned.
	 * @param string $employeeId The Employee id.
	 * @param int $year The kalenderjaar aggregated.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
	 */
	private function inheritRetentionIfAnyPayslipHeld(array $outcome, string $employeeId, int $year): void {
		$docId = (string)($outcome['generatedDocumentId'] ?? '');
		if ($docId === '') {
			return;
		}

		$heldPayslipId = $this->findHeldPayslipIdForYear($employeeId, $year);
		if ($heldPayslipId === null) {
			return;
		}

		$docEntity = $this->findEntity(self::GENERATED_DOCUMENT_SCHEMA, $docId);
		if ($docEntity === null) {
			return;
		}

		$this->retentionGuard->inheritLegalHold(
			$docEntity,
			self::GENERATED_DOCUMENT_SCHEMA,
			'Payslip ' . $heldPayslipId . ' (jaaropgaaf ' . $year . ')'
		);

	}//end inheritRetentionIfAnyPayslipHeld()

	/**
	 * The id of the first Payslip in one (employeeId, year) window that is
	 * currently under active OpenRegister retention, or null when none is.
	 * Extracted from `inheritRetentionIfAnyPayslipHeld()` to keep that
	 * method's own complexity small.
	 *
	 * @param string $employeeId The Employee id.
	 * @param int $year The kalenderjaar aggregated.
	 *
	 * @return string|null
	 */
	private function findHeldPayslipIdForYear(string $employeeId, int $year): string|null {
		foreach ($this->loadAll(self::PAYSLIP_SCHEMA) as $payslip) {
			$payslipId = $this->payslipIdIfInScope($payslip, $employeeId, $year);
			if ($payslipId === null) {
				continue;
			}

			$entity = $this->findEntity(self::PAYSLIP_SCHEMA, $payslipId);
			if ($entity !== null && $this->retentionGuard->isUnderActiveRetention($entity) === true) {
				return $payslipId;
			}
		}

		return null;
	}//end findHeldPayslipIdForYear()

	/**
	 * The Payslip's id when it belongs to `$employeeId` and falls within
	 * `$year`, or null otherwise.
	 *
	 * @param array<string, mixed> $payslip The Payslip row.
	 * @param string $employeeId The Employee id.
	 * @param int $year The kalenderjaar.
	 *
	 * @return string|null
	 */
	private function payslipIdIfInScope(array $payslip, string $employeeId, int $year): ?string {
		if (trim((string)($payslip['employeeId'] ?? '')) !== $employeeId) {
			return null;
		}

		if (str_starts_with((string)($payslip['period'] ?? ''), $year . '-') === false) {
			return null;
		}

		$payslipId = (string)($payslip['id'] ?? $payslip['@self']['id'] ?? '');
		return ($payslipId === '') ? null : $payslipId;
	}//end payslipIdIfInScope()

	/**
	 * Resolve one object as a real OpenRegister entity (not the array shape
	 * `loadAll()`/`toArray()` return) -- needed so `PayrollRetentionGuardService`
	 * can read/write `retention` directly. Internal-service resolve (`_rbac:
	 * false`, `_multitenancy: false`), matching this service's other
	 * internal reads/writes.
	 *
	 * @param string $schema The schema name.
	 * @param string $id The object id.
	 *
	 * @return mixed The resolved ObjectEntity, or null when it cannot be loaded.
	 */
	private function findEntity(string $schema, string $id): mixed {
		try {
			return $this->objectService()->find(
				id: $id,
				options: new ObjectFindOptions(register: $this->register(), schema: $schema),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->debug('HrDocumentService: kon ' . $schema . ' ' . $id . ' niet opnieuw ophalen als entity: ' . $e->getMessage());
			return null;
		}

	}//end findEntity()

	/**
	 * Resolve the existing Jaaropgaaf for one (employeeId, year) key, if any
	 * (payslip-pdf-docudesk design.md D4 -- the upsert-per-employee-year key).
	 *
	 * @param string $employeeId The Employee id.
	 * @param int $year The kalenderjaar.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findJaaropgaaf(string $employeeId, int $year): ?array {
		foreach ($this->loadAll(self::JAAROPGAAF_SCHEMA) as $jaaropgaaf) {
			if (trim((string)($jaaropgaaf['employeeId'] ?? '')) === $employeeId && (int)($jaaropgaaf['year'] ?? 0) === $year) {
				return $jaaropgaaf;
			}
		}

		return null;
	}//end findJaaropgaaf()

	/**
	 * Aggregate one employee's Payslips for `$year` into their `Jaaropgaaf`
	 * (payslip-pdf-docudesk design.md D2/D4): sums only the fields honestly
	 * derivable from Payslip (`totalZvwWithheld` filtered to
	 * `zvwMode === 'inhouding'` only -- the employer levy is never a
	 * werknemersaandeel); `verrekendeArbeidskorting` stays null (no payroll
	 * engine computes it yet -- never fabricated). Upserts the EXISTING
	 * (employeeId, year) object when one exists, never duplicating. Returns
	 * null (no write) when the employee has zero payslips in the year.
	 *
	 * @param string $employeeId The Employee id.
	 * @param int $year The kalenderjaar to aggregate.
	 *
	 * @return array<string, mixed>|null The upserted Jaaropgaaf, or null when there is nothing to aggregate.
	 *
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-001
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-003
	 */
	private function upsertJaaropgaaf(string $employeeId, int $year): ?array {
		// payroll-period-edge-cases D6: the year-to-date figures a previous
		// package paid before humaniq took over count towards the statement.
		$fields = $this->withOpeningBalance(
			fields: $this->jaaropgaafFields(employeeId: $employeeId, year: $year),
			opening: $this->openingBalanceOf(employeeId: $employeeId, year: $year)
		);
		if ($fields['payPeriodCount'] === 0) {
			return null;
		}

		$existing = $this->findJaaropgaaf($employeeId, $year);
		if ($existing !== null) {
			return $this->saveJaaropgaaf($existing, $fields);
		}

		return $this->createJaaropgaaf($fields);
	}//end upsertJaaropgaaf()

	/**
	 * The statement fields from humaniq's own payslips of one employee and year.
	 *
	 * @param string $employeeId The Employee id.
	 * @param int    $year       The calendar year.
	 *
	 * @return array<string, mixed>
	 */
	private function jaaropgaafFields(string $employeeId, int $year): array {
		$payslips = $this->payslipsOf(employeeId: $employeeId, year: $year);
		return array_merge(
			['employeeId' => $employeeId, 'year' => $year],
			$this->jaaropgaafTotals($payslips),
			[
				'payPeriodCount' => count($payslips),
				// Never fabricated (design.md D2): no Payslip field carries
				// arbeidskorting today, so this stays null on every aggregation.
				'verrekendeArbeidskorting' => null,
				'loonheffingennummer' => $this->settingsService->getDocumentsEmployerLoonheffingennummer(),
				'aggregatedAt' => gmdate('Y-m-d\TH:i:s\Z'),
			]
		);
	}//end jaaropgaafFields()

	/**
	 * The payslips of one employee whose period falls in the year.
	 *
	 * @param string $employeeId The Employee id.
	 * @param int    $year       The calendar year.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function payslipsOf(string $employeeId, int $year): array {
		$payslips = [];
		foreach ($this->loadAll(self::PAYSLIP_SCHEMA) as $payslip) {
			if (trim((string)($payslip['employeeId'] ?? '')) === $employeeId
				&& str_starts_with((string)($payslip['period'] ?? ''), $year . '-') === true
			) {
				$payslips[] = $payslip;
			}
		}

		return $payslips;
	}//end payslipsOf()

	/**
	 * The summed statement totals over the payslips.
	 *
	 * @param array<int, array<string, mixed>> $payslips The payslips of the year.
	 *
	 * @return array<string, float>
	 */
	private function jaaropgaafTotals(array $payslips): array {
		$totals = array_fill_keys(self::JAAROPGAAF_TOTALS, 0.0);
		foreach ($payslips as $payslip) {
			foreach (self::JAAROPGAAF_SUMMED_FIELDS as $total => $field) {
				$totals[$total] += (float)($payslip[$field] ?? 0);
			}

			$totals['totalZvwWithheld'] += $this->zvwWithheldOf($payslip);
		}

		return $totals;
	}//end jaaropgaafTotals()

	/**
	 * The Zvw a payslip withheld: only under the `inhouding` mode.
	 *
	 * @param array<string, mixed> $payslip The payslip.
	 *
	 * @return float
	 */
	private function zvwWithheldOf(array $payslip): float {
		if ((string)($payslip['zvwMode'] ?? '') !== 'inhouding') {
			return 0.0;
		}

		return (float)($payslip['zvw'] ?? 0);
	}//end zvwWithheldOf()

	/**
	 * Add an imported opening balance to the statement's totals, and mark the
	 * statement as including it.
	 *
	 * @param array<string, mixed>      $fields  The statement fields from humaniq's own payslips.
	 * @param array<string, mixed>|null $opening The opening balance, null when none was imported.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-003
	 */
	private function withOpeningBalance(array $fields, ?array $opening): array {
		if ($opening === null) {
			return $fields;
		}

		foreach (self::OPENING_BALANCE_TOTALS as $field => $source) {
			$fields[$field] += (float)($opening[$source] ?? 0);
		}

		$fields['payPeriodCount'] += (int)($opening['payPeriodCount'] ?? 0);
		$fields['includesOpeningBalance'] = true;
		$fields['openingBalanceSource'] = (string)($opening['source'] ?? '');

		return $fields;
	}//end withOpeningBalance()

	/**
	 * The employee's opening balance for the year, if one was imported.
	 *
	 * @param string $employeeId The Employee id.
	 * @param int    $year       The kalenderjaar.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-003
	 */
	private function openingBalanceOf(string $employeeId, int $year): ?array {
		foreach ($this->loadAll('PayrollOpeningBalance') as $balance) {
			if (trim((string)($balance['employeeId'] ?? '')) === $employeeId && (int)($balance['year'] ?? 0) === $year) {
				return $balance;
			}
		}

		return null;
	}//end openingBalanceOf()

	/**
	 * The active (pending/generated) GeneratedDocument for one idempotency
	 * key, if any -- the at-most-one-active invariant (design.md D6, widened
	 * by payslip-pdf-docudesk design.md D4): the four letter types key on
	 * (contractId|employeeId, documentType); loonstrook keys on (payslipId,
	 * documentType); jaaropgaaf keys on (jaaropgaafId, documentType).
	 *
	 * @param HrDocumentRequest $request The request; its sickness case (the 42-week notification's key) wins over its subject.
	 *
	 * @return array<string, mixed>|null
	 */
	private function activeDocumentFor(HrDocumentRequest $request): array|null {
		$sickLeaveCaseId = $request->sickLeaveCaseId();
		foreach ($this->loadAll(self::GENERATED_DOCUMENT_SCHEMA) as $row) {
			if ($this->isActiveDocumentFor(row: $row, request: $request, sickLeaveCaseId: $sickLeaveCaseId) === true) {
				return $row;
			}
		}

		return null;
	}//end activeDocumentFor()

	/**
	 * Whether a GeneratedDocument row is an active document of the request's
	 * type for its key (the sickness case when given, else the subject).
	 *
	 * @param array<string, mixed> $row             The GeneratedDocument.
	 * @param HrDocumentRequest    $request         The request.
	 * @param string|null          $sickLeaveCaseId The request's sickness case, null when none.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md
	 */
	private function isActiveDocumentFor(array $row, HrDocumentRequest $request, string|null $sickLeaveCaseId): bool {
		if ((string)($row['documentType'] ?? '') !== $request->documentType) {
			return false;
		}

		$matches = ($sickLeaveCaseId !== null)
			? trim((string)($row['sickLeaveCaseId'] ?? '')) === $sickLeaveCaseId
			: $this->rowMatchesKey($row, $request->subject);

		return $matches === true && in_array((string)($row['status'] ?? ''), self::ACTIVE_STATUSES, true) === true;
	}//end isActiveDocumentFor()

	/**
	 * Whether one GeneratedDocument row carries the idempotency key we are
	 * looking for (design.md D6).
	 *
	 * Extracted from {@see self::activeDocumentFor()}: the key precedence
	 * (payslip, then jaaropgaaf, then contract, then bare employee) reads as a
	 * sequence of guards instead of nested if/else branches.
	 *
	 * @param array<string, mixed> $row The GeneratedDocument row.
	 * @param HrDocumentSubject $subject The document's subject.
	 *
	 * @return bool
	 */
	private function rowMatchesKey(array $row, HrDocumentSubject $subject): bool {
		if ($subject->payslipId !== null) {
			return trim((string)($row['payslipId'] ?? '')) === $subject->payslipId;
		}

		if ($subject->jaaropgaafId !== null) {
			return trim((string)($row['jaaropgaafId'] ?? '')) === $subject->jaaropgaafId;
		}

		$rowContractId = trim((string)($row['contractId'] ?? ''));
		if ($subject->contractId !== null) {
			return $rowContractId === $subject->contractId;
		}

		return $rowContractId === '' && trim((string)($row['employeeId'] ?? '')) === $subject->employeeId;
	}//end rowMatchesKey()

	/**
	 * Duck-typed docudesk availability probe (design.md D5): docudesk must be
	 * installed AND both service FQCNs must resolve from the container.
	 *
	 * @return bool
	 */
	private function docudeskAvailable(): bool {
		if (FleetAppId::isInstalled($this->appManager, self::DOCUMENT_APP) === false) {
			return false;
		}

		return $this->docudesk->available();
	}//end docudeskAvailable()

	/**
	 * Template selection, shared with `OfferLetterService` (design.md D3).
	 *
	 * @param string $documentType The document type.
	 *
	 * @return array{templateId: string|null, error: string|null}
	 */
	private function selectTemplate(string $documentType): array {
		return $this->docudesk->selectTemplate($documentType);
	}//end selectTemplate()

	/**
	 * The `options` payload for the docudesk render call (design.md D2).
	 *
	 * @param string $documentType The document type.
	 * @param string|null $userId The acting user id, or null for 'system'.
	 *
	 * @return array<string, mixed>
	 */
	private function buildOptions(string $documentType, ?string $userId): array {
		return $this->docudesk->renderOptions($documentType, $userId);
	}//end buildOptions()

	/**
	 * @return mixed docudesk's DocumentService, resolved by string FQCN only (design.md D2).
	 */
	private function documentService(): mixed {
		return $this->docudesk->documentService();
	}//end documentService()

	/**
	 * The `dataRefs` payload for the docudesk render call (design.md D2,
	 * payslip-pdf-docudesk design.md D3): exactly the humaniq Employee plus one
	 * subject ref -- EmploymentContract for the four letter types, Payslip
	 * for loonstrook, Jaaropgaaf for jaaropgaaf (at most one of the three is
	 * ever set) -- docudesk re-resolves the objects itself via OpenRegister,
	 * so no object field values are copied here.
	 *
	 * @param HrDocumentSubject $subject The document's subject.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function buildDataRefs(HrDocumentSubject $subject): array {
		$refs = [
			['register' => $this->register(), 'schema' => self::EMPLOYEE_SCHEMA, 'id' => $subject->employeeId],
		];

		if ($subject->contractId !== null) {
			$refs[] = ['register' => $this->register(), 'schema' => self::CONTRACT_SCHEMA, 'id' => $subject->contractId];
		}

		if ($subject->payslipId !== null) {
			$refs[] = ['register' => $this->register(), 'schema' => self::PAYSLIP_SCHEMA, 'id' => $subject->payslipId];
		}

		if ($subject->jaaropgaafId !== null) {
			$refs[] = ['register' => $this->register(), 'schema' => self::JAAROPGAAF_SCHEMA, 'id' => $subject->jaaropgaafId];
		}

		return $refs;
	}//end buildDataRefs()

	/**
	 * The stored PDF's file name (design.md D4): `{documentType}-{employeeNumber}-{YYYY-MM-DD}.pdf`.
	 *
	 * @param string $documentType The document type.
	 * @param string $employeeId The Employee id (resolved to its employeeNumber).
	 *
	 * @return string
	 */
	private function fileName(string $documentType, string $employeeId): string {
		return sprintf('%s-%s-%s.pdf', $documentType, $this->employeeNumber($employeeId), gmdate('Y-m-d'));
	}//end fileName()

	/**
	 * The employeeNumber for an Employee id, falling back to the id itself
	 * when the Employee cannot be resolved (defensive -- filename readability
	 * only, never a hard failure).
	 *
	 * @param string $employeeId The Employee id.
	 *
	 * @return string
	 */
	private function employeeNumber(string $employeeId): string {
		foreach ($this->loadAll(self::EMPLOYEE_SCHEMA) as $employee) {
			$id = (string)($employee['id'] ?? $employee['@self']['id'] ?? '');
			if ($id === $employeeId) {
				$number = trim((string)($employee['employeeNumber'] ?? ''));
				return $number === '' ? $employeeId : $number;
			}
		}

		return $employeeId;
	}//end employeeNumber()

	/**
	 * Create a new GeneratedDocument.
	 *
	 * @param array<string, mixed> $fields The object fields.
	 *
	 * @return array<string, mixed> The created object, normalised to an array.
	 */
	private function createGeneratedDocument(array $fields): array {
		$created = $this->objectService()->saveObject(
			object: $fields,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register(), schema: self::GENERATED_DOCUMENT_SCHEMA)),
			_rbac: false,
			_multitenancy: false
		);

		return $this->toArray($created);
	}//end createGeneratedDocument()

	/**
	 * Update an existing GeneratedDocument by merging $fields onto it.
	 *
	 * @param array<string, mixed> $existing The current GeneratedDocument.
	 * @param array<string, mixed> $fields The fields to overwrite.
	 *
	 * @return array<string, mixed> The saved object, normalised to an array.
	 */
	private function saveGeneratedDocument(array $existing, array $fields): array {
		$id = (string)($existing['id'] ?? $existing['@self']['id'] ?? '');

		$payload = array_merge($existing, $fields);
		unset($payload['@self']);

		$saved = $this->objectService()->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $this->register(), schema: self::GENERATED_DOCUMENT_SCHEMA),
				uuid: $id === '' ? null : $id
			),
			_rbac: false,
			_multitenancy: false
		);

		return $this->toArray($saved);
	}//end saveGeneratedDocument()

	/**
	 * Create a new Jaaropgaaf (payslip-pdf-docudesk).
	 *
	 * @param array<string, mixed> $fields The object fields.
	 *
	 * @return array<string, mixed> The created object, normalised to an array.
	 */
	private function createJaaropgaaf(array $fields): array {
		$created = $this->objectService()->saveObject(
			object: $fields,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register(), schema: self::JAAROPGAAF_SCHEMA)),
			_rbac: false,
			_multitenancy: false
		);

		return $this->toArray($created);
	}//end createJaaropgaaf()

	/**
	 * Update an existing Jaaropgaaf by merging $fields onto it -- the
	 * upsert-per-(employeeId, year) invariant (payslip-pdf-docudesk design.md D4).
	 *
	 * @param array<string, mixed> $existing The current Jaaropgaaf.
	 * @param array<string, mixed> $fields The fields to overwrite.
	 *
	 * @return array<string, mixed> The saved object, normalised to an array.
	 */
	private function saveJaaropgaaf(array $existing, array $fields): array {
		$id = (string)($existing['id'] ?? $existing['@self']['id'] ?? '');

		$payload = array_merge($existing, $fields);
		unset($payload['@self']);

		$saved = $this->objectService()->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $this->register(), schema: self::JAAROPGAAF_SCHEMA),
				uuid: $id === '' ? null : $id
			),
			_rbac: false,
			_multitenancy: false
		);

		return $this->toArray($saved);
	}//end saveJaaropgaaf()

	/**
	 * Build one outcome row.
	 *
	 * @param array<string, mixed> $about  The `documentType`, and the `employeeId` ('' when none) and `contractId` (null when none) it concerns.
	 * @param array<string, mixed> $result The `status`, `message` and, when one was saved, the `document`.
	 *
	 * @return array<string, mixed>
	 */
	private function outcome(array $about, array $result): array {
		return [
			'employeeId' => (string)($about['employeeId'] ?? ''),
			'contractId' => ($about['contractId'] ?? null),
			'documentType' => (string)$about['documentType'],
			'status' => (string)$result['status'],
			'message' => (string)$result['message'],
			'generatedDocumentId' => $this->generatedDocumentId($result),
		];

	}//end outcome()

	/**
	 * The id of the generated document in a result, or null when there is none.
	 *
	 * @param array<string, mixed> $result The generation result.
	 *
	 * @return string|null
	 */
	private function generatedDocumentId(array $result): ?string {
		$document = ($result['document'] ?? null);
		if ($document === null) {
			return null;
		}

		$documentId = (string)($document['id'] ?? $document['@self']['id'] ?? '');
		return ($documentId === '' ? null : $documentId);

	}//end generatedDocumentId()

	/**
	 * Load all objects of a schema (capped), as plain arrays.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function loadAll(string $schema): array {
		try {
			$rows = $this->objectService()->setRegister($this->register())->setSchema($schema)->findAll(['limit' => self::LIMIT]);
		} catch (\Throwable $e) {
			$this->logger->warning('HrDocumentService: kon ' . $schema . ' niet laden: ' . $e->getMessage());
			return [];
		}

		return $this->normaliseRows($rows);
	}//end loadAll()

	/**
	 * @return mixed The OpenRegister FileService (read-only reuse -- never docudesk).
	 */
	private function fileService(): mixed {
		return $this->container->get(self::OBJECT_FILE_SERVICE_FQCN);
	}//end fileService()

	/**
	 * @return string The configured humaniq register slug.
	 */
	private function register(): string {
		return $this->settingsService->getRegisterSlug();
	}//end register()
}//end class
