<?php

/**
 * Unit tests for LoonbeslagController.
 *
 * Pins the guarded activate/settle/withdraw endpoint contract (design.md D5,
 * spec.md REQ-BESLAG-006): the SAME two-gate shape as
 * `PayrollController::mutations()`/`wkrAssess()` -- a non-admin/HR caller is
 * refused 403 BEFORE any ObjectService resolve (no probe possible), an
 * unknown/unauthorized `loonbeslagId` collapses to 404, a wrong-status
 * precondition is refused 400 before any write, and the happy path stamps
 * the transition-specific by/at fields. Drives the controller through a fake
 * ObjectService double (a fake collaborator, not a fake of the logic under
 * test) since the real OpenRegister ObjectService is a sibling-app
 * dependency not available in this standalone suite.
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
 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use OCA\Humaniq\Controller\LoonbeslagController;
use OCA\Humaniq\Service\CallerContext;
use OCA\Humaniq\Service\HumaniqRoles;
use OCA\Humaniq\Service\SettingsService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for LoonbeslagController.
 *
 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
 */
class LoonbeslagControllerTest extends TestCase {

	/**
	 * A Loonbeslag fixture, overridable per test.
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function loonbeslag(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'lb-1',
				'employeeId' => 'emp-1',
				'creditor' => 'Gerechtsdeurwaarderskantoor Van Dijk',
				'dossierRef' => 'GDW-2026-00123',
				'status' => 'concept',
			],
			$overrides
		);

	}//end loonbeslag()

	/**
	 * REQ-BESLAG-006 Scenario 1 — a non-admin/HR caller is refused BEFORE any
	 * resolve, for every transition, including an unknown id.
	 *
	 * @return void
	 */
	public function testNonAdminCallerIsRefusedBeforeAnyResolve(): void {
		[$controller, $fake] = $this->buildController(isAdmin: false, loonbeslagRow: null);

		$activate = $controller->activate('does-not-exist');
		$this->assertSame(Http::STATUS_FORBIDDEN, $activate->getStatus());

		$settle = $controller->settle('does-not-exist');
		$this->assertSame(Http::STATUS_FORBIDDEN, $settle->getStatus());

		$withdraw = $controller->withdraw('does-not-exist', 'reason');
		$this->assertSame(Http::STATUS_FORBIDDEN, $withdraw->getStatus());

		$this->assertFalse($fake->findCalled, 'No ObjectService resolve occurs for a non-admin/HR caller.');
		$this->assertSame([], $fake->saved);

	}//end testNonAdminCallerIsRefusedBeforeAnyResolve()

