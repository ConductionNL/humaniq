<?php

/**
 * HrDocumentSigningService tests
 *
 * Signing a generated HR document through filinq: signers follow the
 * document type, one request at a time, and a completed contract signature
 * marks the contract as written (people-esign-hr-documents D2, D3, D5).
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
 * @spec openspec/specs/hr-document-signing/spec.md#REQ-HDS-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\FilinqSigningGateway;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\HrDocumentSigningService;
use OCA\Humaniq\Service\OfferSigningRecoveryService;
use OCA\Humaniq\Service\OrgResolutionService;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use OCA\Humaniq\Tests\Unit\Support\FakeSchemaMapper;
use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Request and sync signatures on generated HR documents.
 */
class HrDocumentSigningServiceTest extends TestCase {

	/**
	 * The employee's id.
	 *
	 * @var string
	 */
	private const EMPLOYEE = '5a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';

	/**
	 * The contract's id.
	 *
	 * @var string
	 */
	private const CONTRACT = '6b2c3d4e-5f6a-4b7c-9d8e-0f1a2b3c4d5e';

	/**
	 * The register double.
	 *
	 * @var FakeObjectStore
	 */
	private FakeObjectStore $store;

	/**
	 * The filinq signing double.
	 *
	 * @var object
	 */
	public object $signing;

	/**
	 * Seed an administration with a signatory, Sanne de Boer and her contract.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = new FakeObjectStore();
		$this->store->seed('hrAdministration', 'adm-1', ['administrationId' => 'ADM-001', 'name' => 'Voorbeeld BV', 'signatoryUserId' => 'directie']);
		$this->store->seed('Employee', self::EMPLOYEE, ['firstName' => 'Sanne', 'lastName' => 'de Boer', 'nextcloudUserId' => 's.deboer', 'administrationId' => 'ADM-001']);
		$this->store->seed('EmploymentContract', self::CONTRACT, ['employeeId' => self::EMPLOYEE, 'contractType' => 'onbepaald', 'writtenContract' => false, 'hoursPerWeek' => 36]);
		$this->signing = new class {

			/**
			 * The raised requests.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $created = [];

			/**
			 * The status getRequest() answers.
			 *
			 * @var string
			 */
			public string $status = 'PENDING';

			/**
			 * The message createRequest() throws with, if any.
			 *
			 * @var string|null
			 */
			public ?string $createFails = null;

			/**
			 * Whether getRequest() throws.
			 *
			 * @var bool
			 */
			public bool $readFails = false;

			/**
			 * Mirror of filinq's SigningService::createRequest().
			 *
			 * @param array<string, mixed> $data The request.
			 *
			 * @return array<string, mixed>
			 */
			public function createRequest(array $data): array {
				if ($this->createFails !== null) {
					throw new \RuntimeException($this->createFails);
				}

				$this->created[] = $data;
				return ['id' => 'req-' . count($this->created), 'status' => 'PENDING'];
			}//end createRequest()

			/**
			 * Mirror of filinq's SigningService::getRequest().
			 *
			 * @param string $requestId The request id.
			 *
			 * @return array<string, mixed>
			 */
			public function getRequest(string $requestId): array {
				if ($this->readFails === true) {
					throw new \RuntimeException('filinq unreachable');
				}

				return ['id' => $requestId, 'status' => $this->status];
			}//end getRequest()

			/**
			 * Mirror of filinq's SigningService::listRequests(): no orphan to recover.
			 *
			 * @param string $status   The status filter.
			 * @param bool   $includeAll Whether to include every request.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function listRequests(string $status = '', bool $includeAll = false): array {
				return [];
			}//end listRequests()

		};
	}//end setUp()

	/**
	 * A generated document of a type.
	 *
	 * @param string               $type   The document type.
	 * @param array<string, mixed> $fields Extra fields.
	 *
	 * @return array<string, mixed>
	 */
	private function document(string $type, array $fields=[]): array {
		$document = array_merge(['documentType' => $type, 'employeeId' => self::EMPLOYEE, 'contractId' => self::CONTRACT, 'status' => 'generated', 'filePath' => 'humaniq/doc-1/' . $type . '.pdf'], $fields);
		$this->store->seed('HrGeneratedDocument', 'doc-1', $document);
		return array_merge($document, ['id' => 'doc-1']);
	}//end document()

