<?php

/**
 * Unit tests for PageController.
 *
 * Pins the #64 correction to REQ-MULTI-004: `index()` stamps the caller's
 * active administratie id as initial state (`IInitialState`) so the
 * frontend's `cnWorkspaceContext` (App.vue's SPA-root provide) seeds
 * correctly on first paint, WITHOUT the wrongly-assumed upstream
 * `@administration` nextcloud-vue token (REQ-MULTI-005, superseded). An
 * unset active administratie (never switched) MUST stamp no `activeAdministrationId`,
 * so `loadState()` falls back to `''` client-side and the `?`-optional
 * `@workspace.activeAdministrationId?` manifest filters drop the clause.
 *
 * single-person-modes (REQ-SPM-002/D2): `index()` additionally ALWAYS stamps
 * the resolved `activeAdministrationMode` (defaulting `standard`), so
 * `App.vue` can seed `manifest.runtime.user.administrationMode` for the
 * `visibleIf` primitive on first paint — a mode predicate needs a value
 * present to evaluate, and `standard` is the no-menu-change default.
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
 * @spec openspec/specs/multi-administratie/spec.md#REQ-MULTI-004
 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use OCA\Humaniq\Controller\PageController;
use OCA\Humaniq\Service\AdministrationService;
use OCA\Humaniq\Support\CarriedUserPreferences;
use OCA\Humaniq\Support\FeatureToggleState;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for PageController.
 *
 * @spec openspec/specs/multi-administratie/spec.md#REQ-MULTI-004
 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-002
 */
class PageControllerTest extends TestCase {

	/**
	 * Recorded `provideInitialState` calls, as `key => value`, populated by
	 * the IInitialState mock built in `buildController()`.
	 *
	 * @var array<string, mixed>
	 */
	private array $stamped = [];

	/**
	 * REQ-MULTI-004 + REQ-SPM-002: a caller with an active administratie gets
	 * BOTH the id and the resolved mode stamped as initial state before the
	 * template renders.
	 *
	 * @return void
	 */
	public function testIndexStampsBothActiveAdministrationIdAndMode(): void {
		$administrationService = $this->createMock(AdministrationService::class);
		$administrationService->method('getActiveAdministrationId')->with('admin')->willReturn('ADM-002');
		$administrationService->method('getActiveAdministrationMode')->with('admin')->willReturn('dga_single_person');

		$controller = $this->buildController($administrationService, 'admin');

		$response = $controller->index();

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('ADM-002', $this->stamped['activeAdministrationId']);
		$this->assertSame('dga_single_person', $this->stamped['activeAdministrationMode']);

	}//end testIndexStampsBothActiveAdministrationIdAndMode()

	/**
	 * REQ-MULTI-004 "unset active administratie stamps no id" + REQ-SPM-002
	 * default: a caller who never switched gets NO `activeAdministrationId`
	 * (the `?`-optional filters drop the clause) but STILL gets
	 * `activeAdministrationMode` = `standard` — the no-regression default so
	 * no visibleIf predicate hides a menu for them.
	 *
	 * @return void
	 */
	public function testIndexStampsStandardModeButNoIdWhenNoActiveAdministration(): void {
		$administrationService = $this->createMock(AdministrationService::class);
		$administrationService->method('getActiveAdministrationId')->with('admin')->willReturn(null);
		$administrationService->method('getActiveAdministrationMode')->with('admin')->willReturn('standard');

		$controller = $this->buildController($administrationService, 'admin');

		$response = $controller->index();

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertArrayNotHasKey('activeAdministrationId', $this->stamped);
		$this->assertSame('standard', $this->stamped['activeAdministrationMode']);

	}//end testIndexStampsStandardModeButNoIdWhenNoActiveAdministration()

