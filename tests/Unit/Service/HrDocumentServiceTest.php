<?php

/**
 * Unit tests for HrDocumentService.
 *
 * Pins the hrmq-docudesk-documents contract: payload/dataRefs assembly
 * (REQ-HDD-002), config-first/discovery-second/fail-closed template selection
 * (REQ-HDD-003), the D4 storage step and its failure path, the D5 duck-typed
 * skip path when docudesk is absent, and the D6 idempotency pre-check (double
 * invocation, stale-pending supersession). Drives the service through fake
 * ObjectService/FileService/DocumentService/TemplateService doubles (fake
 * collaborators, not fakes of the service logic under test) since the real
 * OpenRegister/docudesk services are sibling-app dependencies not available in
 * this standalone suite -- mirrors the PayrollGLPostServiceTest pattern.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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
 * hrmq#99 hole #1: also pins that a generated loonstrook/jaaropgaaf
 * `GeneratedDocument` inherits a legal hold from its source Payslip when that
 * source is currently under active OpenRegister retention
 * (`PayrollRetentionGuardService::isUnderActiveRetention()`/
 * `inheritLegalHold()`, mocked here as a collaborator double), and does NOT
 * when the source is not retained.
 *
 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\Humaniq\Service\DocudeskTemplates;
use OCA\Humaniq\Service\HrDocumentService;
use OCA\Humaniq\Service\PayrollRetentionGuardService;
use OCA\Humaniq\Service\SettingsService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for HrDocumentService.
 *
 * @spec openspec/changes/archive/2026-07-13-hrmq-docudesk-documents/specs/hrmq-docudesk-documents/spec.md
 */
class HrDocumentServiceTest extends TestCase {