	/**
	 * REQ-RFA-001: an HR adviser who is not a Nextcloud administrator
	 * activates a wage garnishment.
	 *
	 * @return void
	 */
	public function testAnHrAdviserWhoIsNotAnAdministratorActivates(): void {
		[$controller, $fake] = $this->buildController(isAdmin: false, loonbeslagRow: $this->loonbeslag(['status' => 'concept']), groups: ['humaniq-hr']);

		$response = $controller->activate('lb-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('actief', $fake->saved[0]['status']);

	}//end testAnHrAdviserWhoIsNotAnAdministratorActivates()

	/**
	 * REQ-RFA-001: a payroll member outside the HR group may not transition a
	 * wage garnishment, and nothing is read.
	 *
	 * @return void
	 */
	public function testAPayrollMemberOutsideHrIsRefused(): void {
		[$controller, $fake] = $this->buildController(isAdmin: false, loonbeslagRow: $this->loonbeslag(['status' => 'concept']), groups: ['humaniq-payroll']);

		$response = $controller->activate('lb-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertFalse($fake->findCalled);

	}//end testAPayrollMemberOutsideHrIsRefused()

	/**
	 * REQ-BESLAG-006 Scenario 2 — an unknown/unauthorized loonbeslagId never
	 * reaches the write (404, collapsing unknown and unauthorized to the same
	 * status).
	 *
	 * @return void
	 */
	public function testUnknownOrUnauthorizedIdReturns404(): void {
		[$controller, $fake] = $this->buildController(isAdmin: true, loonbeslagRow: null);

		$response = $controller->settle('lb-ghost');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame([], $fake->saved);

	}//end testUnknownOrUnauthorizedIdReturns404()

	/**
	 * A missing loonbeslagId is refused 400 before any resolve.
	 *
	 * @return void
	 */
	public function testMissingLoonbeslagIdReturns400BeforeAnyResolve(): void {
		[$controller, $fake] = $this->buildController(isAdmin: true, loonbeslagRow: null);

		$response = $controller->activate(null);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertFalse($fake->findCalled);

	}//end testMissingLoonbeslagIdReturns400BeforeAnyResolve()

	/**
	 * REQ-BESLAG-006 Scenario 3 — settle refuses a non-actief Loonbeslag
	 * (400), status unchanged.
	 *
	 * @return void
	 */
	public function testSettleRefusesANonActiefLoonbeslag(): void {
		[$controller, $fake] = $this->buildController(isAdmin: true, loonbeslagRow: $this->loonbeslag(['status' => 'concept']));

		$response = $controller->settle('lb-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame([], $fake->saved, 'No write occurs on a precondition failure.');

	}//end testSettleRefusesANonActiefLoonbeslag()

	/**
	 * activate() refuses a non-concept Loonbeslag (400).
	 *
	 * @return void
	 */
	public function testActivateRefusesANonConceptLoonbeslag(): void {
		[$controller, $fake] = $this->buildController(isAdmin: true, loonbeslagRow: $this->loonbeslag(['status' => 'actief']));

		$response = $controller->activate('lb-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame([], $fake->saved);
		$this->assertSame(
			['error' => 'Loonbeslag heeft status "actief" — alleen concept-loonbeslagen kunnen worden geactiveerd.'],
			$response->getData()
		);

	}//end testActivateRefusesANonConceptLoonbeslag()

	/**
	 * The happy path: activate() stamps status=actief + activatedBy/At.
	 *
	 * @return void
	 */
	public function testActivateHappyPathStampsTheTransition(): void {
		[$controller, $fake] = $this->buildController(isAdmin: true, loonbeslagRow: $this->loonbeslag(['status' => 'concept']));

		$response = $controller->activate('lb-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertCount(1, $fake->saved);

		$saved = $fake->saved[0];
		$this->assertSame('actief', $saved['status']);
		$this->assertSame('hr-admin', $saved['activatedBy']);
		$this->assertNotEmpty($saved['activatedAt']);

		$data = $response->getData();
		$this->assertSame('ok', $data['status']);
		$this->assertSame('actief', $data['loonbeslag']['status']);
		$this->assertSame('Loonbeslag geverifieerd en geactiveerd.', $data['message']);

	}//end testActivateHappyPathStampsTheTransition()

	/**
	 * The happy path: settle() stamps status=voldaan + settledBy/At.
	 *
	 * @return void
	 */
	public function testSettleHappyPathStampsTheTransition(): void {
		[$controller, $fake] = $this->buildController(isAdmin: true, loonbeslagRow: $this->loonbeslag(['status' => 'actief']));

		$response = $controller->settle('lb-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$saved = $fake->saved[0];
		$this->assertSame('voldaan', $saved['status']);
		$this->assertSame('hr-admin', $saved['settledBy']);
		$this->assertNotEmpty($saved['settledAt']);
		$this->assertSame('Loonbeslag gemarkeerd als voldaan.', $response->getData()['message']);

	}//end testSettleHappyPathStampsTheTransition()

	/**
	 * withdraw() requires a non-empty reason (400, no write) before any
	 * resolve is even attempted.
	 *
	 * @return void
	 */
	public function testWithdrawRequiresANonEmptyReason(): void {
		[$controller, $fake] = $this->buildController(isAdmin: true, loonbeslagRow: $this->loonbeslag(['status' => 'actief']));

		$response = $controller->withdraw('lb-1', null);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame([], $fake->saved);
		$this->assertFalse($fake->findCalled);

	}//end testWithdrawRequiresANonEmptyReason()

	/**
	 * withdraw() without an id is refused 400 before any resolve, and a
	 * session whose user has no uid is never HR.
	 *
	 * @return void
	 */
	public function testWithdrawWithoutAnIdOrAUidIsRefused(): void {
		[$controller, $fake] = $this->buildController(isAdmin: true, loonbeslagRow: $this->loonbeslag(['status' => 'actief']));

		$response = $controller->withdraw('  ', 'Schikking getroffen.');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'loonbeslagId is verplicht.'], $response->getData());

		[$anonymous, $fake2] = $this->buildController(isAdmin: true, loonbeslagRow: $this->loonbeslag(['status' => 'actief']), actingUid: '');
		$this->assertSame(Http::STATUS_FORBIDDEN, $anonymous->withdraw('lb-1', 'Schikking getroffen.')->getStatus());

		$this->assertFalse($fake->findCalled);
		$this->assertFalse($fake2->findCalled);
	}//end testWithdrawWithoutAnIdOrAUidIsRefused()

	/**
	 * withdraw() refuses an already-terminal (voldaan) Loonbeslag (400).
	 *
	 * @return void
	 */
	public function testWithdrawRefusesAnAlreadyTerminalLoonbeslag(): void {
		[$controller, $fake] = $this->buildController(isAdmin: true, loonbeslagRow: $this->loonbeslag(['status' => 'voldaan']));

		$response = $controller->withdraw('lb-1', 'Schikking getroffen.');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame([], $fake->saved);

	}//end testWithdrawRefusesAnAlreadyTerminalLoonbeslag()

	/**
	 * The happy path: withdraw() stamps status=ingetrokken + withdrawnBy/At/
	 * Reason, from either concept or actief.
	 *
	 * @return void
	 */
	public function testWithdrawHappyPathStampsTheTransition(): void {
		[$controller, $fake] = $this->buildController(isAdmin: true, loonbeslagRow: $this->loonbeslag(['status' => 'actief']));

		$response = $controller->withdraw('lb-1', 'Schikking getroffen met de deurwaarder.');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$saved = $fake->saved[0];
		$this->assertSame('ingetrokken', $saved['status']);
		$this->assertSame('hr-admin', $saved['withdrawnBy']);
		$this->assertNotEmpty($saved['withdrawnAt']);
		$this->assertSame('Schikking getroffen met de deurwaarder.', $saved['withdrawnReason']);

	}//end testWithdrawHappyPathStampsTheTransition()

	/**
	 * REQ-RFA-001: the role check and the stamps follow the signed-in user.
	 * The role mocks answer only for that uid, so a check or stamp on any
	 * other user fails.
	 *
	 * @return void
	 */
	public function testTheActingUserIsCheckedAndStamped(): void {
		$cases = [
			'activate' => [['status' => 'concept'], 'activatedBy'],
			'settle' => [['status' => 'actief'], 'settledBy'],
			'withdraw' => [['status' => 'actief'], 'withdrawnBy'],
		];
		foreach ($cases as $action => [$row, $stampField]) {
			[$controller, $fake] = $this->buildController(
				isAdmin: false,
				loonbeslagRow: $this->loonbeslag($row),
				groups: ['humaniq-hr'],
				actingUid: 'hr-adviser-7'
			);

			$response = ($action === 'withdraw') ? $controller->withdraw('lb-1', 'Schikking.') : $controller->$action('lb-1');

			$this->assertSame(Http::STATUS_OK, $response->getStatus(), $action);
			$this->assertSame('hr-adviser-7', $fake->saved[0][$stampField], $action);
		}

	}//end testTheActingUserIsCheckedAndStamped()

	/**
	 * Every transition updates the loonbeslag in place: saveObject() gets
	 * the row's own id as uuid, so no second record is created.
	 *
	 * @return void
	 */
	public function testEveryTransitionSavesInPlaceUnderTheRowId(): void {
		$cases = [
			'activate' => ['status' => 'concept'],
			'settle' => ['status' => 'actief'],
			'withdraw' => ['status' => 'concept'],
			'withdraw via @self' => ['status' => 'actief', 'id' => null, '@self' => ['id' => 'lb-1']],
		];
		foreach ($cases as $label => $row) {
			[$controller, $fake] = $this->buildController(isAdmin: true, loonbeslagRow: $this->loonbeslag($row));
			$action = explode(' ', $label)[0];

			$response = ($action === 'withdraw') ? $controller->withdraw('lb-1', 'Schikking.') : $controller->$action('lb-1');

			$this->assertSame(Http::STATUS_OK, $response->getStatus(), $label);
			$this->assertSame(['lb-1'], $fake->savedUuids, $label);
			$this->assertSame('lb-1', $response->getData()['loonbeslag']['id'], $label);
		}

	}//end testEveryTransitionSavesInPlaceUnderTheRowId()

	/**
	 * The 403 refusals carry their own text: a change refusal for activate
	 * and settle, a withdrawal refusal for withdraw.
	 *
	 * @return void
	 */
	public function testTheForbiddenRefusalsCarryTheirText(): void {
		[$controller] = $this->buildController(isAdmin: false, loonbeslagRow: $this->loonbeslag(), groups: ['humaniq-payroll']);

		$change = ['error' => 'Alleen HR en beheerders mogen loonbeslagen wijzigen.'];
		$this->assertSame($change, $controller->activate('lb-1')->getData());
		$this->assertSame($change, $controller->settle('lb-1')->getData());
		$this->assertSame(
			['error' => 'Alleen HR en beheerders mogen loonbeslagen intrekken.'],
			$controller->withdraw('lb-1', 'Schikking.')->getData()
		);

	}//end testTheForbiddenRefusalsCarryTheirText()

	/**
	 * A lookup that throws answers 404 and logs one neutral warning: the
	 * caller-supplied id and the exception text stay out of the log.
	 *
	 * @return void
	 */
	public function testAFailedLookupLogsANeutralWarning(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('info');
		$logger->expects($this->once())->method('warning')->with(
			'LoonbeslagController: a loonbeslag lookup failed and is answered as not found.',
			['exceptionClass' => \RuntimeException::class]
		);

		[$controller, $fake] = $this->buildController(isAdmin: true, loonbeslagRow: $this->loonbeslag(), logger: $logger);
		$fake->findFailure = new \RuntimeException('row of employee emp-1 at GDW-2026-00123');

		$response = $controller->activate('forged-id-<script>');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Loonbeslag niet gevonden.'], $response->getData());
		$this->assertSame([], $fake->saved);

	}//end testAFailedLookupLogsANeutralWarning()

	/**
	 * Build a `LoonbeslagController` with a fake container-resolved
	 * ObjectService whose `find()` returns the fixed `$loonbeslagRow` (null
	 * simulating unknown/unauthorized) and `saveObject()` records every
	 * write.
	 *
	 * @param bool $isAdmin Whether the fake caller is a Nextcloud administrator.
	 * @param array<string, mixed>|null $loonbeslagRow The row `find()` should return.
	 * @param list<string> $groups The groups the fake caller is a member of.
	 * @param string $actingUid The signed-in user; the role mocks answer only for this uid.
	 * @param LoggerInterface|null $logger The logger, a silent mock when null.
	 *
	 * @return array{0: LoonbeslagController, 1: object}
	 */
	private function buildController(
		bool $isAdmin,
		?array $loonbeslagRow,
		array $groups = [],
		string $actingUid = 'hr-admin',
		?LoggerInterface $logger = null,
	): array {
		$request = $this->createMock(IRequest::class);

		$fake = new class($loonbeslagRow) {

			/**
			 * @var array<string, mixed>|null
			 */
			public ?array $row;

			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * @var bool
			 */
			public bool $findCalled = false;

			/**
			 * @var list<string|null> The uuid argument of every saveObject() call.
			 */
			public array $savedUuids = [];

			/**
			 * @var \Throwable|null Thrown by find() when set.
			 */
			public ?\Throwable $findFailure = null;

			/**
			 * @var int
			 */
			private int $nextId = 1;

			/**
			 * @param array<string, mixed>|null $row The row find() should return.
			 */
			public function __construct(?array $row) {
				$this->row = $row;
			}

			/**
			 * @param string $id The object id.
			 * @param string|null $register Register slug (unused by the fake).
			 * @param string|null $schema Schema name (unused by the fake).
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				$this->findCalled = true;
				if ($this->findFailure !== null) {
					throw $this->findFailure;
				}

				return $this->row;
			}

			/**
			 * @param array<string, mixed> $object The object to save.
			 * @param string|null $register Register slug (unused by the fake).
			 * @param string|null $schema Schema name (unused by the fake).
			 * @param string|null $uuid Existing id when updating.
			 * @param bool $_rbac Unused by the fake.
			 * @param bool $_multitenancy Unused by the fake.
			 *
			 * @return array<string, mixed>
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
				$this->savedUuids[] = $uuid;
				$id = ($uuid ?? ('generated-' . $this->nextId++));
				$saved = array_merge($object, ['id' => $id]);
				$this->saved[] = $saved;
				return $saved;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($fake);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		// objectService() now establishes availability first (ADR-083). A bare
		// createMock() answers a bool method with false, so without this the
		// guard trips and the test fails on a missing app, not on its subject.
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($actingUid);

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturnCallback(fn (?string $uid): bool => $isAdmin === true && $uid === $actingUid);
		$groupManager->method('isInGroup')->willReturnCallback(
			fn (string $uid, string $gid): bool => $uid === $actingUid && in_array($gid, $groups, true)
		);

		$logger ??= $this->createMock(LoggerInterface::class);

		return [new LoonbeslagController($request, $settings, new CallerContext($userSession, new HumaniqRoles($groupManager), $container, $logger)), $fake];
	}//end buildController()

}//end class