	/**
	 * The service over filinq installed or not.
	 *
	 * @param bool $filinq Whether filinq is installed.
	 *
	 * @return HrDocumentSigningService
	 */
	private function service(bool $filinq=true): HrDocumentSigningService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$settings->method('getOfferSigningDeadlineDays')->willReturn(14);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $filinq === true && $app === 'filinq');
		$files = new class {

			/**
			 * Mirror of OpenRegister's FileService::getFile().
			 *
			 * @param mixed      $object The object id.
			 * @param string|int $file   The file name.
			 *
			 * @return object|null
			 */
			public function getFile(mixed $object=null, string|int $file=''): ?object {
				if ($file === 'unreadable.pdf') {
					throw new \RuntimeException('storage offline');
				}

				return ($object === 'doc-1' && str_ends_with((string)$file, '.pdf') === true) ? new class {

					/**
					 * The file id.
					 *
					 * @return int
					 */
					public function getId(): int {
						return 4711;
					}//end getId()

				} : null;
			}//end getFile()

		};
		$container = new FakeContainer([
			'OCA\OpenRegister\Service\ObjectService' => $this->store,
			'OCA\OpenRegister\Db\SchemaMapper' => new FakeSchemaMapper(),
			'OCA\OpenRegister\Service\FileService' => $files,
			'OCA\Filinq\Service\SigningService' => $this->signing,
		]);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(function (string $uid): ?IUser {
			$user = $this->createMock(IUser::class);
			$user->method('getDisplayName')->willReturn(ucfirst($uid));
			$user->method('getEMailAddress')->willReturn($uid . '@example.nl');
			return $user;
		});

		return new HrDocumentSigningService(
			signing: new FilinqSigningGateway(container: $container, appManager: $apps, recovery: new OfferSigningRecoveryService($users, new NullLogger()), logger: new NullLogger()),
			register: new HoursRegisterGateway(container: $container, settingsService: $settings, orgResolution: new OrgResolutionService()),
			container: $container,
			users: $users,
			settings: $settings
		);
	}//end service()

	/**
	 * Scenario: a new contract goes out for signing.
	 *
	 * @return void
	 */
	public function testANewContractGoesOutForSigning(): void {
		$outcome = $this->service()->requestSignature($this->document('arbeidsovereenkomst'), 'hr.adviseur');

		self::assertSame('requested', $outcome['status']);
		self::assertSame(['directie', 's.deboer'], array_column($this->signing->created[0]['signers'], 'userId'));
		self::assertSame([0, 1], array_column($this->signing->created[0]['signers'], 'order'));
		self::assertSame('4711', $this->signing->created[0]['documentFileId']);
		self::assertSame('doc-1', $this->signing->created[0]['correlationId']);

		$stored = $this->store->state->objects['HrGeneratedDocument']['doc-1'];
		self::assertSame('PENDING', $stored['signingStatus']);
		self::assertSame('req-1', $stored['signingRequestId']);
		self::assertSame('generated', $stored['status'], 'the save carries every other field');
		$stored = array_diff_key($stored, ['id' => true]);
		self::assertSame([], RegisterSchemaValidator::errors('HrGeneratedDocument', array_filter($stored, static fn ($v): bool => $v !== null)));
	}//end testANewContractGoesOutForSigning()

	/**
	 * Every outcome keeps its message, and the raised request its fields.
	 *
	 * @return void
	 */
	public function testTheOutcomesAndTheRequestFields(): void {
		$message = static fn (array $outcome): array => [$outcome['status'], $outcome['message']];
		self::assertSame(['refused', 'Alleen een gegenereerde arbeidsovereenkomst, werkgeversverklaring of getuigschrift kan worden ondertekend.'], $message($this->service()->requestSignature($this->document('getuigschrift', ['status' => 'concept']), 'hr.adviseur')));
		self::assertSame(['already-signed', 'Dit document is al ondertekend.'], $message($this->service()->requestSignature($this->document('getuigschrift', ['signingStatus' => 'COMPLETED']), 'hr.adviseur')));
		self::assertSame(['existing', 'Er loopt al een ondertekenverzoek voor dit document.'], $message($this->service()->requestSignature($this->document('getuigschrift', ['signingStatus' => 'PENDING']), 'hr.adviseur')));
		self::assertSame(['skipped-no-docudesk', 'De documentenapp is niet beschikbaar; er is niets verstuurd.'], $message($this->service(false)->requestSignature($this->document('getuigschrift'), 'hr.adviseur')));
		self::assertSame(['failed', 'Het opgeslagen PDF-bestand van dit document is niet gevonden. Genereer het document opnieuw.'], $message($this->service()->requestSignature($this->document('getuigschrift', ['filePath' => 'humaniq/doc-1/getuigschrift.docx']), 'hr.adviseur')));
		self::assertSame([], $this->signing->created);

		$outcome = $this->service()->requestSignature($this->document('getuigschrift'), 'hr.adviseur');
		self::assertSame(['requested', 'Het ondertekenverzoek is verstuurd.'], $message($outcome));
		$request = $this->signing->created[0];
		self::assertSame(['documentFileId', 'documentName', 'signatureLevel', 'signingMode', 'deadline', 'signers', 'sourceApp', 'subjectRegister', 'subjectSchema', 'subjectId', 'subjectLabel', 'externalReference', 'correlationId'], array_keys(array_intersect_key($request, array_flip(['documentFileId', 'documentName', 'signatureLevel', 'signingMode', 'deadline', 'signers', 'sourceApp', 'subjectRegister', 'subjectSchema', 'subjectId', 'subjectLabel', 'externalReference', 'correlationId']))));
		self::assertSame(['4711', 'getuigschrift.pdf', 'SES', 'sequential', 'hrmq', 'humaniq', 'HrGeneratedDocument', 'doc-1', 'doc-1', 'doc-1'], [$request['documentFileId'], $request['documentName'], $request['signatureLevel'], $request['signingMode'], $request['sourceApp'], $request['subjectRegister'], $request['subjectSchema'], $request['subjectId'], $request['externalReference'], $request['correlationId']]);
	}//end testTheOutcomesAndTheRequestFields()

	/**
	 * The raised request names the employee as its subject and each signer
	 * with display name, email and order.
	 *
	 * @return void
	 */
	public function testTheSubjectAndTheSignerRows(): void {
		$this->service()->requestSignature($this->document('arbeidsovereenkomst'), 'hr.adviseur');

		$request = $this->signing->created[0];
		self::assertSame('Sanne de Boer', $request['subjectLabel']);
		self::assertSame(
			[
				['userId' => 'directie', 'displayName' => 'Directie', 'email' => 'directie@example.nl', 'order' => 0],
				['userId' => 's.deboer', 'displayName' => 'S.deboer', 'email' => 's.deboer@example.nl', 'order' => 1],
			],
			$request['signers']
		);
	}//end testTheSubjectAndTheSignerRows()

	/**
	 * Scenario: a werkgeversverklaring needs only the employer; without a
	 * signatory the acting HR user signs for the employer.
	 *
	 * @return void
	 */
	public function testAnEmployerStatementNeedsOnlyTheEmployer(): void {
		$this->service()->requestSignature($this->document('werkgeversverklaring'), 'hr.adviseur');
		self::assertSame(['directie'], array_column($this->signing->created[0]['signers'], 'userId'));

		$this->store->seed('hrAdministration', 'adm-1', ['administrationId' => 'ADM-001', 'name' => 'Voorbeeld BV']);
		$this->service()->requestSignature($this->document('getuigschrift'), 'hr.adviseur');
		self::assertSame(['hr.adviseur'], array_column($this->signing->created[1]['signers'], 'userId'));
	}//end testAnEmployerStatementNeedsOnlyTheEmployer()

	/**
	 * Scenario: an employee without an account is told why.
	 *
	 * @return void
	 */
	public function testAnEmployeeWithoutAnAccountIsToldWhy(): void {
		$this->store->seed('Employee', self::EMPLOYEE, ['firstName' => 'Sanne', 'lastName' => 'de Boer', 'administrationId' => 'ADM-001']);
		$outcome = $this->service()->requestSignature($this->document('arbeidsovereenkomst'), 'hr.adviseur');

		self::assertSame('failed', $outcome['status']);
		self::assertSame([], $this->signing->created);
		self::assertSame('failed', $this->store->state->objects['HrGeneratedDocument']['doc-1']['signingStatus']);
		self::assertStringContainsString('no-nextcloud-user-for-employee', (string)$this->store->state->objects['HrGeneratedDocument']['doc-1']['errorMessage']);
	}//end testAnEmployeeWithoutAnAccountIsToldWhy()

	/**
	 * A payslip or annual statement is refused; without filinq nothing is raised.
	 *
	 * @return void
	 */
	public function testAPayslipIsRefusedAndWithoutFilinqNothingIsRaised(): void {
		foreach (['loonstrook', 'jaaropgaaf'] as $type) {
			self::assertSame('refused', $this->service()->requestSignature($this->document($type), 'hr.adviseur')['status'], $type);
		}

		self::assertSame('skipped-no-docudesk', $this->service(false)->requestSignature($this->document('getuigschrift'), 'hr.adviseur')['status']);
		self::assertSame('skipped-no-docudesk', $this->store->state->objects['HrGeneratedDocument']['doc-1']['signingStatus']);
		self::assertSame([], $this->signing->created);
	}//end testAPayslipIsRefusedAndWithoutFilinqNothingIsRaised()

	/**
	 * Scenario: a double click raises one request; after a decline a new one may.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hr-document-signing/spec.md#REQ-HDS-002
	 */
	public function testADoubleClickRaisesOneRequest(): void {
		$outcome = $this->service()->requestSignature($this->document('getuigschrift', ['signingStatus' => 'IN_PROGRESS', 'signingRequestId' => 'req-old']), 'hr.adviseur');
		self::assertSame('existing', $outcome['status']);
		self::assertSame('req-old', $outcome['signingRequestId']);
		self::assertSame([], $this->signing->created);

		$this->service()->requestSignature($this->document('getuigschrift', ['signingStatus' => 'DECLINED', 'signingRequestId' => 'req-old']), 'hr.adviseur');
		self::assertCount(1, $this->signing->created);

		self::assertSame('already-signed', $this->service()->requestSignature($this->document('getuigschrift', ['signingStatus' => 'COMPLETED']), 'hr.adviseur')['status']);
	}//end testADoubleClickRaisesOneRequest()

	/**
	 * Scenario: the unemployment-fund rate check reads the signature.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hr-document-signing/spec.md#REQ-HDS-003
	 */
	public function testACompletedContractIsMarkedWritten(): void {
		$this->document('arbeidsovereenkomst', ['signingStatus' => 'IN_PROGRESS', 'signingRequestId' => 'req-9']);
		$this->signing->status = 'COMPLETED';

		$results = $this->service()->syncSignatures(null);

		self::assertSame('synced', $results[0]['status']);
		$contract = $this->store->state->objects['EmploymentContract'][self::CONTRACT];
		self::assertTrue($contract['writtenContract']);
		self::assertSame(36, $contract['hoursPerWeek'], 'every other contract field is carried');
		$document = $this->store->state->objects['HrGeneratedDocument']['doc-1'];
		self::assertSame('COMPLETED', $document['signingStatus']);
		self::assertSame(gmdate('Y-m-d'), substr((string)$document['signingCompletedAt'], 0, 10));
	}//end testACompletedContractIsMarkedWritten()

	/**
	 * A declined request leaves the contract as it was.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hr-document-signing/spec.md#REQ-HDS-003
	 */
	public function testADeclinedContractChangesNothing(): void {
		$this->document('arbeidsovereenkomst', ['signingStatus' => 'PENDING', 'signingRequestId' => 'req-9']);
		$this->signing->status = 'DECLINED';

		$this->service()->syncSignatures('doc-1');

		self::assertFalse($this->store->state->objects['EmploymentContract'][self::CONTRACT]['writtenContract']);
		self::assertSame('DECLINED', $this->store->state->objects['HrGeneratedDocument']['doc-1']['signingStatus']);
		self::assertNull($this->store->state->objects['HrGeneratedDocument']['doc-1']['signingCompletedAt'] ?? null);
	}//end testADeclinedContractChangesNothing()

	/**
	 * A request filinq refuses is recorded as failed with filinq's reason.
	 *
	 * @return void
	 */
	public function testARefusedRequestIsRecordedAsFailed(): void {
		$this->signing->createFails = 'quota exceeded';

		$outcome = $this->service()->requestSignature($this->document('getuigschrift'), 'hr.adviseur');

		self::assertSame('failed', $outcome['status']);
		self::assertSame('Het ondertekenverzoek is mislukt: quota exceeded', $outcome['message']);
		$stored = $this->store->state->objects['HrGeneratedDocument']['doc-1'];
		self::assertSame('failed', $stored['signingStatus']);
		self::assertNull($stored['signingRequestId']);
	}//end testARefusedRequestIsRecordedAsFailed()

	/**
	 * A stored file that cannot be read is answered as a missing PDF; nothing is raised.
	 *
	 * @return void
	 */
	public function testAnUnreadableFileIsAMissingPdf(): void {
		$outcome = $this->service()->requestSignature($this->document('getuigschrift', ['filePath' => 'humaniq/doc-1/unreadable.pdf']), 'hr.adviseur');

		self::assertSame('failed', $outcome['status']);
		self::assertSame('Het opgeslagen PDF-bestand van dit document is niet gevonden. Genereer het document opnieuw.', $outcome['message']);
		self::assertSame([], $this->signing->created);
	}//end testAnUnreadableFileIsAMissingPdf()

	/**
	 * A sync skips a document without a request id, and every document while filinq is missing.
	 *
	 * @return void
	 */
	public function testASyncWithoutRequestOrFilinqIsSkipped(): void {
		$this->document('getuigschrift', ['signingStatus' => 'PENDING']);
		$results = $this->service()->syncSignatures('doc-1');
		self::assertSame('skipped', $results[0]['status']);
		self::assertSame('Geen ondertekenverzoek om te lezen, of de documentenapp is niet beschikbaar.', $results[0]['message']);

		$this->document('getuigschrift', ['signingStatus' => 'PENDING', 'signingRequestId' => 'req-9']);
		self::assertSame('skipped', $this->service(false)->syncSignatures('doc-1')[0]['status']);
		self::assertSame('PENDING', $this->store->state->objects['HrGeneratedDocument']['doc-1']['signingStatus']);
	}//end testASyncWithoutRequestOrFilinqIsSkipped()

	/**
	 * A request filinq cannot read or does not know leaves the status unchanged.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrUnknownRequestLeavesTheStatus(): void {
		$this->document('getuigschrift', ['signingStatus' => 'PENDING', 'signingRequestId' => 'req-9']);
		$this->signing->readFails = true;
		$results = $this->service()->syncSignatures(null);
		self::assertSame('not-found', $results[0]['status']);
		self::assertSame('Het ondertekenverzoek req-9 is niet gevonden; de status blijft ongewijzigd.', $results[0]['message']);

		$this->signing->readFails = false;
		$this->signing->status = '';
		self::assertSame('not-found', $this->service()->syncSignatures('doc-1')[0]['status']);
		self::assertSame('PENDING', $this->store->state->objects['HrGeneratedDocument']['doc-1']['signingStatus']);
	}//end testAnUnreadableOrUnknownRequestLeavesTheStatus()

	/**
	 * A completed non-contract document, a missing contract and an already-written contract write no contract.
	 *
	 * @return void
	 */
	public function testACompletedSignatureWritesNoContractWhenThereIsNoneToMark(): void {
		$this->signing->status = 'COMPLETED';
		$before = $this->store->state->objects['EmploymentContract'][self::CONTRACT];

		$this->document('getuigschrift', ['signingStatus' => 'PENDING', 'signingRequestId' => 'req-9']);
		self::assertSame('synced', $this->service()->syncSignatures('doc-1')[0]['status']);
		self::assertSame($before, $this->store->state->objects['EmploymentContract'][self::CONTRACT]);

		$this->document('arbeidsovereenkomst', ['signingStatus' => 'PENDING', 'signingRequestId' => 'req-9', 'contractId' => '7c3d4e5f-6a7b-4c8d-9e0f-1a2b3c4d5e6f']);
		self::assertSame('synced', $this->service()->syncSignatures('doc-1')[0]['status']);
		self::assertArrayNotHasKey('7c3d4e5f-6a7b-4c8d-9e0f-1a2b3c4d5e6f', $this->store->state->objects['EmploymentContract']);

		$this->store->seed('EmploymentContract', self::CONTRACT, ['employeeId' => self::EMPLOYEE, 'writtenContract' => true, 'hoursPerWeek' => 20]);
		$written = $this->store->state->objects['EmploymentContract'][self::CONTRACT];
		$this->document('arbeidsovereenkomst', ['signingStatus' => 'PENDING', 'signingRequestId' => 'req-9']);
		self::assertSame('synced', $this->service()->syncSignatures('doc-1')[0]['status']);
		self::assertSame($written, $this->store->state->objects['EmploymentContract'][self::CONTRACT]);
	}//end testACompletedSignatureWritesNoContractWhenThereIsNoneToMark()

}//end class
