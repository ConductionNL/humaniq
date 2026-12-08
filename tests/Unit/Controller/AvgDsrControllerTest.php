<?php

/**
 * Unit tests for AvgDsrController.
 *
 * Pins the guarded endpoint contract (REQ-DSR-004): a non-admin caller is
 * refused 403 BEFORE any ObjectService resolve (no probe possible, unlike the
 * `isAdminOrHr()` precedent elsewhere in this app -- this gate is admin-ONLY,
 * a deliberate hrmq policy choice, hrmq#99); an unknown/unauthorized
 * `employeeId` collapses to 404; and any `RuntimeException` `AvgDsrService`
 * throws is translated into a 403 JSON response, never an uncaught 500 (kept
 * as defense-in-depth even though the guarded OpenRegister service consumed
 * since hrmq#99 does not throw one for privilege reasons). Drives the
 * controller through a fake ObjectService double for the no-admin-idor
 * resolve, and a mocked `AvgDsrService` for the operation itself (the
 * LoonbeslagControllerTest precedent).
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Controller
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
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use OCA\Humaniq\Controller\AvgDsrController;
use OCA\Humaniq\Service\AvgDsrService;
use OCA\Humaniq\Service\SettingsService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use OCA\Humaniq\Service\CallerContext;
use OCA\Humaniq\Service\HumaniqRoles;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Tests for AvgDsrController.
 *
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-004
 */
class AvgDsrControllerTest extends TestCase {

	/**
	 * A non-admin caller is refused 403 on every endpoint, BEFORE any
	 * ObjectService resolve.
	 *
	 * @return void
	 */
	public function testNonAdminCallerIsRefusedBeforeAnyResolve(): void {
		[$controller, $fake, ] = $this->buildController(isAdmin: false, employeeRow: null);

		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->export('emp-1')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->erasePreview('emp-1')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->eraseConfirm('emp-1', 'dsr-1')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->rectify('emp-1', ['lastName' => 'X'], 'dsr-1')->getStatus());

