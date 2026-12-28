<?php

/**
 * AVG Data-Subject-Rights Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Thin humaniq orchestration layer over OpenRegister's RBAC/tenant-scoped
 * `OCA\OpenRegister\Service\Gdpr\DataSubjectRequestService` (hrmq#99 --
 * consume-not-rebuild correction, superseding the original avg-dsr design):
 * maps a `DsrRequest.employeeId` to the subject value the guarded service
 * expects (`Employee.bsn`, resolved transiently, in memory, at call time,
 * never persisted or logged), renders `findSubjectData()` once for both
 * inzage/portabiliteit, and drives erasure (Art 17) directly through the
 * guarded service's own `erase()` -- which REFUSES a legal-hold or
 * immutable-archival-status object on its own, from OpenRegister's real
 * retention/legal-hold machinery (`RetentionService`), not a bespoke
 * per-object exclusion loop humaniq maintained itself.
 *
 * hrmq#99 background: the previous design duplicated OpenRegister's
 * retention/legal-hold machinery with its own `AvgDsrRetentionClassifier`
 * (a `retainedUntil`/`identityDocumentRetainedUntil` field plus a
 * hand-rolled AWR art. 52 lid 4 "period year + 7" derivation) and called the
 * *privileged, unguarded* `OCA\OpenRegister\Service\DsarService` directly,
 * structurally excluding retained objects itself before ever calling
 * `eraseObjectsForSubject()`/`rectifyObjectForSubject()`. That left two real
 * AVG retention holes (a generated payslip/jaaropgaaf PDF carried no
 * retention signal of its own, and nothing flagged a record still present
 * past its own retention ceiling -- see `PayrollRetentionGuardService` and
 * `NlDossierRetentionChecks`). This class now consumes the guarded,
 * RBAC-scoped `DataSubjectRequestService::erase()` instead: retention state
 * lives on the OBJECT (legal hold / archival status), maintained proactively
 * by `PayrollRetentionGuardService`, not recomputed ad hoc on every DSAR
 * call. `DataSubjectRequestService`'s guard does not itself gate on
 * `retention.archiefactiedatum` (openregister#475) -- only on an active
 * legal hold or an immutable archival status -- which is exactly why
 * `PayrollRetentionGuardService` translates a still-open statutory retention
 * window into a real legal hold rather than leaving it as a date field only
 * OpenRegister's destruction-eligibility listing would ever read.
 *
 * `DataSubjectRequestService` has no new call sites beyond its public
 * `findSubjectData()`/`erase()`/`rectify()` methods -- no reimplementation of
 * entity matching, soft-delete, pseudonymisation, or retention-guarding logic
 * lives in humaniq (ADR-022).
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
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-002
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-003
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-006
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\AvgDsrServiceInterface;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Gdpr\ErasureRequest;
use OCA\OpenRegister\Service\Gdpr\SubjectQuery;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Support\ResolvesObjectService;

/**
 * Orchestrates AVG data-subject-rights operations over OpenRegister's
 * guarded, RBAC/tenant-scoped `Gdpr\DataSubjectRequestService` -- retention
 * enforcement on erasure is OpenRegister's, not a bespoke humaniq classifier.
 */
class AvgDsrService implements AvgDsrServiceInterface {

	use ConvertsRowsToArrays;
	use ResolvesObjectService;

	/**
	 * The guarded service's field-level erase mode (mirrors
	 * `DataSubjectRequestService::ERASE_MODE_PSEUDONYMISE` -- inlined as a
	 * literal, not imported, per this codebase's no-compile-time-dependency
	 * convention for OpenRegister classes resolved by FQCN).
	 *
	 * @var string
	 */
	private const ERASE_MODE_PSEUDONYMISE = 'pseudonymise';

	/**
	 * The FQCN of OpenRegister's guarded, RBAC/tenant-scoped data-subject-
	 * request service (hrmq#99) -- resolved via the DI container only, never
	 * duck-typed or compile-time imported (ADR-022).
	 *
	 * @var string
	 */
	private const GUARDED_SERVICE_FQCN = 'OCA\OpenRegister\Service\Gdpr\DataSubjectRequestService';