	/**
	 * An unauthenticated caller (no session user) never reaches the
	 * administration lookup — `index()` degrades to the bare template with
	 * nothing stamped.
	 *
	 * @return void
	 */
	public function testIndexSkipsInitialStateWhenNoUserIsLoggedIn(): void {
		$administrationService = $this->createMock(AdministrationService::class);
		$administrationService->expects($this->never())->method('getActiveAdministrationId');
		$administrationService->expects($this->never())->method('getActiveAdministrationMode');

		$request = $this->createMock(IRequest::class);
		$initialState = $this->createMock(IInitialState::class);
		$initialState->expects($this->never())->method('provideInitialState');

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		// AdministrationService is resolved from the CONTAINER now, not injected
		// (ADR-083 rule 3 — the default route must render on an instance that
		// has no OpenRegister). The expectations above are unchanged and still
		// meaningful: with no user, neither method may be called at all.
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($administrationService);

		$controller = new PageController(
			$request,
			$userSession,
			$initialState,
			$container,
			$this->createMock(LoggerInterface::class)
		);

		$response = $controller->index();

		$this->assertInstanceOf(TemplateResponse::class, $response);

	}//end testIndexSkipsInitialStateWhenNoUserIsLoggedIn()

	/**
	 * `catchAll()` delegates to `index()` — the same initial-state stamping
	 * (id + mode) applies to deep links (Vue history mode), not only the bare
	 * app root.
	 *
	 * @return void
	 */
	public function testCatchAllAlsoStampsInitialStateViaIndex(): void {
		$administrationService = $this->createMock(AdministrationService::class);
		$administrationService->method('getActiveAdministrationId')->with('admin')->willReturn('ADM-001');
		$administrationService->method('getActiveAdministrationMode')->with('admin')->willReturn('standard');

		$controller = $this->buildController($administrationService, 'admin');

		$response = $controller->catchAll();

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('ADM-001', $this->stamped['activeAdministrationId']);
		$this->assertSame('standard', $this->stamped['activeAdministrationMode']);

	}//end testCatchAllAlsoStampsInitialStateViaIndex()

	/**
	 * The endpoint serves the EFFECTIVE manifest, not the base one.
	 *
	 * It used to return `src/manifest.json`, which is 11 pages: the base,
	 * before the 33 `src/manifest.d/` fragments and the menu-layout
	 * relocations are merged. The shipping app has 113. Nothing in the SPA
	 * noticed, because it does that merge itself from the bundle, so this
	 * endpoint quietly described an app that does not exist.
	 *
	 * This test reads the real shipped blob rather than a fixture, on purpose:
	 * a fixture would pass while the shipped file was wrong, which is exactly
	 * the failure being fixed.
	 *
	 * @return void
	 *
	 * @spec exclude framework glue -- manifest passthrough shape
	 */
	public function testTheManifestEndpointServesTheEffectiveManifestNotTheBase(): void {
		$controller = $this->buildController($this->createMock(AdministrationService::class), 'admin');

		$data = $controller->manifest()->getData();

		$this->assertIsArray($data['pages'], 'the manifest must carry a pages array');
		$this->assertGreaterThan(
			11,
			count($data['pages']),
			'11 pages means the BASE manifest is being served again'
		);

		$ids = array_column($data['pages'], 'id');
		$this->assertContains(
			'TimeEntries',
			$ids,
			'TimeEntries exists only in a manifest.d fragment, so its absence means the fragments were not merged'
		);
		$this->assertContains(
			'AssetDetail',
			$ids,
			'AssetDetail exists only in a manifest.d fragment, so its absence means the fragments were not merged'
		);

	}//end testTheManifestEndpointServesTheEffectiveManifestNotTheBase()

