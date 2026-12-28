<?php

/**
 * SettingsControllerFactory builds OpenRegister's settings controller for humaniq.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\AppInfo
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
 * @spec openspec/changes/feature-toggle-surface/specs/feature-toggle-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\AppInfo;

use OCA\Humaniq\AppInfo\SettingsControllerFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Stand-in for OpenRegister's settings plane bundle.
 */
final class SettingsServicesStandIn {

	/**
	 * Constructor.
	 *
	 * @param object             $appConfig  The app config.
	 * @param object             $appManager The app manager.
	 * @param ContainerInterface $container  The container.
	 * @param object             $logger     The logger.
	 */
	public function __construct(
		public readonly object $appConfig,
		public readonly object $appManager,
		public readonly ContainerInterface $container,
		public readonly object $logger,
	) {
	}//end __construct()
}//end class

/**
 * Stand-in for OpenRegister's settings plane.
 */
final class SettingsPlaneStandIn {

	/**
	 * Constructor.
	 *
	 * @param string                  $appId        The app id.
	 * @param SettingsServicesStandIn $services     The bundle.
	 * @param object                  $groupManager The group manager.
	 * @param object                  $userSession  The user session.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly SettingsServicesStandIn $services,
		public readonly object $groupManager,
		public readonly object $userSession,
	) {
	}//end __construct()
}//end class

/**
 * Stand-in for OpenRegister's GenericSettingsController.
 */
final class SettingsControllerStandIn {

	/**
	 * Constructor.
	 *
	 * @param string               $appName         The app id.
	 * @param object               $request         The request.
	 * @param SettingsPlaneStandIn $settingsService The settings plane.
	 */
	public function __construct(
		public readonly string $appName,
		public readonly object $request,
		public readonly SettingsPlaneStandIn $settingsService,
	) {
	}//end __construct()
}//end class

/**
 * Tests for SettingsControllerFactory.
 */
class SettingsControllerFactoryTest extends TestCase {

	/**
	 * A container that answers a distinct object per service id.
	 *
	 * @param array<string, object> $services The objects handed out, filled as they are asked.
	 *
	 * @return ContainerInterface
	 */
	private function container(array &$services): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use (&$services): object {
				$services[$id] = ($services[$id] ?? new \stdClass());
				return $services[$id];
			}
		);

		return $container;
	}//end container()

	/**
	 * The controller is built for humaniq with a settings plane of its own.
	 *
	 * @return void
	 */
	public function testTheControllerGetsHumaniqsSettingsPlane(): void {
		$services  = [];
		$container = $this->container($services);
		$factory   = new SettingsControllerFactory(SettingsControllerStandIn::class, SettingsPlaneStandIn::class, SettingsServicesStandIn::class);

		$controller = $factory->build($container, 'humaniq');

		$this->assertInstanceOf(SettingsControllerStandIn::class, $controller);
		$this->assertSame('humaniq', $controller->appName);
		$this->assertSame($services['OCP\\IRequest'], $controller->request);
		$this->assertSame('humaniq', $controller->settingsService->appId, 'the plane reads and stores humaniq\'s toggles');
		$this->assertSame($services['OCP\\IAppConfig'], $controller->settingsService->services->appConfig);
		$this->assertSame($container, $controller->settingsService->services->container);
		$this->assertSame($services['OCP\\IUserSession'], $controller->settingsService->userSession);
	}//end testTheControllerGetsHumaniqsSettingsPlane()

	/**
	 * Without OpenRegister's settings plane the factory says what is missing.
	 *
	 * @return void
	 */
	public function testAMissingOpenRegisterClassIsNamed(): void {
		$services = [];
		$factory  = new SettingsControllerFactory(SettingsControllerStandIn::class, 'OCA\\Nowhere\\NoSettingsPlane', SettingsServicesStandIn::class);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OCA\\Nowhere\\NoSettingsPlane is missing');
		$factory->build($this->container($services), 'humaniq');
	}//end testAMissingOpenRegisterClassIsNamed()
}//end class