	/**
	 * The `DsrRequest` bookkeeping load/save mechanics, extracted to keep
	 * the DSAR composition logic in this class separate from plain
	 * OpenRegister CRUD.
	 *
	 * @var AvgDsrRequestStore
	 */
	private readonly AvgDsrRequestStore $requestStore;

	/**
	 * @param ContainerInterface $container DI container for the lazy DataSubjectRequestService/ObjectService resolve (OpenRegister is a hard dependency, resolved by FQCN, never duck-typed).
	 * @param SettingsService $settingsService The register-slug source.
	 * @param IUserSession $userSession The current session, forwarded to `AvgDsrRequestStore` only (`handledBy`), not retained as a property here. The guarded service itself uses the ambient session for RBAC/tenant scoping -- no privileged-session establishment is required for it (unlike the previous `DsarService`-based design).
	 * @param LoggerInterface $logger Logger. Never receives a raw bsn value (REQ-DSR-002).
	 * @param InternalWriteMarker $marker Marks a rectification as humaniq's own write.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly InternalWriteMarker $marker,
	) {
		$this->requestStore = new AvgDsrRequestStore($container, $settingsService, $userSession, $logger);

	}//end __construct()

	/**
	 * Resolve the guarded service's subject value for an employee (design.md
	 * D1): RBAC-resolves the `Employee` object and returns its `bsn` field
	 * transiently, in memory. The caller MUST NOT persist or log the return
	 * value (REQ-DSR-002).
	 *
	 * @param string $employeeId The Employee id (`DsrRequest.employeeId`).
	 *
	 * @return string The resolved bsn, or '' when the employee does not resolve or carries no bsn.
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-002
	 */
	public function resolveSubject(string $employeeId): string {
		try {
			$entity = $this->objectService()->find(
				id: $employeeId,
				options: new ObjectFindOptions(register: $this->settingsService->getRegisterSlug(), schema: 'Employee')
			);
		} catch (\Throwable $e) {
			$this->logger->info('AvgDsrService: werknemer ' . $employeeId . ' kon niet worden opgehaald: ' . $e->getMessage());
			return '';
		}

		if ($entity === null) {
			return '';
		}

		return (string)($this->toArray($entity)['bsn'] ?? '');
	}//end resolveSubject()

	/**
	 * Export the AVG overview for one employee -- Art 15 inzage / Art 20
	 * portabiliteit are the SAME `findSubjectData()` call, rendered two ways
	 * (design.md D2): grouped-by-object with `gdprEntities` annotated for
	 * `inzage`, flattened into a single structured document for
	 * `portabiliteit`. Exactly one guarded-service call regardless of `$right`.
	 *
	 * @param string $employeeId The Employee id.
	 * @param string $right `inzage` or `portabiliteit`.
	 * @param string|null $dsrRequestId Optional DsrRequest id to record this export outcome against.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-003
	 */
	#[Override]
	public function exportForSubject(string $employeeId, string $right, ?string $dsrRequestId = null): array {
		$subject = $this->resolveSubject($employeeId);
		$envelopes = $this->guardedService()->findSubjectData(new SubjectQuery(subjectId: $subject));
		$result = $this->renderExport($envelopes, $right);

		if ($dsrRequestId !== null && $dsrRequestId !== '') {
			$this->requestStore->recordExportOutcome($dsrRequestId, $right, count($envelopes));
		}

		return $result;
	}//end exportForSubject()

	/**
	 * Render the SAME `findSubjectData()` result set for either right
	 * (design.md D2) -- `inzage`: grouped-by-object with `gdprEntities`
	 * annotated; `portabiliteit`: the same objects flattened into a single
	 * structured document.
	 *
	 * @param array<int, array<string, mixed>> $envelopes `findSubjectData()`'s return value.
	 * @param string $right `inzage` or `portabiliteit`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-003
	 */
	private function renderExport(array $envelopes, string $right): array {
		if ($right === 'portabiliteit') {
			return $this->portabilityExport($envelopes);
		}

		return [
			'right' => 'inzage',
			'count' => count($envelopes),
			'objects' => $envelopes,
		];

	}//end renderExport()