	/**
	 * The response is conditionally cacheable, and privately so.
	 *
	 * The ETag is what lets `NotModifiedMiddleware` answer a repeat call with a
	 * 304 instead of ~290KB of JSON. `private` matters because the endpoint is
	 * behind a session check: every caller gets identical bytes, but a shared
	 * cache still must not hold a response served to an authenticated caller.
	 *
	 * @return void
	 *
	 * @spec exclude framework glue -- manifest passthrough shape
	 */
	public function testTheManifestResponseIsConditionallyAndPrivatelyCacheable(): void {
		$controller = $this->buildController($this->createMock(AdministrationService::class), 'admin');

		$response = $controller->manifest();

		$this->assertNotEmpty($response->getETag(), 'without an ETag no repeat call can ever be answered 304');

		// `getHeaders()` resolves IRequest out of the Nextcloud container to
		// stamp X-Request-Id, which a pure unit test has not booted. The
		// private array is the value this method actually set.
		$headers = (new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers'));
		$headers->setAccessible(true);

		$this->assertSame(
			'private, max-age=3600, must-revalidate',
			$headers->getValue($response)['Cache-Control'],
			'a public cache must not be allowed to hold a session-gated response'
		);

	}//end testTheManifestResponseIsConditionallyAndPrivatelyCacheable()

	/**
	 * The ETag tracks the CONTENT, not the app version.
	 *
	 * A dev rebuild moves the manifest without moving the version, so a cache
	 * key derived from the version would serve yesterday's pages until the next
	 * release.
	 *
	 * @return void
	 *
	 * @spec exclude framework glue -- manifest passthrough shape
	 */
	public function testTheManifestEtagIsTheContentHash(): void {
		$controller = $this->buildController($this->createMock(AdministrationService::class), 'admin');

		$blob = file_get_contents(__DIR__ . '/../../../src/manifest.effective.json');

		$this->assertSame(md5($blob), $controller->manifest()->getETag());

	}//end testTheManifestEtagIsTheContentHash()

	/**
	 * A config in which the reader stored no humaniq preferences.
	 *
	 * @return IConfig
	 */
	private function noStoredPreferences(): IConfig {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserKeys')->willReturn([]);

		return $config;
	}//end noStoredPreferences()

	/**
	 * Build a `PageController` with the given (mocked) service and a session
	 * resolving to `$userId`; the IInitialState mock records every stamped
	 * key/value into `$this->stamped`.
	 *
	 * @param AdministrationService $administrationService The (mocked) administration service.
	 * @param string $userId The acting user id.
	 * @param IConfig|null $config The user values the carried preferences read; none stored when null.
	 *
	 * @return PageController
	 */
	private function buildController(
		AdministrationService $administrationService,
		string $userId,
		?IConfig $config = null,
	): PageController {
		$this->stamped = [];

		$request = $this->createMock(IRequest::class);

		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')
			->willReturnCallback(function (string $key, mixed $value): void {
				$this->stamped[$key] = $value;
			});

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$carried   = new CarriedUserPreferences($config ?? $this->noStoredPreferences());
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => $id === CarriedUserPreferences::class ? $carried : $administrationService
		);

		return new PageController(
			$request,
			$userSession,
			$initialState,
			$container,
			$this->createMock(LoggerInterface::class)
		);
	}//end buildController()

	/**
	 * ADR-083 rule 3: when the AdministrationService cannot be resolved the shell
	 * still renders, unscoped, and the failure is logged at debug level.
	 *
	 * @return void
	 */
	public function testIndexRendersUnscopedWhenAdministrationServiceIsUnavailable(): void {
		$recorded     = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			static function (string $key, mixed $value) use (&$recorded): void {
				$recorded[$key] = $value;
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$toggles = $this->createMock(FeatureToggleState::class);
		$toggles->method('current')->willReturn(null);
		$container = $this->createMock(ContainerInterface::class);
		$carried = new CarriedUserPreferences($this->noStoredPreferences());
		$container->expects($this->exactly(3))->method('get')
			->willReturnCallback(
				static fn (string $id): object => match ($id) {
					AdministrationService::class => throw new \RuntimeException('OpenRegister missing'),
					CarriedUserPreferences::class => $carried,
					default => $toggles,
				}
			);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'humaniq: active-administratie state not stamped; rendering the shell unscoped.',
			['exceptionClass' => \RuntimeException::class]
		);

		$controller = new PageController($this->createMock(IRequest::class), $userSession, $initialState, $container, $logger);

		$response = $controller->index();

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('index', $response->getTemplateName());
		$this->assertSame(['user_preferences'], array_keys($recorded), 'no administratie is stamped');

	}//end testIndexRendersUnscopedWhenAdministrationServiceIsUnavailable()