	/**
	 * Build a fake ObjectService double: `findAll()` returns the seeded rows
	 * for the current schema, `saveObject()` records every write (assignable
	 * to a generated id when no uuid is given) and reflects it back into the
	 * seeded rows so a subsequent idempotency probe within the same test sees
	 * it.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
	 *
	 * @return object The fake ObjectService.
	 */
	private function fakeObjectService(array $rowsBySchema = []): object {
		return new class($rowsBySchema) {
			/**
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @var int
			 */
			private int $nextId = 1;

			/**
			 * Every saveObject() call, as `['schema' => ..., 'object' => ...]`.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * Schemas whose findAll() throws.
			 *
			 * @var array<int, string>
			 */
			public array $findAllFails = [];

			/**
			 * Schemas whose find() answers null, as an object that vanished.
			 *
			 * @var array<int, string>
			 */
			public array $findMisses = [];

			/**
			 * Schemas whose find() throws.
			 *
			 * @var array<int, string>
			 */
			public array $findFails = [];

			/**
			 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
			 */
			public function __construct(
				private array $rowsBySchema,
			) {

			}//end __construct()

			/**
			 * @param string $register Register slug (unused by the fake).
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}//end setRegister()

			/**
			 * @param string $schema Schema name.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * @param array<string, mixed> $options Query options (unused by the fake).
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $options = []): array {
				if (in_array($this->schema, $this->findAllFails, true) === true) {
					throw new \RuntimeException('register unavailable');
				}

				return $this->rowsBySchema[$this->schema] ?? [];
			}//end findAll()

			/**
			 * hrmq#99: `HrDocumentService::findEntity()` re-resolves a source/
			 * derived object as an "entity" to hand to
			 * `PayrollRetentionGuardService`. This fake returns a small
			 * wrapper object (or null) -- the retention guard itself is
			 * mocked separately in these tests, so its actual shape is never
			 * inspected, only its presence/absence.
			 *
			 * @param string $id Object id.
			 * @param string|null $register Register slug (unused by the fake).
			 * @param string|null $schema Schema name to search.
			 * @param bool $_rbac Unused by the fake.
			 * @param bool $_multitenancy Unused by the fake.
			 *
			 * @return object|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?object {
				$register = $options?->register;
				$schema = $options?->schema;
				if (in_array($schema, $this->findFails, true) === true) {
					throw new \RuntimeException('find failed');
				}

				if (in_array($schema, $this->findMisses, true) === true) {
					return null;
				}

				foreach (($this->rowsBySchema[$schema] ?? []) as $row) {
					if ((string)($row['id'] ?? '') === $id) {
						return new class($row) {
							public function __construct(
								public readonly array $row,
							) {
							}
						};
					}
				}

				return null;
			}//end find()

			/**
			 * @param array<string, mixed> $object The object to save.
			 * @param string|null $register Register slug (unused by the fake).
			 * @param string|null $schema Schema name.
			 * @param string|null $uuid Existing id when updating.
			 * @param bool $_rbac Unused by the fake.
			 * @param bool $_multitenancy Unused by the fake.
			 *
			 * @return array<string, mixed> The saved object (with its id).
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$targetSchema = ($schema ?? $this->schema);
				$id = ($uuid ?? ('generated-' . $targetSchema . '-' . $this->nextId++));
				$saved = array_merge($object, ['id' => $id]);

				$this->saved[] = ['schema' => $targetSchema, 'object' => $saved];

				$rows = ($this->rowsBySchema[$targetSchema] ?? []);
				$replaced = false;
				foreach ($rows as $i => $row) {
					if ((string)($row['id'] ?? '') === $id) {
						$rows[$i] = $saved;
						$replaced = true;
						break;
					}
				}

				if ($replaced === false) {
					$rows[] = $saved;
				}

				$this->rowsBySchema[$targetSchema] = $rows;

				return $saved;
			}//end saveObject()

		};

	}//end fakeObjectService()

	/**
	 * Build a fake docudesk DocumentService double. Every call's args are
	 * captured on the returned object's public `calls` property.
	 *
	 * @param bool $throws Whether generateDocument() throws.
	 * @param string|null $content The returned PDF content, or null for empty (simulates a bad render).
	 *
	 * @return object
	 */
	private function fakeDocumentService(bool $throws = false, ?string $content = '%PDF-1.4 fake'): object {
		return new class($throws, $content) {
			/**
			 * Every generateDocument() call, as `['templateId' => ..., 'dataRefs' => ..., 'options' => ...]`.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $calls = [];

			/**
			 * @param bool $throws Whether generateDocument() throws.
			 * @param string|null $content The returned PDF content.
			 */
			public function __construct(
				private readonly bool $throws,
				private readonly ?string $content,
			) {

			}//end __construct()

			/**
			 * @param string $templateId The template id.
			 * @param array<int, mixed> $dataRefs The data refs.
			 * @param array<string, mixed> $options The render options.
			 *
			 * @return array<string, mixed>
			 *
			 * @throws \RuntimeException When simulating a docudesk render failure.
			 */
			public function generateDocument(string $templateId, array $dataRefs, array $options): array {
				$this->calls[] = ['templateId' => $templateId, 'dataRefs' => $dataRefs, 'options' => $options];

				if ($this->throws === true) {
					throw new \RuntimeException('docudesk render failed');
				}

				return ['content' => ($this->content ?? ''), 'format' => 'pdf', 'metadata' => [], 'warnings' => []];
			}//end generateDocument()

		};

	}//end fakeDocumentService()

	/**
	 * Build a fake docudesk TemplateService double.
	 *
	 * @param array<int, array<string, mixed>> $templates Templates returned by getTemplatesByNamespace().
	 * @param bool $throws Whether getTemplatesByNamespace() throws.
	 *
	 * @return object
	 */
	private function fakeTemplateService(array $templates = [], bool $throws = false): object {
		return new class($templates, $throws) {
			/**
			 * @param array<int, array<string, mixed>> $templates Templates.
			 * @param bool $throws Whether the call throws.
			 */
			public function __construct(
				private readonly array $templates,
				private readonly bool $throws,
			) {

			}//end __construct()

			/**
			 * @param string $namespace The template namespace.
			 *
			 * @return array<int, array<string, mixed>>
			 *
			 * @throws \RuntimeException When simulating an unresolvable template register.
			 */
			public function getTemplatesByNamespace(string $namespace): array {
				if ($this->throws === true) {
					throw new \RuntimeException('template register unavailable');
				}

				return $this->templates;
			}//end getTemplatesByNamespace()

		};

	}//end fakeTemplateService()

	/**
	 * Build a fake OpenRegister FileService double.
	 *
	 * @param bool $throws Whether addFile() throws.
	 *
	 * @return object
	 */
	private function fakeFileService(bool $throws = false): object {
		return new class($throws) {
			/**
			 * Every addFile() call, as `[objectEntity, fileName, content]`.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $calls = [];

			/**
			 * @param bool $throws Whether addFile() throws.
			 */
			public function __construct(
				private readonly bool $throws,
			) {

			}//end __construct()

			/**
			 * @param mixed $objectEntity The object id/entity to attach the file to.
			 * @param string $fileName The file name.
			 * @param string $content The file content.
			 *
			 * @return object A fake File with a getPath() method.
			 *
			 * @throws \RuntimeException When simulating a storage failure.
			 */
			public function addFile(FileTarget $target, FileUpload $upload): object {
				$objectEntity = $target->object;
				$fileName = $upload->fileName;
				$content = (string)$upload->content;
				$this->calls[] = ['objectEntity' => $objectEntity, 'fileName' => $fileName, 'content' => $content];

				if ($this->throws === true) {
					throw new \RuntimeException('storage failed');
				}

				return new class($fileName) {
					public function __construct(
						private readonly string $path,
					) {

					}//end __construct()

					public function getPath(): string {
						return '/files/' . $this->path;
					}//end getPath()

				};

			}//end addFile()

		};

	}//end fakeFileService()

	/**
	 * Build a fully-wired HrDocumentService plus its fake collaborators.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
	 * @param bool $docudeskInstalled Whether IAppManager::isInstalled('docudesk') returns true.
	 * @param object|null $documentService A fake DocumentService, or null for the default success double.
	 * @param object|null $templateService A fake TemplateService, or null for the default (empty) double.
	 * @param object|null $fileService A fake FileService, or null for the default success double.
	 * @param string $configuredTemplateId Value returned by getDocumentsTemplateId() (empty means discovery).
	 * @param PayrollRetentionGuardService|null $retentionGuard A mocked retention guard, or null for the default (never reports anything held -- hrmq#99 hole #1 is off unless a test opts in).
	 *
	 * @return array{0: HrDocumentService, 1: object, 2: object}
	 */
	private function service(
		array $rowsBySchema = [],
		bool $docudeskInstalled = true,
		?object $documentService = null,
		?object $templateService = null,
		?object $fileService = null,
		string $configuredTemplateId = '',
		?PayrollRetentionGuardService $retentionGuard = null,
	): array {
		$fakeObjects = $this->fakeObjectService($rowsBySchema);
		$documentSvc = $documentService ?? $this->fakeDocumentService();
		$templateSvc = $templateService ?? $this->fakeTemplateService();
		$fileSvc = $fileService ?? $this->fakeFileService();

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				['OCA\OpenRegister\Service\ObjectService', $fakeObjects],
				['OCA\OpenRegister\Service\FileService', $fileSvc],
				['OCA\DocuDesk\Service\DocumentService', $documentSvc],
				['OCA\DocuDesk\Service\TemplateService', $templateSvc],
			]
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn($docudeskInstalled);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		// objectService() now establishes availability first (ADR-083). A bare
		// createMock() answers a bool method with false, so without this the
		// guard trips and the test fails on a missing app, not on its subject.
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getDocumentsTemplateId')->willReturn($configuredTemplateId);
		$settings->method('getDocumentsEmployerBlock')->willReturn(
			['name' => 'Voorbeeld Werkgever B.V.', 'address' => 'Voorbeeldstraat 1', 'kvkNumber' => '12345678', 'loonheffingennummer' => '000000000L01']
		);

		$logger = $this->createMock(LoggerInterface::class);

		if ($retentionGuard === null) {
			$retentionGuard = $this->createMock(PayrollRetentionGuardService::class);
			$retentionGuard->method('isUnderActiveRetention')->willReturn(false);
		}

		return [new HrDocumentService($container, $appManager, $settings, $retentionGuard, $logger, new DocudeskTemplates($container, $settings)), $fakeObjects, $fileSvc];
	}//end service()

	/**
	 * The seeded Employee fixture.
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function employee(array $overrides = []): array {
		return array_merge(['id' => 'emp-1', 'employeeNumber' => 'EMP-0001', 'lastName' => 'Jansen'], $overrides);
	}//end employee()

	/**
	 * The seeded permanent, written EmploymentContract fixture.
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function contract(array $overrides = []): array {
		return array_merge(
			['id' => 'contract-1', 'employeeId' => 'emp-1', 'type' => 'permanent', 'writtenContract' => true],
			$overrides
		);

	}//end contract()

	/**
	 * The seeded Payslip fixture (payslip-pdf-docudesk).
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function payslip(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'payslip-1',
				'employeeId' => 'emp-1',
				'period' => '2026-05',
				'grossPay' => 3800.0,
				'loonheffing' => 1102.0,
				'nettoPay' => 2698.0,
			],
			$overrides
		);

	}//end payslip()

	/**
	 * Objects saved to a given schema, in save order.
	 *
	 * @param object $fake The fake ObjectService.
	 * @param string $schema The schema name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function savedFor(object $fake, string $schema): array {
		$out = [];
		foreach ($fake->saved as $entry) {
			if ($entry['schema'] === $schema) {
				$out[] = $entry['object'];
			}
		}

		return $out;
	}//end savedFor()

	/**
	 * @return void
	 */
	public function testGenerateAssemblesDataRefsAndAdHocDataWithoutFlatteningObjectFields(): void {
		$documentService = $this->fakeDocumentService();
		[$service] = $this->service(
			['Employee' => [$this->employee()], 'EmploymentContract' => [$this->contract()]],
			documentService: $documentService,
			configuredTemplateId: 'T1'
		);

		$result = $service->generate('emp-1', 'contract-1', 'arbeidsovereenkomst', 'admin');

		$this->assertSame('generated', $result['status']);
		$this->assertCount(1, $documentService->calls);

		$call = $documentService->calls[0];
		$this->assertSame('T1', $call['templateId']);
		$this->assertSame(
			[
				['register' => 'humaniq', 'schema' => 'Employee', 'id' => 'emp-1'],
				['register' => 'humaniq', 'schema' => 'EmploymentContract', 'id' => 'contract-1'],
			],
			$call['dataRefs']
		);
		$this->assertSame('pdf', $call['options']['format']);
		$this->assertSame('admin', $call['options']['userId']);
		$this->assertSame('Voorbeeld Werkgever B.V.', $call['options']['adHocData']['employer']['name']);
		$this->assertSame('arbeidsovereenkomst', $call['options']['adHocData']['document']['type']);
		// No Employee/Contract field values copied into adHocData (design.md D2).
		$this->assertArrayNotHasKey('lastName', $call['options']['adHocData']);
		$this->assertArrayNotHasKey('type', $call['options']['adHocData']);

	}//end testGenerateAssemblesDataRefsAndAdHocDataWithoutFlatteningObjectFields()

	/**
	 * The 42-week notification is rendered from the case with its D3 fields
	 * as ad-hoc data, filed as an HrGeneratedDocument linked to the case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/absence-deadlines-and-signals/spec.md#REQ-ADS-002
	 */
	public function testTheFortyTwoWeekNotificationIsFiledOnTheCase(): void {
		$documentService = $this->fakeDocumentService();
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'SickLeaveCase' => [['id' => 'case-1', 'employeeId' => 'emp-1', 'firstSickDay' => '2025-12-22', 'status' => 'gemeld', 'administrationId' => 'ADM-001', 'currentAbsencePercentage' => 50, 'absenceProgression' => [['effectiveFrom' => '2026-06-01', 'absencePercentage' => 50]]]],
				'hrAdministration' => [['id' => 'adm', 'administrationId' => 'ADM-001', 'name' => 'Demo B.V.', 'loonheffingennummer' => '000000000L01', 'kvkNumber' => '12345678']],
			],
			documentService: $documentService,
			configuredTemplateId: 'T42'
		);

		$result = $service->generateUwvNotification('case-1', 'hr-adviseur');