	/**
	 * The data-portability export: the bare subject objects, stamped with a generation time.
	 *
	 * @param array<int, array<string, mixed>> $envelopes `findSubjectData()`'s return value.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-003
	 */
	private function portabilityExport(array $envelopes): array {
		$objects = array_map(static fn (array $envelope): array => (array)($envelope['object'] ?? []), $envelopes);
		return [
			'right' => 'portabiliteit',
			'generated' => gmdate('c'),
			'count' => count($objects),
			'objects' => $objects,
		];

	}//end portabilityExport()

	/**
	 * Zero-write erasure preview (design.md D5, hrmq#99): calls the guarded
	 * service's own `erase(..., dryRun: true)` -- the SAME retention guard
	 * (`RetentionService::hasActiveLegalHold()` + `validateNotImmutable()`)
	 * `eraseSubject()` would hit, never a bespoke humaniq classification. When
	 * `$dsrRequestId` is given, the preview is RECORDED onto that
	 * `DsrRequest` -- the evidence `eraseSubject()`'s precondition checks
	 * for. That write touches only the `DsrRequest` bookkeeping record,
	 * never a subject's data object (a dry run performs no object writes).
	 *
	 * @param string $employeeId The Employee id.
	 * @param string|null $dsrRequestId Optional DsrRequest id to record this preview against.
	 *
	 * @return array{wouldErase: array<int, array<string, mixed>>, retained: array<int, array<string, mixed>>, failed: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-006
	 */
	#[Override]
	public function previewErasure(string $employeeId, ?string $dsrRequestId = null): array {
		$subject = $this->resolveSubject($employeeId);
		$summary = $this->guardedService()->erase(new ErasureRequest(subjectId: $subject, eraseMode: self::ERASE_MODE_PSEUDONYMISE, dryRun: true));

		$preview = [
			'wouldErase' => (array)($summary['erased'] ?? []),
			'retained' => (array)($summary['held'] ?? []),
			'failed' => (array)($summary['failed'] ?? []),
		];

		if ($dsrRequestId !== null && $dsrRequestId !== '') {
			$this->requestStore->recordPreview($dsrRequestId, $preview);
		}

		return $preview;
	}//end previewErasure()

	/**
	 * Execute the retention-guarded erase (design.md D5, hrmq#99) for a
	 * `DsrRequest` whose preview already ran (`status: in_behandeling` and a
	 * recorded `retainedObjectRefs` -- the preview marker `previewErasure()`
	 * writes). Calls the guarded service's `erase()` directly (dryRun:
	 * false) -- it refuses a legal-hold or immutable-archival-status object
	 * itself; humaniq no longer excludes objects via its own classification
	 * before the call.
	 *
	 * @param string $employeeId The Employee id.
	 * @param string $dsrRequestId The DsrRequest id whose preview already ran.
	 *
	 * @return array<string, mixed> {status, erased, retained, failed} on a run, or {status: 'refused', message} when the precondition is unmet -- a controlled refusal, never a write.
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-006
	 */
	#[Override]
	public function eraseSubject(string $employeeId, string $dsrRequestId): array {
		$dsrRequest = $this->requestStore->load($dsrRequestId);
		if ($dsrRequest === null) {
			return $this->refusal('DsrRequest niet gevonden.');
		}

		if ($this->hasRecordedPreview($dsrRequest) === false) {
			return $this->refusal('Geen geregistreerd voorbeeld gevonden voor dit verzoek — voer eerst een voorbeeldverwijdering uit.');
		}

		return $this->eraseAndRecord($dsrRequest, $employeeId);

	}//end eraseSubject()

	/**
	 * A controlled refusal: the precondition is unmet and nothing is written.
	 *
	 * @param string $message The reason shown to the caller.
	 *
	 * @return array<string, mixed>
	 */
	private function refusal(string $message): array {
		return [
			'status' => 'refused',
			'message' => $message,
		];

	}//end refusal()