	/**
	 * REQ-FTS-013: the page carries the reader's stored preferences under their lookup keys.
	 *
	 * @return void
	 */
	public function testIndexCarriesTheReadersStoredPreferences(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserKeys')->willReturn(['pref_columnsemployees', 'pref_cn_saved_view_menu', 'active_administration_id']);
		$config->method('getUserValue')->willReturnMap(
			[
				['admin', 'humaniq', 'pref_columnsemployees', '', '["name"]'],
				['admin', 'humaniq', 'pref_cn_saved_view_menu', '', '[]'],
			]
		);

		$this->buildController(administrationService: $this->createMock(AdministrationService::class), userId: 'admin', config: $config)->index();

		$this->assertEquals(
			['values' => (object) ['columnsemployees' => '["name"]', 'cnsavedviewmenu' => '[]']],
			$this->stamped['user_preferences']
		);
	}//end testIndexCarriesTheReadersStoredPreferences()

	/**
	 * REQ-FTS-013: preferences that cannot be read are not carried, and the page still renders.
	 *
	 * @return void
	 */
	public function testIndexCarriesNoPreferencesWhenTheyCannotBeRead(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserKeys')->willThrowException(new \RuntimeException('database down'));

		$response = $this->buildController(administrationService: $this->createMock(AdministrationService::class), userId: 'admin', config: $config)->index();

		$this->assertSame('index', $response->getTemplateName());
		$this->assertArrayNotHasKey('user_preferences', $this->stamped);
	}//end testIndexCarriesNoPreferencesWhenTheyCannotBeRead()

	/**
	 * The page hands the effective feature toggles to the frontend.
	 *
	 * @return void
	 */
	public function testIndexProvidesTheFeatureToggles(): void {
		$recorded     = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			static function (string $key, mixed $value) use (&$recorded): void {
				$recorded[$key] = $value;
			}
		);
		$toggles = $this->createMock(FeatureToggleState::class);
		$toggles->method('current')->willReturn(['wbso' => true]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => $id === FeatureToggleState::class ? $toggles : throw new \RuntimeException('no administration')
		);
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		$controller = new PageController($this->createMock(IRequest::class), $userSession, $initialState, $container, $this->createMock(LoggerInterface::class));
		$controller->index();

		$this->assertSame(['features' => ['wbso' => true]], $recorded);
	}//end testIndexProvidesTheFeatureToggles()

	/**
	 * Without an answer from OpenRegister the page provides no toggle map and still opens.
	 *
	 * @return void
	 */
	public function testIndexOpensWithoutTogglesWhenTheyCannotBeRead(): void {
		$initialState = $this->createMock(IInitialState::class);
		$initialState->expects($this->never())->method('provideInitialState');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no OpenRegister'));
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'humaniq: feature toggles not provided; the page uses the declared defaults.',
			['exceptionClass' => \RuntimeException::class]
		);

		$controller = new PageController($this->createMock(IRequest::class), $userSession, $initialState, $container, $logger);

		$this->assertSame('index', $controller->index()->getTemplateName());
	}//end testIndexOpensWithoutTogglesWhenTheyCannotBeRead()

	/**
	 * The manifest endpoint refuses an anonymous caller with a 401.
	 *
	 * @return void
	 */
	public function testTheManifestEndpointRefusesAnAnonymousCaller(): void {
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		$controller = new PageController(
			$this->createMock(IRequest::class),
			$userSession,
			$this->createMock(IInitialState::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(LoggerInterface::class)
		);

		$response = $controller->manifest();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());

	}//end testTheManifestEndpointRefusesAnAnonymousCaller()

}//end class