		$this->assertFalse($fake->findCalled, 'No ObjectService resolve occurs for a non-admin caller.');

	}//end testNonAdminCallerIsRefusedBeforeAnyResolve()

	/**
	 * An unknown/unauthorized employeeId collapses to 404 on export.
	 *
	 * @return void
	 */
	public function testUnknownEmployeeReturns404OnExport(): void {
		[$controller, , $service] = $this->buildController(isAdmin: true, employeeRow: null);

		$service->expects($this->never())->method('exportForSubject');

		$response = $controller->export('emp-ghost');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());

	}//end testUnknownEmployeeReturns404OnExport()

	/**
	 * A missing employeeId is refused 400 before any resolve.
	 *
	 * @return void
	 */
	public function testMissingEmployeeIdReturns400BeforeAnyResolve(): void {
		[$controller, $fake, ] = $this->buildController(isAdmin: true, employeeRow: null);

		$response = $controller->export(null);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertFalse($fake->findCalled);

	}//end testMissingEmployeeIdReturns400BeforeAnyResolve()

	/**
	 * REQ-DSR-004: a RuntimeException from AvgDsrService is translated into a
	 * 403 JSON response, never an uncaught 500.
	 *
	 * @return void
	 */
	public function testRuntimeExceptionIsTranslatedTo403(): void {
		[$controller, , $service] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1']);

		$service->method('exportForSubject')->willThrowException(new \RuntimeException('DSAR operations require administrator privileges'));

		$response = $controller->export('emp-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());

	}//end testRuntimeExceptionIsTranslatedTo403()

	/**
	 * The happy path: export() resolves the employee and returns the service
	 * result.
	 *
	 * @return void
	 */
	public function testExportHappyPath(): void {
		[$controller, , $service] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1']);

		$service->expects($this->once())
			->method('exportForSubject')
			->with('emp-1', 'inzage', null)
			->willReturn(['right' => 'inzage', 'count' => 0, 'objects' => []]);

		$response = $controller->export('emp-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('inzage', $response->getData()['right']);

	}//end testExportHappyPath()

	/**
	 * REQ-DSR-006: eraseConfirm() returns 400 when the service refuses (no
	 * recorded preview), never a 500.
	 *
	 * @return void
	 */
	public function testEraseConfirmReturns400WhenServiceRefuses(): void {
		[$controller, , $service] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1']);

		$service->method('eraseSubject')->willReturn(['status' => 'refused', 'message' => 'Geen geregistreerd voorbeeld gevonden.']);

		$response = $controller->eraseConfirm('emp-1', 'dsr-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());

	}//end testEraseConfirmReturns400WhenServiceRefuses()

	/**
	 * rectify() refuses a missing/empty changes payload (400) before any
	 * resolve.
	 *
	 * @return void
	 */
	public function testRectifyRefusesEmptyChangesBeforeAnyResolve(): void {
		[$controller, $fake, ] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1']);

		$response = $controller->rectify('emp-1', [], 'dsr-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertFalse($fake->findCalled);

	}//end testRectifyRefusesEmptyChangesBeforeAnyResolve()

	/**
	 * hrmq#99: rectify() passes the RBAC-resolved employeeId STRING directly
	 * to `rectifySubjectObject()` -- no internal-int-id resolution
	 * workaround (the guarded `Gdpr\DataSubjectRequestService::rectify()`
	 * takes a plain id/uuid string).
	 *
	 * @return void
	 */
	public function testRectifyHappyPathPassesEmployeeIdentifierDirectly(): void {
		[$controller, , $service] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1']);

		$service->expects($this->once())
			->method('rectifySubjectObject')
			->with('emp-1', ['lastName' => 'Corrected'], 'dsr-1')
			->willReturn(['id' => 'emp-1', 'lastName' => 'Corrected']);

		$response = $controller->rectify('emp-1', ['lastName' => 'Corrected'], 'dsr-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());

	}//end testRectifyHappyPathPassesEmployeeIdentifierDirectly()

	/**
	 * compliance-dsr-rectify-form, scenario "HR corrects a surname from the
	 * page": the page sends the request's requestedChanges as a list of
	 * {field, value} pairs, and the service receives the map it takes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-R01
	 */
	public function testThePagesListOfPairsIsAppliedAsAMap(): void {
		[$controller, , $service] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1']);

		$service->expects($this->once())
			->method('rectifySubjectObject')
			->with('emp-1', ['lastName' => 'de Vries-Jansen', 'postcode' => '8911 AB'], 'dsr-1')
			->willReturn(['status' => 'rectified']);

		$response = $controller->rectify('emp-1', [['field' => 'lastName', 'value' => 'de Vries-Jansen'], ['field' => 'postcode', 'value' => '8911 AB']], 'dsr-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());

	}//end testThePagesListOfPairsIsAppliedAsAMap()

	/**
	 * Scenario "A field outside the list is refused": 400, and nothing is
	 * applied, whichever shape the changes come in.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-R01
	 */
	public function testAFieldOutsideTheListIsRefused(): void {
		[$controller, , $service] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1']);

		$service->expects($this->never())->method('rectifySubjectObject');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->rectify('emp-1', [['field' => 'grossMonthlySalary', 'value' => '9000']], 'dsr-1')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->rectify('emp-1', ['bsn' => '123456782'], 'dsr-1')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->rectify('emp-1', [['value' => 'no field']], 'dsr-1')->getStatus());

	}//end testAFieldOutsideTheListIsRefused()

	/**
	 * Build an AvgDsrController with a fake container-resolved
	 * ObjectService (`find()` returns the fixed `$employeeRow`, null
	 * simulating unknown/unauthorized) and a mocked `AvgDsrService`.
	 *
	 * @param bool $isAdmin Whether the fake caller is an admin.
	 * @param array<string, mixed>|null $employeeRow The row `find()` should return.
	 * @param bool $loggedIn Whether a user is logged in.
	 *
	 * @return array{0: AvgDsrController, 1: object, 2: AvgDsrService&\PHPUnit\Framework\MockObject\MockObject}
	 */
	private function buildController(bool $isAdmin, ?array $employeeRow, bool $loggedIn = true): array {
		$request = $this->createMock(IRequest::class);

		$fake = new class($employeeRow) {

			/**
			 * @var array<string, mixed>|null
			 */
			public ?array $row;

			/**
			 * @var bool
			 */
			public bool $findCalled = false;

			/**
			 * Whether find() throws, as a register that is down.
			 *
			 * @var bool
			 */
			public bool $throws = false;

			/**
			 * @param array<string, mixed>|null $row The row find() should return.
			 */
			public function __construct(?array $row) {
				$this->row = $row;

			}//end __construct()

			/**
			 * @param string $id Object id.
			 * @param string|null $register Register slug (unused by the fake).
			 * @param string|null $schema Schema name (unused by the fake).
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				$this->findCalled = true;
				if ($this->throws === true) {
					throw new \RuntimeException('register down');
				}

				return $this->row;
			}//end find()
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($fake);

		$avgDsrService = $this->createMock(AvgDsrService::class);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		// objectService() now establishes availability first (ADR-083). A bare
		// createMock() answers a bool method with false, so without this the
		// guard trips and the test fails on a missing app, not on its subject.
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('hr-admin');

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($loggedIn === true ? $user : null);

		$groupManager = $this->createMock(IGroupManager::class);
		// Only the session user can be the administrator, so a check for any
		// other user (a request value, a fixed name) answers false.
		$groupManager->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $isAdmin === true && $uid === 'hr-admin');

		$controller = new AvgDsrController($request, $avgDsrService, $settings, new CallerContext($userSession, new HumaniqRoles($groupManager), $container, $this->createMock(LoggerInterface::class)));

		return [$controller, $fake, $avgDsrService];
	}//end buildController()

	/**
	 * Without a logged-in user the caller is no administrator: 403 before any resolve.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		[$controller, $fake, ] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1'], loggedIn: false);

		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->export('emp-1')->getStatus());
		$this->assertFalse($fake->findCalled);
	}//end testAnAnonymousCallerIsRefused()

	/**
	 * An employee lookup that fails collapses to 404, like an unknown one.
	 *
	 * @return void
	 */
	public function testAFailingEmployeeLookupReturns404(): void {
		[$controller, $fake, $service] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1']);
		$fake->throws = true;
		$service->expects($this->never())->method('exportForSubject');

		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->export('emp-1')->getStatus());
	}//end testAFailingEmployeeLookupReturns404()

	/**
	 * An export for a right other than inzage or portabiliteit is refused 400.
	 *
	 * @return void
	 */
	public function testAnUnknownRightIsRefused(): void {
		[$controller, , $service] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1']);
		$service->expects($this->never())->method('exportForSubject');

		$response = $controller->export('emp-1', 'vergetelheid');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('right moet "inzage" of "portabiliteit" zijn.', $response->getData()['error']);
	}//end testAnUnknownRightIsRefused()

	/**
	 * erasePreview() translates a RuntimeException into 403 and passes the
	 * DsrRequest id on the happy path.
	 *
	 * @return void
	 */
	public function testErasePreviewTranslatesARuntimeExceptionTo403(): void {
		[$controller, , $service] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1']);
		$service->expects($this->once())->method('previewErasure')->with('emp-1', 'dsr-1')->willThrowException(new \RuntimeException('denied'));

		$response = $controller->erasePreview('emp-1', 'dsr-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('denied', $response->getData()['error']);
	}//end testErasePreviewTranslatesARuntimeExceptionTo403()

	/**
	 * eraseConfirm() needs a DsrRequest id, and translates a RuntimeException into 403.
	 *
	 * @return void
	 */
	public function testEraseConfirmNeedsADsrRequestAndTranslatesExceptions(): void {
		[$controller, , $service] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1']);
		$service->expects($this->once())->method('eraseSubject')->with('emp-1', 'dsr-1')->willThrowException(new \RuntimeException('denied'));

		$missing = $controller->eraseConfirm('emp-1', '  ');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $missing->getStatus());
		$this->assertSame('dsrRequestId is verplicht.', $missing->getData()['error']);

		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->eraseConfirm('emp-1', 'dsr-1')->getStatus());
	}//end testEraseConfirmNeedsADsrRequestAndTranslatesExceptions()

	/**
	 * rectify() refuses missing ids, translates a RuntimeException into 403,
	 * and answers 400 when the rectification yields nothing.
	 *
	 * @return void
	 */
	public function testRectifyRefusalsAndFailures(): void {
		[$controller, , $service] = $this->buildController(isAdmin: true, employeeRow: ['id' => 'emp-1']);
		$service->expects($this->exactly(2))->method('rectifySubjectObject')->with('emp-1', ['lastName' => 'X'], 'dsr-1')
			->willReturnOnConsecutiveCalls($this->throwException(new \RuntimeException('denied')), null);

		$missing = $controller->rectify('emp-1', ['lastName' => 'X'], '');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $missing->getStatus());
		$this->assertSame('employeeId en dsrRequestId zijn verplicht.', $missing->getData()['error']);

		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->rectify('emp-1', ['lastName' => 'X'], 'dsr-1')->getStatus());

		$failed = $controller->rectify('emp-1', ['lastName' => 'X'], 'dsr-1');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $failed->getStatus());
		$this->assertSame('Rectificatie mislukt.', $failed->getData()['error']);
	}//end testRectifyRefusalsAndFailures()

}//end class