	/**
	 * Erase the subject through the guarded service and record the outcome on the request.
	 *
	 * @param array<string, mixed> $dsrRequest The DsrRequest whose preview already ran.
	 * @param string               $employeeId The Employee id.
	 *
	 * @return array<string, mixed> {status, erased, retained, failed}
	 */
	private function eraseAndRecord(array $dsrRequest, string $employeeId): array {
		$subject = $this->resolveSubject($employeeId);
		$summary = $this->guardedService()->erase(new ErasureRequest(subjectId: $subject, eraseMode: self::ERASE_MODE_PSEUDONYMISE, dryRun: false));

		$erased = (array)($summary['erased'] ?? []);
		$retained = (array)($summary['held'] ?? []);
		$failed = (array)($summary['failed'] ?? []);

		$newStatus = $this->requestStore->recordEraseOutcome($dsrRequest, $erased, $retained, $failed);

		return [
			'status' => $newStatus,
			'erased' => $erased,
			'retained' => $retained,
			'failed' => $failed,
		];

	}//end eraseAndRecord()

	/**
	 * Whether a `DsrRequest` has a recorded preview -- `in_behandeling` and a
	 * non-null `retainedObjectRefs` (the marker `previewErasure()` always
	 * sets, even to an empty list).
	 *
	 * @param array<string, mixed> $dsrRequest The DsrRequest.
	 *
	 * @return bool
	 */
	private function hasRecordedPreview(array $dsrRequest): bool {
		$status = (string)($dsrRequest['status'] ?? '');
		return ($status === 'in_behandeling' && ($dsrRequest['retainedObjectRefs'] ?? null) !== null);
	}//end hasRecordedPreview()

	/**
	 * Direct rectification pass-through (design.md D6, Art 16) via the
	 * guarded service's own `rectify()`, which takes the object's id/uuid
	 * directly (hrmq#99 -- no int-id resolution workaround is needed
	 * anymore; the previous `DsarService::rectifyObjectForSubject(int
	 * $objectId, ...)` contract required one). Only an immutable archival
	 * status blocks a rectification (a correction does not remove data, so
	 * no legal-hold guard applies here either -- matching the guarded
	 * service's own `rectify()` semantics). Records only the changed field
	 * NAMES on `DsrRequest.outcomeSummary`, never before/after values.
	 *
	 * @param string $objectIdentifier The RBAC-resolved object id/uuid to update (the caller resolves and authorises it first).
	 * @param array<string, mixed> $changes Property -> new value map.
	 * @param string $dsrRequestId The DsrRequest id this rectification is recorded against.
	 *
	 * @return array<string, mixed>|null The updated object envelope, or null when `rectify()` could not load/update the object.
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-007
	 */
	#[Override]
	public function rectifySubjectObject(string $objectIdentifier, array $changes, string $dsrRequestId): ?array {
		$dsrRequest = $this->requestStore->load($dsrRequestId);
		// people-record-change-approval: a rectification is an administrator's
		// decided legal procedure (AVG art. 16), so it writes as humaniq's own
		// write and EmployeeGuardedFieldListener does not send it to a change
		// request.
		$result = $this->marker->runInternal(fn () => $this->guardedService()->rectify($objectIdentifier, $changes));

		if ($dsrRequest !== null) {
			$this->requestStore->recordRectifyOutcome($dsrRequest, $result, $changes);
		}

		return $result;
	}//end rectifySubjectObject()

	/**
	 * @return mixed OpenRegister's guarded, RBAC/tenant-scoped
	 *               `Gdpr\DataSubjectRequestService` (hrmq#99) -- unlike the
	 *               previous `DsarService`, every public method runs under the
	 *               caller's ambient RBAC/tenant scope; no privileged-session
	 *               establishment is required.
	 */
	private function guardedService(): mixed {
		return $this->container->get(self::GUARDED_SERVICE_FQCN);
	}//end guardedService()
}//end class
