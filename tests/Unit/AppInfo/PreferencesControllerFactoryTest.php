<?php

/**
 * PreferencesControllerFactory builds OpenRegister's preferences controller for humaniq.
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
 * @spec openspec/specs/first-time-setup/spec.md#REQ-FTS-013
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\AppInfo;

use OCA\Humaniq\AppInfo\PreferencesControllerFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Stand-in for OpenRegister's GenericPreferencesController.
 */
final class PreferencesControllerStandIn {

	/**
	 * Constructor.
	 *
	 * @param string $appName     The app id.
	 * @param object $request     The request.
	 * @param object $config      The config.
	 * @param object $userSession The user session.
	 */
	public function __construct(
		public readonly string $appName,
		public readonly object $request,
		public readonly object $config,
		public readonly object $userSession,
	) {
	}//end __construct()
}//end class

/**
 * Tests for PreferencesControllerFactory.
 */
class PreferencesControllerFactoryTest extends TestCase {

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
	 * The controller stores preferences under humaniq's app id, for the session's user.
	 *
	 * @return void
	 */
	public function testTheControllerStoresUnderHumaniq(): void {
		$services = [];
		$factory  = new PreferencesControllerFactory(PreferencesControllerStandIn::class);

		$controller = $factory->build($this->container($services), 'humaniq');

		$this->assertInstanceOf(PreferencesControllerStandIn::class, $controller);
		$this->assertSame('humaniq', $controller->appName);
		$this->assertSame($services['OCP\\IRequest'], $controller->request);
		$this->assertSame($services['OCP\\IConfig'], $controller->config);
		$this->assertSame($services['OCP\\IUserSession'], $controller->userSession);
	}//end testTheControllerStoresUnderHumaniq()

	/**
	 * Without OpenRegister the factory says what is missing.
	 *
	 * @return void
	 */
	public function testAMissingOpenRegisterClassIsNamed(): void {
		$services = [];
		$factory  = new PreferencesControllerFactory('OCA\\Nowhere\\NoPreferencesController');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OCA\\Nowhere\\NoPreferencesController is missing');
		$factory->build($this->container($services), 'humaniq');
	}//end testAMissingOpenRegisterClassIsNamed()

	/**
	 * The default names OpenRegister's generic preferences controller.
	 *
	 * @return void
	 */
	public function testTheDefaultIsOpenRegistersGenericController(): void {
		$this->assertSame('OCA\\OpenRegister\\AppHost\\Controller\\GenericPreferencesController', PreferencesControllerFactory::CONTROLLER_CLASS);
	}//end testTheDefaultIsOpenRegistersGenericController()
}//end class