		$this->assertSame('generated', $result['status']);
		$melding = $documentService->calls[0]['options']['adHocData']['uwvMelding'];
		$this->assertSame('2025-12-22', $melding['case']['firstSickDay']);
		$this->assertSame(50, $melding['case']['resumption'][0]['absencePercentage']);
		$this->assertSame('Demo B.V.', $melding['employer']['name']);
		$docs = array_values(array_filter($fake->saved, static fn (array $s): bool => $s['schema'] === 'HrGeneratedDocument'));
		$this->assertSame('case-1', $docs[0]['object']['sickLeaveCaseId']);
		$this->assertSame('uwv-melding-42-weken', $docs[0]['object']['documentType']);

	}//end testTheFortyTwoWeekNotificationIsFiledOnTheCase()

	/**
	 * A recovered case has nothing to notify: refused, no document created.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/absence-deadlines-and-signals/spec.md#REQ-ADS-002
	 */
	public function testARecoveredCaseHasNothingToNotify(): void {
		$documentService = $this->fakeDocumentService();
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()], 'SickLeaveCase' => [['id' => 'case-1', 'employeeId' => 'emp-1', 'firstSickDay' => '2025-12-22', 'status' => 'hersteld']]],
			documentService: $documentService,
			configuredTemplateId: 'T42'
		);

		$result = $service->generateUwvNotification('case-1', 'hr-adviseur');

		$this->assertSame('refused-recovered', $result['status']);
		$this->assertSame([], $documentService->calls);
		$this->assertSame([], $fake->saved);

	}//end testARecoveredCaseHasNothingToNotify()

	/**
	 * @return void
	 */
	public function testGenerateOmitsContractRefWhenContractIdIsNull(): void {
		$documentService = $this->fakeDocumentService();
		[$service] = $this->service(['Employee' => [$this->employee()]], documentService: $documentService, configuredTemplateId: 'T1');

		$result = $service->generate('emp-1', null, 'werkgeversverklaring', null);

		$this->assertSame('generated', $result['status']);
		$this->assertNull($result['contractId']);
		$this->assertSame([['register' => 'humaniq', 'schema' => 'Employee', 'id' => 'emp-1']], $documentService->calls[0]['dataRefs']);
		$this->assertSame('system', $documentService->calls[0]['options']['userId']);

	}//end testGenerateOmitsContractRefWhenContractIdIsNull()

	/**
	 * @return void
	 */
	public function testGenerateStoresTheReturnedBinaryAndRecordsTheFilePath(): void {
		[$service, $fake, $fileService] = $this->service(
			['Employee' => [$this->employee()]],
			configuredTemplateId: 'T1'
		);

		$result = $service->generate('emp-1', null, 'aanbiedingsbrief', null);

		$this->assertSame('generated', $result['status']);
		$this->assertCount(1, $fileService->calls);
		$this->assertStringContainsString('aanbiedingsbrief-EMP-0001-', $fileService->calls[0]['fileName']);
		$this->assertStringEndsWith('.pdf', $fileService->calls[0]['fileName']);

		$docSaves = $this->savedFor($fake, 'HrGeneratedDocument');
		$final = end($docSaves);
		$this->assertSame('generated', $final['status']);
		$this->assertNotNull($final['filePath']);
		$this->assertNotNull($final['generatedAt']);
		$this->assertNull($final['errorMessage']);

	}//end testGenerateStoresTheReturnedBinaryAndRecordsTheFilePath()

	/**
	 * @return void
	 */
	public function testGenerateRecordsFailedWhenStorageThrowsAfterASuccessfulRender(): void {
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()]],
			fileService: $this->fakeFileService(throws: true),
			configuredTemplateId: 'T1'
		);

		$result = $service->generate('emp-1', null, 'getuigschrift', null);

		$this->assertSame('failed', $result['status']);

		$docSaves = $this->savedFor($fake, 'HrGeneratedDocument');
		$final = end($docSaves);
		$this->assertSame('failed', $final['status']);
		$this->assertNull($final['filePath'] ?? null);
		$this->assertNotEmpty($final['errorMessage']);

	}//end testGenerateRecordsFailedWhenStorageThrowsAfterASuccessfulRender()

	/**
	 * @return void
	 */
	public function testGenerateRecordsFailedWhenDocudeskRenderThrows(): void {
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()]],
			documentService: $this->fakeDocumentService(throws: true),
			configuredTemplateId: 'T1'
		);

		$result = $service->generate('emp-1', null, 'werkgeversverklaring', null);

		$this->assertSame('failed', $result['status']);

		$docSaves = $this->savedFor($fake, 'HrGeneratedDocument');
		$final = end($docSaves);
		$this->assertSame('failed', $final['status']);
		$this->assertStringContainsString('docudesk', $final['errorMessage']);

	}//end testGenerateRecordsFailedWhenDocudeskRenderThrows()

	/**
	 * @return void
	 */
	public function testGenerateRecordsSkippedNoDocudeskWhenNotInstalled(): void {
		[$service, $fake, $fileService] = $this->service(
			['Employee' => [$this->employee()]],
			docudeskInstalled: false
		);

		$result = $service->generate('emp-1', 'contract-1', 'arbeidsovereenkomst', null);

		$this->assertSame('skipped-no-docudesk', $result['status']);
		$this->assertCount(0, $fileService->calls);

		$docSaves = $this->savedFor($fake, 'HrGeneratedDocument');
		$this->assertCount(1, $docSaves);
		$this->assertSame('skipped-no-docudesk', $docSaves[0]['status']);

	}//end testGenerateRecordsSkippedNoDocudeskWhenNotInstalled()

	/**
	 * @return void
	 */
	public function testGenerateRecordsFailedWhenNoTemplateMatchesDiscovery(): void {
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()]],
			templateService: $this->fakeTemplateService([])
		);

		$result = $service->generate('emp-1', 'contract-1', 'arbeidsovereenkomst', null);

		$this->assertSame('failed', $result['status']);

		$docSaves = $this->savedFor($fake, 'HrGeneratedDocument');
		$this->assertCount(1, $docSaves);
		$this->assertSame('failed', $docSaves[0]['status']);
		$this->assertStringContainsString('Geen docudesk-sjabloon', $docSaves[0]['errorMessage']);

	}//end testGenerateRecordsFailedWhenNoTemplateMatchesDiscovery()

	/**
	 * @return void
	 */
	public function testGenerateFailsClosedWhenDiscoveryFindsAmbiguousTemplates(): void {
		$templates = [
			['id' => 'tpl-a', 'name' => 'Getuigschrift A', 'category' => 'getuigschrift', 'namespace' => 'hrmq'],
			['id' => 'tpl-b', 'name' => 'Getuigschrift B', 'category' => 'getuigschrift', 'namespace' => 'hrmq'],
		];
		[$service, $fake, $fileService] = $this->service(
			['Employee' => [$this->employee()]],
			templateService: $this->fakeTemplateService($templates)
		);

		$result = $service->generate('emp-1', null, 'getuigschrift', null);

		$this->assertSame('failed', $result['status']);
		$this->assertCount(0, $fileService->calls);

		$docSaves = $this->savedFor($fake, 'HrGeneratedDocument');
		$this->assertStringContainsString('Getuigschrift A', $docSaves[0]['errorMessage']);
		$this->assertStringContainsString('Getuigschrift B', $docSaves[0]['errorMessage']);

	}//end testGenerateFailsClosedWhenDiscoveryFindsAmbiguousTemplates()

	/**
	 * @return void
	 */
	public function testGenerateUsesTheConfiguredTemplateOverDiscovery(): void {
		$templates = [['id' => 'discovered', 'name' => 'Discovered', 'category' => 'arbeidsovereenkomst']];
		$documentService = $this->fakeDocumentService();
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()]],
			documentService: $documentService,
			templateService: $this->fakeTemplateService($templates),
			configuredTemplateId: 'T1'
		);

		$result = $service->generate('emp-1', 'contract-1', 'arbeidsovereenkomst', null);

		$this->assertSame('generated', $result['status']);
		$this->assertSame('T1', $documentService->calls[0]['templateId']);
		$this->assertSame(['T1'], array_values(array_unique(array_column($this->savedFor($fake, 'HrGeneratedDocument'), 'templateRef'))));

	}//end testGenerateUsesTheConfiguredTemplateOverDiscovery()

	/**
	 * @return void
	 */
	public function testGenerateSelectsTheSingleDiscoveredTemplateByCategory(): void {
		$templates = [
			['id' => 'tpl-arb', 'name' => 'Arbeidsovereenkomst', 'category' => 'arbeidsovereenkomst'],
			['id' => 'tpl-getuig', 'name' => 'Getuigschrift', 'category' => 'getuigschrift'],
		];
		$documentService = $this->fakeDocumentService();
		[$service] = $this->service(
			['Employee' => [$this->employee()]],
			documentService: $documentService,
			templateService: $this->fakeTemplateService($templates)
		);

		$result = $service->generate('emp-1', 'contract-1', 'arbeidsovereenkomst', null);

		$this->assertSame('generated', $result['status']);
		$this->assertSame('tpl-arb', $documentService->calls[0]['templateId']);

	}//end testGenerateSelectsTheSingleDiscoveredTemplateByCategory()

	/**
	 * Every fail-closed discovery outcome, with its exact recorded message.
	 *
	 * @return array<string, array{0: array<int, mixed>|null, 1: string}>
	 */
	public static function failClosedDiscoveryCases(): array {
		return [
			'lookup throws' => [null, 'Kon docudesk-sjablonen niet opzoeken: template register unavailable'],
			'no match' => [
				[['id' => 'x', 'category' => 'arbeidsovereenkomst']],
				'Geen docudesk-sjabloon gevonden voor "getuigschrift" in namespace "hrmq"; genereren is geweigerd.',
			],
			'several matches' => [
				[['name' => 'A', 'category' => 'getuigschrift'], ['id' => 'b', 'category' => 'getuigschrift'], ['@self' => ['id' => 'c'], 'category' => 'getuigschrift'], ['category' => 'getuigschrift']],
				'Meerdere docudesk-sjablonen (A, b, c, ?) voor "getuigschrift" in namespace "hrmq"; genereren is geweigerd (nooit gokken tussen sjablonen die officiële documenten opleveren).',
			],
			'match without id' => [[['name' => 'G', 'category' => 'getuigschrift']], 'Het gevonden docudesk-sjabloon heeft geen id.'],
		];

	}//end failClosedDiscoveryCases()

	/**
	 * @param array<int, mixed>|null $templates The discovered templates, null when the lookup throws.
	 * @param string                 $error     The expected recorded message.
	 *
	 * @return void
	 */
	#[DataProvider('failClosedDiscoveryCases')]
	public function testGenerateRecordsTheExactDiscoveryFailure(?array $templates, string $error): void {
		$documentService = $this->fakeDocumentService();
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()]],
			documentService: $documentService,
			templateService: $this->fakeTemplateService($templates ?? [], $templates === null)
		);

		$result = $service->generate('emp-1', null, 'getuigschrift', null);

		$this->assertSame('failed', $result['status']);
		$this->assertSame([], $documentService->calls);
		$this->assertSame($error, $this->savedFor($fake, 'HrGeneratedDocument')[0]['errorMessage']);

	}//end testGenerateRecordsTheExactDiscoveryFailure()

	/**
	 * The render options carry the format, the acting user and only the
	 * employer block plus generation metadata.
	 *
	 * @return void
	 */
	public function testGeneratePassesTheExactRenderOptions(): void {
		$documentService = $this->fakeDocumentService();
		[$service] = $this->service(['Employee' => [$this->employee()]], documentService: $documentService, configuredTemplateId: 'T1');

		$service->generate('emp-1', 'contract-1', 'arbeidsovereenkomst', 'hr-1');

		$options = $documentService->calls[0]['options'];
		$this->assertSame(['format', 'userId', 'adHocData'], array_keys($options));
		$this->assertSame('pdf', $options['format']);
		$this->assertSame('hr-1', $options['userId']);
		$this->assertSame('Voorbeeld Werkgever B.V.', $options['adHocData']['employer']['name']);
		$this->assertSame(['type', 'requestedAt'], array_keys($options['adHocData']['document']));
		$this->assertSame('arbeidsovereenkomst', $options['adHocData']['document']['type']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $options['adHocData']['document']['requestedAt']);

	}//end testGeneratePassesTheExactRenderOptions()

	/**
	 * @return void
	 */
	public function testGenerateIsIdempotentOnDoubleInvocation(): void {
		[$service, $fake, $fileService] = $this->service(['Employee' => [$this->employee()]], configuredTemplateId: 'T1');

		$first = $service->generate('emp-1', 'contract-1', 'arbeidsovereenkomst', null);
		$second = $service->generate('emp-1', 'contract-1', 'arbeidsovereenkomst', null);

		$this->assertSame('generated', $first['status']);
		$this->assertSame('already-generated', $second['status']);
		$this->assertCount(1, $fileService->calls);

	}//end testGenerateIsIdempotentOnDoubleInvocation()

	/**
	 * Every employer statement is a new document: two requests for the same
	 * contract make two, and the first stays as it was.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-docudesk-documents/spec.md#REQ-HDD-012
	 */
	public function testEachEmployerStatementIsANewDocument(): void {
		$rows = [
			'Employee' => [$this->employee()],
			'HrGeneratedDocument' => [
				['id' => 'gd-last-week', 'documentType' => 'werkgeversverklaring', 'employeeId' => 'emp-1', 'contractId' => 'contract-1', 'status' => 'generated'],
			],
		];
		[$service, $fake, $fileService] = $this->service($rows, configuredTemplateId: 'T1');

		$first = $service->generate('emp-1', 'contract-1', 'werkgeversverklaring', null);
		$second = $service->generate('emp-1', 'contract-1', 'werkgeversverklaring', null);

		$this->assertSame('generated', $first['status']);
		$this->assertSame('generated', $second['status']);
		$this->assertNotSame($first['generatedDocumentId'], $second['generatedDocumentId']);
		$this->assertCount(2, $fileService->calls);

		$touched = array_filter(
			$this->savedFor($fake, 'HrGeneratedDocument'),
			static fn (array $save): bool => ($save['id'] ?? null) === 'gd-last-week'
		);
		$this->assertSame([], $touched, 'The earlier statement is left unchanged.');

	}//end testEachEmployerStatementIsANewDocument()

	/**
	 * The employment contract keeps its one-per-contract rule next to the
	 * never-deduplicated employer statement.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-docudesk-documents/spec.md#REQ-HDD-012
	 */
	public function testAnEmploymentContractIsStillMadeOnceBesideAStatement(): void {
		[$service, , $fileService] = $this->service(['Employee' => [$this->employee()]], configuredTemplateId: 'T1');

		$service->generate('emp-1', 'contract-1', 'werkgeversverklaring', null);
		$first = $service->generate('emp-1', 'contract-1', 'arbeidsovereenkomst', null);
		$second = $service->generate('emp-1', 'contract-1', 'arbeidsovereenkomst', null);

		$this->assertSame('generated', $first['status']);
		$this->assertSame('already-generated', $second['status']);
		$this->assertCount(2, $fileService->calls);

	}//end testAnEmploymentContractIsStillMadeOnceBesideAStatement()

	/**
	 * @return void
	 */
	public function testGenerateSupersedesAStalePendingRecordThenSucceeds(): void {
		$rows = [
			'Employee' => [$this->employee()],
			'HrGeneratedDocument' => [
				['id' => 'gd-1', 'documentType' => 'arbeidsovereenkomst', 'employeeId' => 'emp-1', 'contractId' => 'contract-1', 'status' => 'pending'],
			],
		];
		[$service, $fake] = $this->service($rows, configuredTemplateId: 'T1');

		$result = $service->generate('emp-1', 'contract-1', 'arbeidsovereenkomst', null);

		$this->assertSame('generated', $result['status']);

		$docSaves = $this->savedFor($fake, 'HrGeneratedDocument');
		$statuses = array_column($docSaves, 'status');
		$this->assertContains('failed', $statuses);
		$this->assertContains('generated', $statuses);

	}//end testGenerateSupersedesAStalePendingRecordThenSucceeds()

	/**
	 * @return void
	 */
	public function testGenerateFailsWhenEmployeeIdIsBlank(): void {
		[$service] = $this->service();

		$result = $service->generate('', null, 'arbeidsovereenkomst', null);

		$this->assertSame('failed', $result['status']);

	}//end testGenerateFailsWhenEmployeeIdIsBlank()

	/**
	 * @return void
	 */
	public function testGenerateBacklogProcessesOnlyPermanentWrittenContractsWithoutAnActiveDocument(): void {
		$rows = [
			'Employee' => [$this->employee(), $this->employee(['id' => 'emp-2', 'employeeNumber' => 'EMP-0002'])],
			'EmploymentContract' => [
				$this->contract(['id' => 'contract-1', 'employeeId' => 'emp-1']),
				$this->contract(['id' => 'contract-2', 'employeeId' => 'emp-2', 'type' => 'temporary', 'writtenContract' => false]),
			],
			'HrGeneratedDocument' => [
				['id' => 'gd-existing', 'documentType' => 'arbeidsovereenkomst', 'employeeId' => 'emp-1', 'contractId' => 'contract-1', 'status' => 'generated'],
			],
		];
		[$service] = $this->service($rows, configuredTemplateId: 'T1');

		$results = $service->generateBacklog();

		// Only the permanent+written contract is in the backlog; its existing
		// generated document makes it a no-op; the temporary contract is never
		// selected (design.md D7).
		$this->assertCount(1, $results);
		$this->assertSame('contract-1', $results[0]['contractId']);
		$this->assertSame('already-generated', $results[0]['status']);

	}//end testGenerateBacklogProcessesOnlyPermanentWrittenContractsWithoutAnActiveDocument()

	/**
	 * @return void
	 */
	public function testGenerateBacklogRefusesANonDefaultTypeWithoutEmployee(): void {
		[$service] = $this->service();

		$results = $service->generateBacklog('werkgeversverklaring', null);

		$this->assertCount(1, $results);
		$this->assertSame('usage-error', $results[0]['status']);

	}//end testGenerateBacklogRefusesANonDefaultTypeWithoutEmployee()

	/**
	 * @return void
	 */
	public function testGenerateBacklogGeneratesAnEmployeeLevelTypeWhenEmployeeIsGiven(): void {
		[$service, $fake] = $this->service(['Employee' => [$this->employee()]], configuredTemplateId: 'T1');

		$results = $service->generateBacklog('werkgeversverklaring', 'emp-1');

		$this->assertCount(1, $results);
		$this->assertSame('generated', $results[0]['status']);
		$this->assertNull($results[0]['contractId']);

	}//end testGenerateBacklogGeneratesAnEmployeeLevelTypeWhenEmployeeIsGiven()

	// -- payslip-pdf-docudesk: loonstrook -----------------------------------

	/**
	 * @return void
	 */
	public function testGenerateLoonstrookAssemblesEmployeeAndPayslipDataRefsAndRecordsThePayslipReference(): void {
		$documentService = $this->fakeDocumentService();
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()], 'Payslip' => [$this->payslip()]],
			documentService: $documentService,
			configuredTemplateId: 'T1'
		);

		$result = $service->generateLoonstrook('payslip-1', 'admin');

		$this->assertSame('generated', $result['status']);
		$this->assertNull($result['contractId']);
		$this->assertSame('emp-1', $result['employeeId']);

		$call = $documentService->calls[0];
		$this->assertSame(
			[
				['register' => 'humaniq', 'schema' => 'Employee', 'id' => 'emp-1'],
				['register' => 'humaniq', 'schema' => 'Payslip', 'id' => 'payslip-1'],
			],
			$call['dataRefs']
		);
		// No EmploymentContract ref, no Payslip field values copied into adHocData.
		$this->assertArrayNotHasKey('grossPay', $call['options']['adHocData']);

		$docSaves = $this->savedFor($fake, 'HrGeneratedDocument');
		$final = end($docSaves);
		$this->assertSame('loonstrook', $final['documentType']);
		$this->assertSame('payslip-1', $final['payslipId']);
		$this->assertNull($final['contractId']);

	}//end testGenerateLoonstrookAssemblesEmployeeAndPayslipDataRefsAndRecordsThePayslipReference()

	/**
	 * The loonstrook call carries the configured loonheffingennummer in the employer block and copies no Payslip field into adHocData.
	 *
	 * @return void
	 */
	public function testGenerateLoonstrookCarriesTheLoonheffingennummerAndNoPayslipValues(): void {
		$documentService = $this->fakeDocumentService();
		[$service]       = $this->service(
			['Employee' => [$this->employee()], 'Payslip' => [$this->payslip()]],
			documentService: $documentService,
			configuredTemplateId: 'T1'
		);

		$service->generateLoonstrook('payslip-1', 'admin');

		$adHoc = $documentService->calls[0]['options']['adHocData'];
		self::assertSame('000000000L01', $adHoc['employer']['loonheffingennummer']);
		self::assertSame(['employer', 'document'], array_keys($adHoc));
		foreach (array_keys($this->payslip()) as $field) {
			self::assertArrayNotHasKey($field, $adHoc['document'], $field . ' was copied into adHocData');
		}
	}//end testGenerateLoonstrookCarriesTheLoonheffingennummerAndNoPayslipValues()

	/**
	 * @return void
	 */
	public function testGenerateLoonstrookIsIdempotentPerPayslipNotPerEmployee(): void {
		$payslips = [
			$this->payslip(['id' => 'payslip-1', 'period' => '2026-05']),
			$this->payslip(['id' => 'payslip-2', 'period' => '2026-06']),
		];
		[$service, , $fileService] = $this->service(
			['Employee' => [$this->employee()], 'Payslip' => $payslips],
			configuredTemplateId: 'T1'
		);

		$first = $service->generateLoonstrook('payslip-1');
		$second = $service->generateLoonstrook('payslip-1');
		$third = $service->generateLoonstrook('payslip-2');

		$this->assertSame('generated', $first['status']);
		$this->assertSame('already-generated', $second['status']);
		$this->assertSame('generated', $third['status']);
		// The null-contractId employee-level fallback does NOT collapse two
		// payslips of the same employee (design.md D4).
		$this->assertCount(2, $fileService->calls);

	}//end testGenerateLoonstrookIsIdempotentPerPayslipNotPerEmployee()

	/**
	 * @return void
	 */
	public function testGenerateLoonstrookFailsWhenPayslipIdIsBlank(): void {
		[$service] = $this->service();

		$result = $service->generateLoonstrook('');

		$this->assertSame('failed', $result['status']);

	}//end testGenerateLoonstrookFailsWhenPayslipIdIsBlank()

	/**
	 * @return void
	 */
	public function testGenerateLoonstrookFailsWhenPayslipDoesNotExist(): void {
		[$service] = $this->service(['Employee' => [$this->employee()]]);

		$result = $service->generateLoonstrook('missing-payslip');

		$this->assertSame('failed', $result['status']);

	}//end testGenerateLoonstrookFailsWhenPayslipDoesNotExist()

	/**
	 * hrmq#99 hole #1: a loonstrook `GeneratedDocument` inherits a legal hold
	 * when its source Payslip is currently under active OpenRegister
	 * retention.
	 *
	 * @return void
	 */
	public function testGenerateLoonstrookInheritsLegalHoldWhenSourcePayslipIsRetained(): void {
		$retentionGuard = $this->createMock(PayrollRetentionGuardService::class);
		$retentionGuard->method('isUnderActiveRetention')->willReturn(true);
		$retentionGuard->expects($this->once())
			->method('inheritLegalHold')
			->with($this->anything(), 'HrGeneratedDocument', $this->stringContains('payslip-1'))
			->willReturn(true);

		[$service] = $this->service(
			['Employee' => [$this->employee()], 'Payslip' => [$this->payslip()]],
			configuredTemplateId: 'T1',
			retentionGuard: $retentionGuard
		);

		$result = $service->generateLoonstrook('payslip-1');

		$this->assertSame('generated', $result['status']);

	}//end testGenerateLoonstrookInheritsLegalHoldWhenSourcePayslipIsRetained()

	/**
	 * hrmq#99 hole #1: no hold is inherited when the source Payslip is NOT
	 * under active retention.
	 *
	 * @return void
	 */
	public function testGenerateLoonstrookDoesNotInheritHoldWhenSourceNotRetained(): void {
		$retentionGuard = $this->createMock(PayrollRetentionGuardService::class);
		$retentionGuard->method('isUnderActiveRetention')->willReturn(false);
		$retentionGuard->expects($this->never())->method('inheritLegalHold');

		[$service] = $this->service(
			['Employee' => [$this->employee()], 'Payslip' => [$this->payslip()]],
			configuredTemplateId: 'T1',
			retentionGuard: $retentionGuard
		);

		$result = $service->generateLoonstrook('payslip-1');

		$this->assertSame('generated', $result['status']);

	}//end testGenerateLoonstrookDoesNotInheritHoldWhenSourceNotRetained()

	// -- payslip-pdf-docudesk: jaaropgaaf ------------------------------------

	/**
	 * @return void
	 */
	public function testGenerateJaaropgaafAggregatesMultiplePayslipsInTheYearWithZvwModeFilterAndYearBoundary(): void {
		$documentService = $this->fakeDocumentService();
		$payslips = [
			$this->payslip(['id' => 'ps-1', 'period' => '2026-01', 'grossPay' => 3800.0, 'loonheffing' => 1102.0, 'nettoPay' => 2698.0, 'zvw' => 70.0, 'zvwMode' => 'werkgeversheffing']),
			$this->payslip(['id' => 'ps-2', 'period' => '2026-02', 'grossPay' => 3800.0, 'loonheffing' => 1102.0, 'nettoPay' => 2698.0, 'zvw' => 65.0, 'zvwMode' => 'inhouding']),
			$this->payslip(['id' => 'ps-3', 'period' => '2026-03', 'grossPay' => 4000.0, 'loonheffing' => 1180.0, 'nettoPay' => 2820.0]),
			$this->payslip(['id' => 'ps-old', 'period' => '2025-12', 'grossPay' => 9999.0, 'loonheffing' => 9999.0, 'nettoPay' => 9999.0]),
		];
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()], 'Payslip' => $payslips],
			documentService: $documentService,
			configuredTemplateId: 'T1'
		);

		$result = $service->generateJaaropgaaf('emp-1', 2026);

		$this->assertSame('generated', $result['status']);

		$jgSaves = $this->savedFor($fake, 'Jaaropgaaf');
		$this->assertCount(1, $jgSaves);
		$jaaropgaaf = $jgSaves[0];
		$this->assertSame(11600.0, $jaaropgaaf['totalGrossPay']);
		$this->assertSame(3384.0, $jaaropgaaf['totalLoonheffing']);
		// werkgeversheffing (70.0) excluded; only inhouding (65.0) summed.
		$this->assertSame(65.0, $jaaropgaaf['totalZvwWithheld']);
		$this->assertSame(3, $jaaropgaaf['payPeriodCount']);
		$this->assertNull($jaaropgaaf['verrekendeArbeidskorting']);

		$call = $documentService->calls[0];
		$this->assertSame(
			[
				['register' => 'humaniq', 'schema' => 'Employee', 'id' => 'emp-1'],
				['register' => 'humaniq', 'schema' => 'Jaaropgaaf', 'id' => (string)$jaaropgaaf['id']],
			],
			$call['dataRefs']
		);

	}//end testGenerateJaaropgaafAggregatesMultiplePayslipsInTheYearWithZvwModeFilterAndYearBoundary()

	/**
	 * payroll-period-edge-cases D6: a July switch gives a full-year
	 * statement. Six months of opening balance from the previous package
	 * plus six humaniq payslips make twelve periods, and the statement says
	 * it includes the balance and where it came from. Another year's balance
	 * is not counted.
	 *
	 * @return void
	 */
	public function testGenerateJaaropgaafAddsTheOpeningBalanceOfTheYear(): void {
		$payslips = [];
		foreach (['07', '08', '09', '10', '11', '12'] as $month) {
			$payslips[] = $this->payslip(['id' => 'ps-' . $month, 'period' => '2026-' . $month, 'grossPay' => 4000.0, 'loonheffing' => 1000.0, 'nettoPay' => 2900.0, 'zvw' => 100.0, 'zvwMode' => 'inhouding', 'vakantiegeldReserved' => 320.0]);
		}

		$balances = [
			['id' => 'ob-2025', 'employeeId' => 'emp-1', 'administrationId' => 'ADM-001', 'year' => 2025, 'grossWage' => 99999.0, 'loonheffing' => 99999.0, 'payPeriodCount' => 12, 'source' => 'Older package'],
			['id' => 'ob-2026', 'employeeId' => 'emp-1', 'administrationId' => 'ADM-001', 'year' => 2026, 'lastPeriodInPrevious' => '2026-06', 'grossWage' => 22800.0, 'loonheffing' => 5400.0, 'zvwWithheld' => 550.0, 'vakantiegeldReserved' => 1824.0, 'pensionContribution' => 600.0, 'payPeriodCount' => 6, 'source' => 'Vorig pakket'],
		];
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()], 'Payslip' => $payslips, 'PayrollOpeningBalance' => $balances],
			documentService: $this->fakeDocumentService(),
			configuredTemplateId: 'T1'
		);

		self::assertSame('generated', $service->generateJaaropgaaf('emp-1', 2026)['status']);

		$jaaropgaaf = $this->savedFor($fake, 'Jaaropgaaf')[0];
		self::assertSame(12, $jaaropgaaf['payPeriodCount']);
		self::assertSame(22800.0 + 24000.0, $jaaropgaaf['totalGrossPay']);
		self::assertSame(5400.0 + 6000.0, $jaaropgaaf['totalLoonheffing']);
		self::assertSame(550.0 + 600.0, $jaaropgaaf['totalZvwWithheld']);
		self::assertSame(1824.0 + 1920.0, $jaaropgaaf['totalVakantiegeldReserved']);
		self::assertSame(600.0, $jaaropgaaf['totalPensionContribution']);
		// The previous package's net pay is not part of the balance.
		self::assertSame(17400.0, $jaaropgaaf['totalNettoPay']);
		self::assertTrue($jaaropgaaf['includesOpeningBalance']);
		self::assertSame('Vorig pakket', $jaaropgaaf['openingBalanceSource']);
	}//end testGenerateJaaropgaafAddsTheOpeningBalanceOfTheYear()

	/**
	 * The spec's July switch: 22800.00 brought over for January to June and
	 * six humaniq payslips of 3800.00 make a 45600.00 statement over twelve
	 * periods that says it includes the opening balance.
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md
	 *
	 * @return void
	 */
	public function testAJulySwitchGivesAFullYearStatement(): void {
		$payslips = [];
		foreach (['07', '08', '09', '10', '11', '12'] as $month) {
			$payslips[] = $this->payslip(['id' => 'ps-' . $month, 'period' => '2026-' . $month, 'grossPay' => 3800.0]);
		}

		$balance = ['id' => 'ob-2026', 'employeeId' => 'emp-1', 'administrationId' => 'ADM-001', 'year' => 2026, 'lastPeriodInPrevious' => '2026-06', 'grossWage' => 22800.0, 'payPeriodCount' => 6, 'source' => 'Vorig pakket'];
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()], 'Payslip' => $payslips, 'PayrollOpeningBalance' => [$balance]],
			documentService: $this->fakeDocumentService(),
			configuredTemplateId: 'T1'
		);

		self::assertSame('generated', $service->generateJaaropgaaf('emp-1', 2026)['status']);

		$jaaropgaaf = $this->savedFor($fake, 'Jaaropgaaf')[0];
		self::assertSame(45600.0, $jaaropgaaf['totalGrossPay']);
		self::assertSame(12, $jaaropgaaf['payPeriodCount']);
		self::assertTrue($jaaropgaaf['includesOpeningBalance']);
		self::assertSame('Vorig pakket', $jaaropgaaf['openingBalanceSource']);
	}//end testAJulySwitchGivesAFullYearStatement()

	/**
	 * @return void
	 */
	public function testGenerateJaaropgaafReaggregationUpdatesTheExistingObjectRatherThanDuplicating(): void {
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()], 'Payslip' => [$this->payslip(['id' => 'ps-1', 'period' => '2026-01'])]],
			configuredTemplateId: 'T1'
		);

		$first = $service->generateJaaropgaaf('emp-1', 2026);
		$this->assertSame('generated', $first['status']);

		// A new 2026 payslip lands after the first jaaropgaaf was generated.
		$fake->saveObject($this->payslip(['id' => 'ps-2', 'period' => '2026-02', 'grossPay' => 4000.0]), new ObjectSaveOptions(target: new ObjectFindTarget(schema: 'Payslip'), uuid: 'ps-2'));

		$second = $service->generateJaaropgaaf('emp-1', 2026);
		// The document itself no-ops (same jaaropgaafId, already generated,
		// design.md Risks); the aggregate is still refreshed either way.
		$this->assertSame('already-generated', $second['status']);

		$jgSaves = $this->savedFor($fake, 'Jaaropgaaf');
		$ids = array_unique(array_column($jgSaves, 'id'));
		$this->assertCount(1, $ids, 'exactly one Jaaropgaaf object exists for (employee, year)');

		$final = end($jgSaves);
		$this->assertSame(7800.0, $final['totalGrossPay']);
		$this->assertSame(2, $final['payPeriodCount']);

	}//end testGenerateJaaropgaafReaggregationUpdatesTheExistingObjectRatherThanDuplicating()

	/**
	 * @return void
	 */
	public function testGenerateJaaropgaafFailsClosedWhenEmployeeHasNoPayslipsInTheYear(): void {
		[$service, $fake] = $this->service(['Employee' => [$this->employee()]], configuredTemplateId: 'T1');

		$result = $service->generateJaaropgaaf('emp-1', 2026);

		$this->assertSame('failed', $result['status']);
		$this->assertCount(0, $this->savedFor($fake, 'Jaaropgaaf'));
		$this->assertCount(0, $this->savedFor($fake, 'HrGeneratedDocument'));

	}//end testGenerateJaaropgaafFailsClosedWhenEmployeeHasNoPayslipsInTheYear()

	/**
	 * hrmq#99 hole #1, jaaropgaaf variant: the aggregate's `GeneratedDocument`
	 * inherits a legal hold when ANY Payslip it aggregates is currently under
	 * active OpenRegister retention.
	 *
	 * @return void
	 */
	public function testGenerateJaaropgaafInheritsLegalHoldWhenAnyAggregatedPayslipIsRetained(): void {
		$retentionGuard = $this->createMock(PayrollRetentionGuardService::class);
		$retentionGuard->method('isUnderActiveRetention')->willReturn(true);
		$retentionGuard->expects($this->once())
			->method('inheritLegalHold')
			->with($this->anything(), 'HrGeneratedDocument', $this->stringContains('2026'))
			->willReturn(true);

		[$service] = $this->service(
			['Employee' => [$this->employee()], 'Payslip' => [$this->payslip(['id' => 'ps-1', 'period' => '2026-01'])]],
			configuredTemplateId: 'T1',
			retentionGuard: $retentionGuard
		);

		$result = $service->generateJaaropgaaf('emp-1', 2026);

		$this->assertSame('generated', $result['status']);

	}//end testGenerateJaaropgaafInheritsLegalHoldWhenAnyAggregatedPayslipIsRetained()

	// -- payslip-pdf-docudesk: occ backlog + usage guards --------------------

	/**
	 * @return void
	 */
	public function testGenerateBacklogLoonstrookProcessesPayslipsLackingAnActiveDocumentNarrowedByPeriod(): void {
		$rows = [
			'Employee' => [$this->employee()],
			'Payslip' => [
				$this->payslip(['id' => 'ps-may-1', 'period' => '2026-05']),
				$this->payslip(['id' => 'ps-may-2', 'period' => '2026-05']),
				$this->payslip(['id' => 'ps-jun-1', 'period' => '2026-06']),
			],
			'HrGeneratedDocument' => [
				['id' => 'gd-existing', 'documentType' => 'loonstrook', 'employeeId' => 'emp-1', 'payslipId' => 'ps-may-1', 'status' => 'generated'],
			],
		];
		[$service] = $this->service($rows, configuredTemplateId: 'T1');

		$results = $service->generateBacklog('loonstrook', null, '2026-05', null);

		// Only the two 2026-05 payslips are in scope; 2026-06 is excluded.
		$this->assertCount(2, $results);
		$statuses = array_column($results, 'status');
		$this->assertContains('already-generated', $statuses);
		$this->assertContains('generated', $statuses);

	}//end testGenerateBacklogLoonstrookProcessesPayslipsLackingAnActiveDocumentNarrowedByPeriod()

	/**
	 * @return void
	 */
	public function testGenerateBacklogJaaropgaafAggregatesAndRendersPerEmployeeWithPayslipsInTheYear(): void {
		$rows = [
			'Employee' => [$this->employee(), $this->employee(['id' => 'emp-2', 'employeeNumber' => 'EMP-0002'])],
			'Payslip' => [
				$this->payslip(['id' => 'ps-1', 'employeeId' => 'emp-1', 'period' => '2026-01']),
				$this->payslip(['id' => 'ps-2', 'employeeId' => 'emp-2', 'period' => '2025-01']),
			],
		];
		[$service, $fake] = $this->service($rows, configuredTemplateId: 'T1');

		$results = $service->generateBacklog('jaaropgaaf', null, null, '2026');

		// Only emp-1 has a 2026 payslip; emp-2's payslip is in 2025.
		$this->assertCount(1, $results);
		$this->assertSame('emp-1', $results[0]['employeeId']);
		$this->assertSame('generated', $results[0]['status']);
		$this->assertCount(1, $this->savedFor($fake, 'Jaaropgaaf'));

	}//end testGenerateBacklogJaaropgaafAggregatesAndRendersPerEmployeeWithPayslipsInTheYear()

	/**
	 * @return void
	 */
	public function testGenerateBacklogRefusesJaaropgaafWithoutYear(): void {
		[$service] = $this->service();

		$results = $service->generateBacklog('jaaropgaaf', null, null, null);

		$this->assertCount(1, $results);
		$this->assertSame('usage-error', $results[0]['status']);

	}//end testGenerateBacklogRefusesJaaropgaafWithoutYear()

	/**
	 * @return void
	 */
	public function testGenerateBacklogRefusesPeriodWithANonLoonstrookType(): void {
		[$service] = $this->service();

		$results = $service->generateBacklog('arbeidsovereenkomst', null, '2026-05', null);

		$this->assertCount(1, $results);
		$this->assertSame('usage-error', $results[0]['status']);

	}//end testGenerateBacklogRefusesPeriodWithANonLoonstrookType()

	/**
	 * @return void
	 */
	public function testGenerateBacklogRefusesYearWithANonJaaropgaafType(): void {
		[$service] = $this->service();

		$results = $service->generateBacklog('loonstrook', null, null, '2026');

		$this->assertCount(1, $results);
		$this->assertSame('usage-error', $results[0]['status']);

	}//end testGenerateBacklogRefusesYearWithANonJaaropgaafType()

	/**
	 * The contract backlog skips unwritten contracts, other employees'
	 * contracts and contracts without an id.
	 *
	 * @return void
	 */
	public function testGenerateBacklogSkipsUnwrittenForeignAndIdlessContracts(): void {
		$rows = [
			'Employee' => [$this->employee(), $this->employee(['id' => 'emp-2', 'employeeNumber' => 'EMP-0002'])],
			'EmploymentContract' => [
				$this->contract(['id' => 'contract-1']),
				$this->contract(['id' => 'contract-unwritten', 'writtenContract' => false]),
				$this->contract(['id' => 'contract-2', 'employeeId' => 'emp-2']),
				$this->contract(['id' => '']),
			],
		];
		[$service] = $this->service($rows, configuredTemplateId: 'T1');

		$forOne = $service->generateBacklog(null, 'emp-1');
		$this->assertSame(['contract-1'], array_column($forOne, 'contractId'));

		$all = $service->generateBacklog();
		$this->assertSame(['contract-1', 'contract-2'], array_column($all, 'contractId'));
	}//end testGenerateBacklogSkipsUnwrittenForeignAndIdlessContracts()

	/**
	 * The loonstrook backlog narrowed to one employee skips other employees'
	 * payslips and payslips without an id.
	 *
	 * @return void
	 */
	public function testGenerateBacklogLoonstrookSkipsOtherEmployeesAndIdlessPayslips(): void {
		$rows = [
			'Employee' => [$this->employee(), $this->employee(['id' => 'emp-2', 'employeeNumber' => 'EMP-0002'])],
			'Payslip' => [
				$this->payslip(['id' => 'ps-1']),
				$this->payslip(['id' => 'ps-2', 'employeeId' => 'emp-2']),
				$this->payslip(['id' => '']),
			],
		];
		[$service] = $this->service($rows, configuredTemplateId: 'T1');

		$results = $service->generateBacklog('loonstrook', 'emp-1');

		$this->assertCount(1, $results);
		$this->assertSame('generated', $results[0]['status']);
	}//end testGenerateBacklogLoonstrookSkipsOtherEmployeesAndIdlessPayslips()

	/**
	 * A backlog whose payslips cannot be read generates nothing.
	 *
	 * @return void
	 */
	public function testGenerateBacklogLoonstrookWithAnUnreadableRegisterGeneratesNothing(): void {
		[$service, $fake] = $this->service(['Payslip' => [$this->payslip()]], configuredTemplateId: 'T1');
		$fake->findAllFails = ['Payslip'];

		$this->assertSame([], $service->generateBacklog('loonstrook'));
		$this->assertSame([], $fake->saved);
	}//end testGenerateBacklogLoonstrookWithAnUnreadableRegisterGeneratesNothing()


	/**
	 * When the generated document cannot be re-read as an entity, no hold
	 * is inherited even though the source payslip is retained.
	 *
	 * @return void
	 */
	public function testAVanishedGeneratedDocumentInheritsNoHold(): void {
		$retentionGuard = $this->createMock(PayrollRetentionGuardService::class);
		$retentionGuard->method('isUnderActiveRetention')->willReturn(true);
		$retentionGuard->expects($this->never())->method('inheritLegalHold');
		[$service, $fake] = $this->service(['Employee' => [$this->employee()], 'Payslip' => [$this->payslip(['id' => 'ps-1', 'period' => '2026-01'])]], configuredTemplateId: 'T1', retentionGuard: $retentionGuard);
		$fake->findMisses = ['HrGeneratedDocument'];

		$this->assertSame('generated', $service->generateLoonstrook('ps-1')['status']);
		$this->assertSame('generated', $service->generateJaaropgaaf('emp-1', 2026)['status']);
	}//end testAVanishedGeneratedDocumentInheritsNoHold()

	/**
	 * A failing entity read is treated as not found: no retention is checked.
	 *
	 * @return void
	 */
	public function testAFailingEntityReadInheritsNoHold(): void {
		$retentionGuard = $this->createMock(PayrollRetentionGuardService::class);
		$retentionGuard->expects($this->never())->method('isUnderActiveRetention');
		$retentionGuard->expects($this->never())->method('inheritLegalHold');
		[$service, $fake] = $this->service(['Employee' => [$this->employee()], 'Payslip' => [$this->payslip()]], configuredTemplateId: 'T1', retentionGuard: $retentionGuard);
		$fake->findFails = ['Payslip'];

		$this->assertSame('generated', $service->generateLoonstrook('payslip-1')['status']);
	}//end testAFailingEntityReadInheritsNoHold()

	/**
	 * An outcome without a generated document has nothing to hold, so
	 * retention is never consulted for it.
	 *
	 * @return void
	 */
	public function testAnOutcomeWithoutADocumentInheritsNoHold(): void {
		$retentionGuard = $this->createMock(PayrollRetentionGuardService::class);
		$retentionGuard->expects($this->never())->method('isUnderActiveRetention');
		$retentionGuard->expects($this->never())->method('inheritLegalHold');
		[$service, $fake] = $this->service(['Payslip' => [$this->payslip()]], retentionGuard: $retentionGuard);
		$outcome = ['status' => 'failed', 'generatedDocumentId' => null];

		(new \ReflectionMethod(HrDocumentService::class, 'inheritRetentionIfSourceHeld'))->invoke($service, $outcome, 'Payslip', 'payslip-1', 'Payslip payslip-1');
		(new \ReflectionMethod(HrDocumentService::class, 'inheritRetentionIfAnyPayslipHeld'))->invoke($service, $outcome, 'emp-1', 2026);

		$this->assertSame([], $fake->saved);
	}//end testAnOutcomeWithoutADocumentInheritsNoHold()

	/**
	 * Backlog selection: two permanent written contracts (one already
	 * documented) and one temporary contract -> exactly one new
	 * arbeidsovereenkomst, for the undocumented permanent contract.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-docudesk-documents/spec.md
	 */
	public function testTheBacklogGeneratesOnlyTheUndocumentedPermanentContract(): void {
		$documentService = $this->fakeDocumentService();
		$rows = [
			'Employee' => [
				$this->employee(),
				$this->employee(['id' => 'emp-2', 'employeeNumber' => 'EMP-0002']),
				$this->employee(['id' => 'emp-3', 'employeeNumber' => 'EMP-0003']),
			],
			'EmploymentContract' => [
				$this->contract(['id' => 'contract-1', 'employeeId' => 'emp-1']),
				$this->contract(['id' => 'contract-2', 'employeeId' => 'emp-2']),
				$this->contract(['id' => 'contract-3', 'employeeId' => 'emp-3', 'type' => 'temporary']),
			],
			'HrGeneratedDocument' => [
				['id' => 'gd-existing', 'documentType' => 'arbeidsovereenkomst', 'employeeId' => 'emp-1', 'contractId' => 'contract-1', 'status' => 'generated'],
			],
		];
		[$service] = $this->service($rows, documentService: $documentService, configuredTemplateId: 'T1');

		$results = $service->generateBacklog();

		$generated = array_values(array_filter($results, static fn (array $r): bool => $r['status'] === 'generated'));
		$this->assertCount(1, $generated, 'exactly one new arbeidsovereenkomst');
		$this->assertSame('contract-2', $generated[0]['contractId']);
		$this->assertCount(1, $documentService->calls, 'docudesk renders once');
		$this->assertNotContains('contract-3', array_column($results, 'contractId'), 'the temporary contract is not selected');

	}//end testTheBacklogGeneratesOnlyTheUndocumentedPermanentContract()

	/**
	 * Loonstrook backlog by period: three 2026-05 payslips (one documented)
	 * and two 2026-06 ones -> exactly the two undocumented 2026-05 payslips
	 * get a new loonstrook.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-docudesk-documents/spec.md
	 */
	public function testTheLoonstrookBacklogForAPeriodGeneratesItsUndocumentedPayslips(): void {
		$documentService = $this->fakeDocumentService();
		$rows = [
			'Employee' => [$this->employee()],
			'Payslip' => [
				$this->payslip(['id' => 'ps-may-1', 'period' => '2026-05']),
				$this->payslip(['id' => 'ps-may-2', 'period' => '2026-05']),
				$this->payslip(['id' => 'ps-may-3', 'period' => '2026-05']),
				$this->payslip(['id' => 'ps-jun-1', 'period' => '2026-06']),
				$this->payslip(['id' => 'ps-jun-2', 'period' => '2026-06']),
			],
			'HrGeneratedDocument' => [
				['id' => 'gd-existing', 'documentType' => 'loonstrook', 'employeeId' => 'emp-1', 'payslipId' => 'ps-may-1', 'status' => 'generated'],
			],
		];
		[$service, $fake] = $this->service($rows, documentService: $documentService, configuredTemplateId: 'T1');

		$results = $service->generateBacklog('loonstrook', null, '2026-05', null);

		$this->assertCount(2, array_filter($results, static fn (array $r): bool => $r['status'] === 'generated'));
		$this->assertCount(2, $documentService->calls, 'docudesk renders the two undocumented payslips only');
		$rendered = [];
		foreach ($documentService->calls as $call) {
			$rendered[] = $call['dataRefs'][1]['id'];
		}

		sort($rendered);
		$this->assertSame(['ps-may-2', 'ps-may-3'], $rendered, 'the 2026-06 payslips are not selected');

	}//end testTheLoonstrookBacklogForAPeriodGeneratesItsUndocumentedPayslips()

	/**
	 * Instance without docudesk: the backlog runs without an exception and
	 * every attempt is recorded skipped-no-docudesk (the command maps that to
	 * exit 0: DocumentsGenerateCommandTest::testCleanOutcomesExitZero).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-docudesk-documents/spec.md
	 */
	public function testTheBacklogWithoutDocudeskRecordsEveryAttemptSkipped(): void {
		$rows = [
			'Employee' => [$this->employee(), $this->employee(['id' => 'emp-2', 'employeeNumber' => 'EMP-0002'])],
			'EmploymentContract' => [
				$this->contract(['id' => 'contract-1', 'employeeId' => 'emp-1']),
				$this->contract(['id' => 'contract-2', 'employeeId' => 'emp-2']),
			],
		];
		[$service, $fake, $fileService] = $this->service($rows, docudeskInstalled: false);

		$results = $service->generateBacklog();

		$this->assertCount(2, $results);
		$this->assertSame(['skipped-no-docudesk', 'skipped-no-docudesk'], array_column($results, 'status'));
		$this->assertSame(['skipped-no-docudesk', 'skipped-no-docudesk'], array_column($this->savedFor($fake, 'HrGeneratedDocument'), 'status'));
		$this->assertCount(0, $fileService->calls);

	}//end testTheBacklogWithoutDocudeskRecordsEveryAttemptSkipped()

	/**
	 * Per-type subject refs: the loonstrook pairs Employee with its Payslip,
	 * the jaaropgaaf pairs Employee with its Jaaropgaaf, and neither carries
	 * an EmploymentContract ref.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-docudesk-documents/spec.md
	 */
	public function testEachTypePairsTheEmployeeWithItsOwnSubject(): void {
		$documentService = $this->fakeDocumentService();
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'Payslip' => [$this->payslip(['id' => 'ps-1', 'period' => '2026-01'])],
			],
			documentService: $documentService,
			configuredTemplateId: 'T1'
		);

		$this->assertSame('generated', $service->generateLoonstrook('ps-1', 'admin')['status']);
		$this->assertSame('generated', $service->generateJaaropgaaf('emp-1', 2026)['status']);
		$this->assertCount(2, $documentService->calls);

		$employeeRef = ['register' => 'humaniq', 'schema' => 'Employee', 'id' => 'emp-1'];
		$this->assertSame([$employeeRef, ['register' => 'humaniq', 'schema' => 'Payslip', 'id' => 'ps-1']], $documentService->calls[0]['dataRefs']);

		$jaaropgaafId = $this->savedFor($fake, 'Jaaropgaaf')[0]['id'];
		$refs = $documentService->calls[1]['dataRefs'];
		$this->assertSame($employeeRef, $refs[0]);
		$this->assertSame('Jaaropgaaf', $refs[1]['schema']);
		$this->assertSame($jaaropgaafId, $refs[1]['id'], 'the jaaropgaaf ref names the aggregated Jaaropgaaf object');
		$this->assertCount(2, $refs);

		foreach ($documentService->calls as $call) {
			$this->assertNotContains('EmploymentContract', array_column($call['dataRefs'], 'schema'));
		}

	}//end testEachTypePairsTheEmployeeWithItsOwnSubject()

}//end class
