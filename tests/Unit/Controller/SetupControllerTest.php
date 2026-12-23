<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Controller;

use OCA\Humaniq\Controller\SetupController;
use OCA\Humaniq\Service\DemoDataService;
use OCA\Humaniq\Service\Setup\SetupHealthCheck;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * ADR-042 / ADR-111 setup contract.
 *
 * The assertions here are about what the wizard can OBSERVE. A step the status
 * document never mentions resolves to `done: false` forever, and an optional
 * step that can never be marked done keeps the wizard open over every page —
 * so "the step is reported" and "a decision closes it" are the contract, not
 * incidental detail.
 */
class SetupControllerTest extends TestCase {
	private IAppConfig $appConfig;
	private LoggerInterface $logger;
	private DemoDataService $demoData;
	private SetupController $controller;

	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->demoData = $this->createMock(DemoDataService::class);

		$this->controller = new SetupController(
			$this->createMock(IRequest::class),
			$this->appConfig,
			$this->logger,
			$this->demoData,
			$this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class),
			$this->createMock(\OCP\IUserSession::class),
			new \OCA\Humaniq\Service\Setup\SetupStepServices($this->createMock(SetupHealthCheck::class), $this->createMock(\OCA\Humaniq\Service\Setup\SetupTemplates::class), $this->createMock(\OCP\IL10N::class), new \OCA\Humaniq\Service\Setup\SetupDataset($this->appConfig, $this->demoData, $this->logger))
		);
	}

	public function testStatusReportsTheDemoDataStep(): void {
		$this->appConfig->method('getValueString')->willReturn('');

		$data = $this->controller->status()->getData();

		// Absence is the defect this guards: a step the wizard is never told
		// about cannot be offered and cannot be completed.
		$this->assertArrayHasKey('demo-data', $data['steps']);
		$this->assertFalse($data['steps']['demo-data']['done']);
		// This app declares no REQUIRED step, so setup must never gate the app.
		$this->assertTrue($data['completed']);
		$this->assertSame(1, $data['version']);
	}

	/**
	 * The Klaar step reads its health check from the status, failure included.
	 */
	public function testStatusCarriesTheHealthCheckAsReported(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$health = $this->createMock(SetupHealthCheck::class);
		$failed = SetupHealthCheck::report(schemas: 0, backgroundJobs: true, payrollTablesYear: 2026);
		$health->expects($this->once())->method('check')->willReturn($failed);
		$controller = new SetupController(
			$this->createMock(IRequest::class),
			$this->appConfig,
			$this->logger,
			$this->demoData,
			$this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class),
			$this->createMock(\OCP\IUserSession::class),
			new \OCA\Humaniq\Service\Setup\SetupStepServices($health, $this->createMock(\OCA\Humaniq\Service\Setup\SetupTemplates::class), $this->createMock(\OCP\IL10N::class), new \OCA\Humaniq\Service\Setup\SetupDataset($this->appConfig, $this->demoData, $this->logger))
		);

		$data = $controller->status()->getData();

		$this->assertSame($failed, $data['health']);
		$this->assertFalse($data['health']['passed']);
		$this->assertTrue($data['completed']);
	}

	public function testStatusReportsTheStepDoneOnceDecided(): void {
		$this->appConfig->method('getValueString')->willReturn('skipped');

		$data = $this->controller->status()->getData();

		$this->assertTrue($data['steps']['demo-data']['done']);
	}

	public function testSkippingIsAnAnswerAndIsRecorded(): void {
		// Declining must be persisted, otherwise the wizard re-offers the import
		// on every visit and "no thanks" is impossible to express.
		$this->appConfig->expects($this->once())
			->method('setValueString')
			->with('humaniq', 'demo_data_decided', 'skipped');

		$response = $this->controller->runAction('skip-demo-data');

		$this->assertTrue($response->getData()['success']);
	}

	/**
	 * THE DEFECT THIS WHOLE CHANGE EXISTS FOR. The manifest declared no setup
	 * block at all, so `CnAppRoot` had nothing to render and none of the 31
	 * shipped register descriptors could ever be offered. The backend was here
	 * the whole time; the wizard just never opened.
	 *
	 * The choice step declares `optionsSource: datasets` and no options, so a
	 * status document without `datasets` renders cards with nothing on them.
	 */
	public function testStatusPublishesTheCardsTheChoiceStepRendersFrom(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->method('listChoices')->willReturn([
			['id' => 'none', 'label' => 'None, I will set this up myself', 'objectCount' => 0],
			['id' => 'humaniq-demo', 'label' => 'Example data', 'objectCount' => 42],
		]);

		$data = $this->controller->status()->getData();

		$this->assertArrayHasKey('datasets', $data);
		$this->assertSame(['none', 'humaniq-demo'], array_column($data['datasets'], 'id'));
		// Declining has to be offered, or the step cannot be answered with a no
		// and the wizard reopens over every page forever.
		$this->assertContains('none', array_column($data['datasets'], 'id'));
	}

	/**
	 * Every step the manifest declares must appear, or it is `done: false`
	 * forever and the wizard never closes.
	 */
	public function testStatusReportsEveryStepTheManifestDeclares(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->method('listChoices')->willReturn([]);

		$steps = $this->controller->status()->getData()['steps'];

		// Read from the manifest the wizard renders, not listed here by hand.
		$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);
		$declared = array_column($manifest['setup']['steps'], 'id');
		$reported = array_keys($steps);
		sort($declared);
		sort($reported);
		$this->assertSame($declared, $reported);
	}

	/**
	 * One cards step with `loadAction` replaces the choice step plus the
	 * run-action step that loaded the pick (wizard-dataset-card-load). The
	 * served effective manifest carries the same setup block.
	 */
	public function testTheDatasetStepLoadsFromItsCards(): void {
		foreach (['manifest.json', 'manifest.effective.json'] as $file) {
			$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/' . $file), true);
			$steps = array_column($manifest['setup']['steps'], null, 'id');

			$this->assertSame('load-demo-data', $steps['demo-data']['loadAction'] ?? null, $file);
			$this->assertArrayNotHasKey('load-demo-data', $steps, $file);
		}
	}

	/**
	 * "None" is an ANSWER, so the load step has nothing left to do and must
	 * close. If it stayed outstanding the wizard would reopen forever on an
	 * instance that declined.
	 */
	public function testChoosingNoneClosesTheStepWithoutImporting(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(static fn (string $app, string $key): string => ($key === 'demo_dataset' ? 'none' : ''));
		$this->demoData->method('listChoices')->willReturn([]);
		$this->demoData->expects($this->never())->method('install');

		$steps = $this->controller->status()->getData()['steps'];

		$this->assertTrue($steps['demo-data']['done']);
		$this->assertArrayNotHasKey('load-demo-data', $steps);
	}

	/**
	 * The load action honours the recorded answer rather than assuming one.
	 */
	public function testLoadingAfterDecliningImportsNothingAndSaysSo(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(static fn (string $app, string $key): string => ($key === 'demo_dataset' ? 'none' : ''));
		$this->demoData->expects($this->never())->method('install');

		$res = $this->controller->runAction('load-demo-data');

		$this->assertTrue($res->getData()['success']);
	}

	/**
	 * An unanswered choice is refused rather than guessed at. Importing data
	 * nobody asked for is worse than an error that names the missing step.
	 */
	public function testLoadingWithNoChoiceRecordedIsRefused(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->expects($this->never())->method('install');

		$res = $this->controller->runAction('load-demo-data');

		$this->assertFalse($res->getData()['success']);
		$this->assertSame(400, $res->getStatus());
	}

	/**
	 * THE VALIDATION EXISTS SO THE ERROR ARRIVES HERE. An unknown dataset stored
	 * as-is would surface a step later as a failed import with no clue why, so
	 * the write is refused at the point the operator can still act on it.
	 */
	public function testAnUnknownDatasetIsRefusedRatherThanStored(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn('no-such-set');
		$this->demoData->method('listChoices')->willReturn([['id' => 'none'], ['id' => 'humaniq-demo']]);

		$controller = new SetupController($request, $this->appConfig, $this->logger, $this->demoData, $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class), $this->createMock(\OCP\IUserSession::class), new \OCA\Humaniq\Service\Setup\SetupStepServices($this->createMock(SetupHealthCheck::class), $this->createMock(\OCA\Humaniq\Service\Setup\SetupTemplates::class), $this->createMock(\OCP\IL10N::class), new \OCA\Humaniq\Service\Setup\SetupDataset($this->appConfig, $this->demoData, $this->logger)));
		$this->appConfig->expects($this->never())->method('setValueString');

		$res = $controller->saveConfig();

		$this->assertFalse($res->getData()['success']);
		$this->assertSame(400, $res->getStatus());
	}

	/**
	 * A known dataset is written, and `_route` is not: it is Nextcloud's own
	 * routing parameter, not something the wizard asked to store.
	 */
	public function testAKnownDatasetIsStoredAndTheRouteParamIsNot(): void {
		$request = $this->createMock(IRequest::class);
		$params = ['demo_dataset' => 'humaniq-demo', '_route' => 'humaniq.setup.saveConfig'];
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$request->method('getParams')->willReturn($params);
		$this->demoData->method('listChoices')->willReturn([['id' => 'none'], ['id' => 'humaniq-demo']]);

		$written = [];
        $this->appConfig->method('setValueString')
            ->willReturnCallback(static function (string $app, string $key, string $value) use (&$written): bool {
                $written[$key] = $value;
                return true;
            });

		$controller = new SetupController($request, $this->appConfig, $this->logger, $this->demoData, $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class), $this->createMock(\OCP\IUserSession::class), new \OCA\Humaniq\Service\Setup\SetupStepServices($this->createMock(SetupHealthCheck::class), $this->createMock(\OCA\Humaniq\Service\Setup\SetupTemplates::class), $this->createMock(\OCP\IL10N::class), new \OCA\Humaniq\Service\Setup\SetupDataset($this->appConfig, $this->demoData, $this->logger)));
		$res = $controller->saveConfig();

		$this->assertTrue($res->getData()['success']);
		$this->assertSame(['demo_dataset' => 'humaniq-demo'], $written);
	}

	/**
	 * A step that posts no dataset at all is not a dataset decision, so the
	 * validation must not run and must not refuse it.
	 */
	public function testAPostWithoutADatasetIsWrittenUnvalidated(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn(null);
		$request->method('getParams')->willReturn(['some_other_key' => 'value']);
		$this->demoData->expects($this->never())->method('listChoices');

		$controller = new SetupController($request, $this->appConfig, $this->logger, $this->demoData, $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class), $this->createMock(\OCP\IUserSession::class), new \OCA\Humaniq\Service\Setup\SetupStepServices($this->createMock(SetupHealthCheck::class), $this->createMock(\OCA\Humaniq\Service\Setup\SetupTemplates::class), $this->createMock(\OCP\IL10N::class), new \OCA\Humaniq\Service\Setup\SetupDataset($this->appConfig, $this->demoData, $this->logger)));

		$this->assertTrue($controller->saveConfig()->getData()['success']);
	}

	public function testUnknownActionIs404(): void {
		$response = $this->controller->runAction('not-an-action');

		$this->assertSame(404, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
	}

	/**
	 * THE HAPPY PATH OF THE WHOLE STEP, and it was the one route through
	 * loadDataset() nothing exercised: the operator picked the shipped set in
	 * the choice step, and the load step then runs it. The two neighbouring
	 * routes — declining, and running with nothing recorded — were covered from
	 * the start, which is exactly how a gap like this hides.
	 */
	public function testLoadingAPickedDatasetImportsIt(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(static fn (string $app, string $key): string => ($key === 'demo_dataset' ? 'humaniq-demo' : ''));
		$this->demoData->expects($this->once())
			->method('install')
			->willReturn(['objects' => 12, 'registers' => 1, 'schemas' => 3]);

		$data = $this->controller->runAction('load-demo-data')->getData();

		$this->assertTrue($data['success']);
		$this->assertStringContainsString('12', $data['message']);
	}

	public function testInstallReportsHowMuchLanded(): void {
		$this->demoData->method('install')
			->willReturn(['objects' => 30, 'registers' => 1, 'schemas' => 4]);

		$written = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(static function (string $app, string $key, string $value) use (&$written): bool {
				$written[$key] = $value;

				return true;
			});

		$data = $this->controller->runAction('install-demo-data')->getData();

		// The legacy id names the shipped set, so that set is recorded as the pick.
		$this->assertSame(['demo_dataset' => 'humaniq-demo', 'demo_data_decided' => 'installed'], $written);

		$this->assertTrue($data['success']);
		// A success message that names no count cannot be told apart from an
		// import that wrote nothing — the defect this programme already shipped.
		$this->assertStringContainsString('30', $data['message']);
	}

	public function testAFailedInstallIsReportedAndLeavesTheStepUNDECIDED(): void {
		$this->demoData->method('install')
			->willThrowException(new RuntimeException('OpenRegister is not installed.'));

		// 🔴 THE POINT OF THIS TEST. Recording the decision here would close the
		// step for an operator who asked for demo data and received none: the
		// wizard would never offer it again, and nothing would have been
		// imported.
		$this->appConfig->expects($this->never())->method('setValueString');
		$this->logger->expects($this->once())->method('error');

		$response = $this->controller->runAction('install-demo-data');

		$this->assertSame(500, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
		$this->assertStringContainsString('OpenRegister is not installed.', $response->getData()['message']);
	}

	/**
	 * Build a controller whose request carries the given body params.
	 *
	 * @param array<string, mixed> $params The posted body.
	 *
	 * @return SetupController
	 */
	private function controllerPosting(array $params): SetupController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')
			->willReturnCallback(static fn (string $key) => ($params[$key] ?? null));

		return new SetupController($request, $this->appConfig, $this->logger, $this->demoData, $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class), $this->createMock(\OCP\IUserSession::class), new \OCA\Humaniq\Service\Setup\SetupStepServices($this->createMock(SetupHealthCheck::class), $this->createMock(\OCA\Humaniq\Service\Setup\SetupTemplates::class), $this->createMock(\OCP\IL10N::class), new \OCA\Humaniq\Service\Setup\SetupDataset($this->appConfig, $this->demoData, $this->logger)));
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function choices(): array {
		return [
			['id' => 'none', 'label' => 'None', 'description' => '', 'objectCount' => 0, 'icon' => ''],
			['id' => 'humaniq-demo', 'label' => 'Example data', 'description' => '', 'objectCount' => 12, 'icon' => ''],
		];
	}

	public function testTheCardPostsItsDatasetAndTheLoadRecordsTheChoice(): void {
		// The card's Load button posts `{ dataset }` to the step's
		// `loadAction`. Nothing was stored before: the card IS the choice.
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->method('listChoices')->willReturn($this->choices());
		$this->demoData->expects($this->once())->method('install')
			->willReturn(['objects' => 12, 'registers' => 1, 'schemas' => 3]);

		$written = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(static function (string $app, string $key, string $value) use (&$written): bool {
				$written[$key] = $value;

				return true;
			});

		$data = $this->controllerPosting(['dataset' => 'humaniq-demo'])->runAction('load-demo-data')->getData();

		$this->assertTrue($data['success']);
		$this->assertStringContainsString('12', $data['message']);
		$this->assertSame(['demo_dataset' => 'humaniq-demo', 'demo_data_decided' => 'installed'], $written);
	}

	public function testAnUnknownPostedDatasetIsRefusedAndNothingLoads(): void {
		$this->appConfig->method('getValueString')->willReturn('humaniq-demo');
		$this->demoData->method('listChoices')->willReturn($this->choices());
		$this->demoData->expects($this->never())->method('install');
		$this->appConfig->expects($this->never())->method('setValueString');

		$response = $this->controllerPosting(['dataset' => 'atlantis'])->runAction('load-demo-data');

		$this->assertSame(400, $response->getStatus());
		$this->assertStringContainsString('atlantis', $response->getData()['message']);
		$this->assertFalse($response->getData()['success']);
	}

	public function testAFailedCardLoadStoresNothing(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->demoData->method('listChoices')->willReturn($this->choices());
		$this->demoData->method('install')->willThrowException(new RuntimeException('OpenRegister is not installed.'));
		$this->appConfig->expects($this->never())->method('setValueString');

		$response = $this->controllerPosting(['dataset' => 'humaniq-demo'])->runAction('load-demo-data');

		$this->assertSame(500, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
	}

	/**
	 * A controller over this request's parameters and a SetupAdministrations double.
	 *
	 * @param array<string,mixed> $params The posted parameters.
	 * @param \OCA\Humaniq\Service\Setup\SetupAdministrations $setup The double.
	 * @param string|null $uid The signed-in administrator.
	 *
	 * @return SetupController
	 */
	private function wizard(array $params, \OCA\Humaniq\Service\Setup\SetupAdministrations $setup, ?string $uid = 'admin'): SetupController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$request->method('getParams')->willReturn($params);
		$session = $this->createMock(\OCP\IUserSession::class);
		if ($uid !== null) {
			$user = $this->createMock(\OCP\IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		return new SetupController($request, $this->appConfig, $this->logger, $this->demoData, $setup, $session, new \OCA\Humaniq\Service\Setup\SetupStepServices($this->createMock(SetupHealthCheck::class), $this->createMock(\OCA\Humaniq\Service\Setup\SetupTemplates::class), $this->createMock(\OCP\IL10N::class), new \OCA\Humaniq\Service\Setup\SetupDataset($this->appConfig, $this->demoData, $this->logger)));
	}

	public function testCreateAdministrationsCreatesForTheSignedInAdministrator(): void {
		$entries = [['name' => 'Gemeente Zuiddrecht', 'loonheffingennummer' => '123456789L01']];
		$setup = $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class);
		$setup->expects($this->once())->method('create')->with($entries, 'admin')->willReturn(['ADM-123456789L01']);

		$res = $this->wizard(['administrations' => $entries], $setup)->runAction('create-administrations');

		$this->assertTrue($res->getData()['success']);
		$this->assertSame(['ADM-123456789L01'], $res->getData()['administrations']);
	}

	public function testARefusedAdministrationListCreatesNothing(): void {
		$setup = $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class);
		$setup->expects($this->never())->method('create');

		$res = $this->wizard(['administrations' => [['name' => 'Gemeente Zuiddrecht']]], $setup)->runAction('create-administrations');

		$this->assertSame(400, $res->getStatus());
		$this->assertFalse($res->getData()['success']);
		$this->assertSame('Administration 1 has no loonheffingennummer.', $res->getData()['message']);
	}

	public function testCreatingWithoutASignedInAdministratorIsRefused(): void {
		$setup = $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class);
		$setup->expects($this->never())->method('create');

		$res = $this->wizard(['administrations' => [['name' => 'A', 'loonheffingennummer' => '1']]], $setup, null)->runAction('create-administrations');

		$this->assertSame(401, $res->getStatus());
	}

	public function testAFailedAdministrationCreateIsReportedAndLogged(): void {
		$entries = [['name' => 'Gemeente Zuiddrecht', 'loonheffingennummer' => '123456789L01']];
		$setup = $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class);
		$setup->expects($this->once())->method('create')->willThrowException(new \DomainException('register down'));
		$this->logger->expects($this->once())->method('error')->with('Setup: creating the administrations failed: DomainException');

		$res = $this->wizard(['administrations' => $entries], $setup)->runAction('create-administrations');

		$this->assertSame(500, $res->getStatus());
		$this->assertSame(['success' => false, 'message' => 'The administrations could not be created.'], $res->getData());
	}

	public function testSkippingAdministrationsIsAnAnswer(): void {
		$setup = $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class);
		$setup->expects($this->once())->method('skip');

		$this->assertTrue($this->wizard([], $setup)->runAction('skip-administrations')->getData()['success']);
	}

	public function testAnUnknownModeIsNotStoredAndChangesNoAdministration(): void {
		$setup = $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class);
		$setup->expects($this->never())->method('applyMode');
		$this->appConfig->expects($this->never())->method('setValueString');

		$res = $this->wizard(['working_mode' => 'franchise'], $setup)->saveConfig();

		$this->assertSame(400, $res->getStatus());
		$this->assertFalse($res->getData()['success']);
	}

	public function testAnUnknownLanguageIsNotStored(): void {
		$setup = $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class);
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->assertSame(400, $this->wizard(['default_language' => 'de'], $setup)->saveConfig()->getStatus());
		$this->assertSame(400, $this->wizard(['default_language' => ['nl']], $setup)->saveConfig()->getStatus());
	}

	public function testAKnownModeIsStoredAndWrittenOnTheAdministrations(): void {
		$setup = $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class);
		$setup->expects($this->once())->method('applyMode')->with('dga_single_person')->willReturn(1);
		$written = [];
		$this->appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$written): bool {
				$written[$key] = $value;
				return true;
			}
		);

		$res = $this->wizard(['working_mode' => 'dga_single_person', 'default_language' => 'en'], $setup)->saveConfig();

		$this->assertTrue($res->getData()['success']);
		$this->assertSame(['working_mode' => 'dga_single_person', 'default_language' => 'en'], $written);
	}

	/**
	 * A fresh install: Werkwijze and Taal are reported and read not done.
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#scenario-the-status-names-every-step
	 *
	 * @return void
	 */
	public function testWorkingModeAndLanguageReadNotDoneOnAFreshInstall(): void {
		$this->appConfig->method('getValueString')->willReturn('');

		$steps = $this->controller->status()->getData()['steps'];

		$this->assertSame(['done' => false], $steps['working-mode']);
		$this->assertSame(['done' => false], $steps['language']);
	}

	/**
	 * An answered Werkwijze or Taal step reads done; the other stays open.
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#scenario-an-answered-step-stays-closed
	 *
	 * @return void
	 */
	public function testAnAnsweredWorkingModeOrLanguageReadsDone(): void {
		$stored = ['working_mode' => 'dga_single_person'];
		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$stored): string {
				return $stored[$key] ?? $default;
			}
		);

		$steps = $this->controller->status()->getData()['steps'];
		$this->assertTrue($steps['working-mode']['done']);
		$this->assertFalse($steps['language']['done']);

		$stored = ['default_language' => 'en'];
		$steps  = $this->controller->status()->getData()['steps'];
		$this->assertFalse($steps['working-mode']['done']);
		$this->assertTrue($steps['language']['done']);
	}

	/**
	 * Both manifests declare the seven steps in their order: welcome and
	 * the example data first (hydra ADR-111 rule 4), then the board's steps
	 * in the board's order; none is required, so the wizard never gates.
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#requirement-humaniq-shall-declare-a-seven-step-setup-wizard-that-never-gates-the-app-req-fts-001
	 *
	 * @return void
	 */
	public function testTheWizardDeclaresItsSevenStepsInOrder(): void {
		foreach (['manifest.json', 'manifest.effective.json'] as $file) {
			$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/' . $file), true);
			$steps    = $manifest['setup']['steps'];

			$this->assertSame(['welcome', 'demo-data', 'administrations', 'working-mode', 'language', 'templates', 'done'], array_column($steps, 'id'), $file);
			foreach ($steps as $step) {
				$this->assertNotTrue($step['required'] ?? false, $file . ' ' . $step['id']);
			}
		}
	}

	/**
	 * The manifest's Werkwijze step offers exactly the modes the server
	 * accepts, and Taal exactly nl and en; neither is required.
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#requirement-the-werkwijze-step-shall-set-the-mode-of-the-wizards-administrations-req-fts-009
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#requirement-the-taal-step-shall-set-humaniqs-fallback-language-req-fts-010
	 *
	 * @return void
	 */
	public function testTheManifestDeclaresTheWorkingModeAndLanguageChoices(): void {
		foreach (['manifest.json', 'manifest.effective.json'] as $file) {
			$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/' . $file), true);
			$steps    = array_column($manifest['setup']['steps'], null, 'id');

			$mode = $steps['working-mode'];
			$this->assertSame('choice', $mode['type'], $file);
			$this->assertSame('cards', $mode['display'], $file);
			$this->assertSame('working_mode', $mode['configKey'], $file);
			$this->assertFalse($mode['required'], $file);
			$this->assertSame(\OCA\Humaniq\Service\Setup\SetupAdministrations::MODES, array_column($mode['options'], 'value'), $file);

			$language = $steps['language'];
			$this->assertSame('choice', $language['type'], $file);
			$this->assertSame('default_language', $language['configKey'], $file);
			$this->assertFalse($language['required'], $file);
			$this->assertSame(['nl', 'en'], array_column($language['options'], 'value'), $file);

			// The example data stays the step right after welcome (ADR-111
			// rule 4); both are asked after it and before the summary.
			$ids = array_keys($steps);
			$this->assertSame(1, array_search('demo-data', $ids, true), $file);
			$this->assertGreaterThan(array_search('demo-data', $ids, true), array_search('working-mode', $ids, true), $file);
			$this->assertGreaterThan(array_search('working-mode', $ids, true), array_search('language', $ids, true), $file);
			$this->assertLessThan(array_search('done', $ids, true), array_search('language', $ids, true), $file);
		}
	}

	/**
	 * Administraties reads not done until administrations were created or
	 * the step was skipped; either answer closes it.
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#scenario-the-status-names-every-step
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#scenario-an-answered-step-stays-closed
	 *
	 * @return void
	 */
	public function testTheAdministrationsStepReadsDoneOnceCreatedOrSkipped(): void {
		$stored = [];
		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$stored): string {
				return $stored[$key] ?? $default;
			}
		);

		$this->assertSame(['done' => false], $this->controller->status()->getData()['steps']['administrations']);

		$stored = ['administrations_decided' => 'created'];
		$this->assertSame(['done' => true], $this->controller->status()->getData()['steps']['administrations']);

		$stored = ['administrations_decided' => 'skipped'];
		$this->assertSame(['done' => true], $this->controller->status()->getData()['steps']['administrations']);
	}

	/**
	 * The manifest's Administraties step posts a repeatable group named
	 * `administrations` to the action the controller creates them with, with
	 * the fields SetupAdministrations reads, and sits between the example
	 * data offer and Werkwijze, which writes the mode on what it created.
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#requirement-the-administraties-step-shall-create-the-administrations-humaniq-starts-with-req-fts-008
	 *
	 * @return void
	 */
	public function testTheManifestDeclaresTheAdministrationsStep(): void {
		foreach (['manifest.json', 'manifest.effective.json'] as $file) {
			$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/' . $file), true);
			$steps    = array_column($manifest['setup']['steps'], null, 'id');
			$ids      = array_keys($steps);

			$step = $steps['administrations'] ?? [];
			$this->assertSame('config-fields', $step['type'] ?? null, $file);
			$this->assertSame('create-administrations', $step['action'] ?? null, $file);
			$this->assertTrue($step['skippable'] ?? false, $file);

			$group = $step['schema']['properties']['administrations'] ?? [];
			$this->assertSame('array', $group['type'] ?? null, $file);
			$this->assertTrue($group['repeatable'] ?? false, $file);
			$fields = array_keys($group['items']['properties'] ?? []);
			sort($fields);
			$this->assertSame(['kvkNumber', 'loonheffingennummer', 'name'], $fields, $file);
			$required = ($group['items']['required'] ?? []);
			sort($required);
			$this->assertSame(['loonheffingennummer', 'name'], $required, $file);

			$this->assertGreaterThan(array_search('demo-data', $ids, true), array_search('administrations', $ids, true), $file);
			$this->assertLessThan(array_search('working-mode', $ids, true), array_search('administrations', $ids, true), $file);
		}
	}

	/**
	 * The Klaar step recaps every answered step with a Change button, and
	 * every step a reader answers carries one line of explanation for its
	 * recap row. The info step is not an answer, so it has neither.
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#requirement-the-klaar-step-shall-recap-every-answer-with-a-way-back-to-change-it-req-fts-011
	 *
	 * @return void
	 */
	public function testTheDoneStepRecapsEveryAnswerWithAHintAndAChangeButton(): void {
		foreach (['manifest.json', 'manifest.effective.json'] as $file) {
			$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/' . $file), true);
			$steps    = array_column($manifest['setup']['steps'], null, 'id');

			$done = $steps['done'] ?? [];
			$this->assertSame('summary', $done['type'] ?? null, $file);
			$this->assertTrue($done['summaryEditable'] ?? false, $file);
			$this->assertTrue($done['healthCheck'] ?? false, $file);

			foreach ($steps as $id => $step) {
				if (in_array($step['type'], ['info', 'summary'], true) === true) {
					$this->assertArrayNotHasKey('summaryHint', $step, $file . ' ' . $id);
					continue;
				}

				$this->assertIsString($step['summaryHint'] ?? null, $file . ' ' . $id);
				$this->assertNotSame('', trim($step['summaryHint']), $file . ' ' . $id);
			}
		}
	}

	/**
	 * A controller whose request posts the given params, over the given Sjablonen step.
	 *
	 * @param array<string, mixed> $params    The posted body.
	 * @param \OCA\Humaniq\Service\Setup\SetupTemplates $templates The step.
	 *
	 * @return SetupController
	 */
	private function controllerWithTemplates(array $params, \OCA\Humaniq\Service\Setup\SetupTemplates $templates): SetupController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')
			->willReturnCallback(static fn (string $key) => ($params[$key] ?? null));

		return new SetupController($request, $this->appConfig, $this->logger, $this->demoData, $this->createMock(\OCA\Humaniq\Service\Setup\SetupAdministrations::class), $this->createMock(\OCP\IUserSession::class), new \OCA\Humaniq\Service\Setup\SetupStepServices($this->createMock(SetupHealthCheck::class), $templates, $this->createMock(\OCP\IL10N::class), new \OCA\Humaniq\Service\Setup\SetupDataset($this->appConfig, $this->demoData, $this->logger)));
	}

	/**
	 * The status carries the Sjablonen cards and reads the step open until answered.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-a-skipped-step-stays-closed
	 *
	 * @return void
	 */
	public function testStatusReportsTheTemplatesStepNotAnswered(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$templates = $this->createMock(\OCA\Humaniq\Service\Setup\SetupTemplates::class);
		$templates->method('choices')->willReturn([['id' => 'none', 'name' => 'No templates', 'description' => '']]);
		$templates->method('isAnswered')->willReturn(false);

		$data = $this->controllerWithTemplates([], $templates)->status()->getData();

		$this->assertSame('none', $data['templates'][0]['id']);
		$this->assertFalse($data['steps']['templates']['done']);
	}

	/**
	 * A skipped or installed step reads done, so the wizard does not reopen.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-a-skipped-step-stays-closed
	 *
	 * @return void
	 */
	public function testStatusReportsTheTemplatesStepDoneOnceAnswered(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$templates = $this->createMock(\OCA\Humaniq\Service\Setup\SetupTemplates::class);
		$templates->method('choices')->willReturn([]);
		$templates->method('isAnswered')->willReturn(true);

		$data = $this->controllerWithTemplates([], $templates)->status()->getData();

		$this->assertTrue($data['steps']['templates']['done']);
		$this->assertTrue($data['completed']);
	}

	/**
	 * A card's Load button installs the posted set through the step.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-picked-templates-show-in-the-summary
	 *
	 * @return void
	 */
	public function testInstallTemplatePassesThePostedSet(): void {
		$templates = $this->createMock(\OCA\Humaniq\Service\Setup\SetupTemplates::class);
		$templates->expects($this->once())->method('install')->with('leave-policy')
			->willReturn(['success' => true, 'message' => 'Template installed.', 'status' => 200]);

		$res = $this->controllerWithTemplates(['dataset' => 'leave-policy'], $templates)->runAction('install-template');

		$this->assertSame(200, $res->getStatus());
		$this->assertTrue($res->getData()['success']);
	}

	/**
	 * A refused install reaches the wizard as a failure with its status.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
	 *
	 * @return void
	 */
	public function testInstallTemplateReportsARefusal(): void {
		$templates = $this->createMock(\OCA\Humaniq\Service\Setup\SetupTemplates::class);
		$templates->method('install')->willReturn(['success' => false, 'message' => 'Pick a template first.', 'status' => 400]);

		$res = $this->controllerWithTemplates([], $templates)->runAction('install-template');

		$this->assertSame(400, $res->getStatus());
		$this->assertFalse($res->getData()['success']);
		$this->assertSame('Pick a template first.', $res->getData()['message']);
	}

	/**
	 * Skipping the step is recorded as an answer.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-a-skipped-step-stays-closed
	 *
	 * @return void
	 */
	public function testSkipTemplatesRecordsTheSkip(): void {
		$templates = $this->createMock(\OCA\Humaniq\Service\Setup\SetupTemplates::class);
		$templates->expects($this->once())->method('skip');

		$res = $this->controllerWithTemplates([], $templates)->runAction('skip-templates');

		$this->assertTrue($res->getData()['success']);
	}
}
