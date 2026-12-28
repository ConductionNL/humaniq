<?php

/**
 * Builds the settings API controller from OpenRegister's settings plane.
 *
 * @category AppInfo
 * @package  OCA\Humaniq\AppInfo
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

namespace OCA\Humaniq\AppInfo;

use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The settings API (`GET`/`PUT /api/settings`) that nextcloud-vue's
 * CnFeatureToggles reads and saves.
 *
 * Humaniq keeps no settings service of its own for this, so the factory
 * builds OpenRegister's settings plane for the app id and hands it to
 * OpenRegister's GenericSettingsController, as shillinq's
 * DashboardControllerFactory does. Every OpenRegister class is named by
 * string and checked before use (ADR-083): without them the settings API is
 * not available and says so, while the rest of the app works as before.
 *
 * @spec openspec/changes/feature-toggle-surface/specs/feature-toggle-surface/spec.md
 */
final class SettingsControllerFactory {

	public const CONTROLLER_CLASS = 'OCA\\OpenRegister\\AppHost\\Controller\\GenericSettingsController';

	public const SETTINGS_CLASS = 'OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsService';

	public const SETTINGS_SERVICES_CLASS = 'OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsServices';

	/**
	 * Constructor.
	 *
	 * @param string $controllerClass The settings controller class.
	 * @param string $settingsClass   The settings plane class.
	 * @param string $servicesClass   The settings plane's platform bundle class.
	 */
	public function __construct(
		private readonly string $controllerClass = self::CONTROLLER_CLASS,
		private readonly string $settingsClass = self::SETTINGS_CLASS,
		private readonly string $servicesClass = self::SETTINGS_SERVICES_CLASS,
	) {
	}//end __construct()

	/**
	 * Build the settings controller for one app.
	 *
	 * @param ContainerInterface $c     The app's container.
	 * @param string             $appId The app id.
	 *
	 * @return object The controller.
	 *
	 * @throws RuntimeException When OpenRegister does not provide the settings plane.
	 *
	 * @spec openspec/changes/feature-toggle-surface/specs/feature-toggle-surface/spec.md
	 */
	public function build(ContainerInterface $c, string $appId): object {
		$this->assertAvailable();

		$controller = $this->controllerClass;

		return new $controller(
			appName: $appId,
			request: $c->get('OCP\\IRequest'),
			settingsService: $this->plane($c, $appId)
		);
	}//end build()

	/**
	 * Refuse when one of OpenRegister's settings classes is missing.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister does not provide the settings plane.
	 */
	private function assertAvailable(): void {
		foreach ([$this->controllerClass, $this->settingsClass, $this->servicesClass] as $class) {
			if (class_exists($class) === false) {
				throw new RuntimeException('The settings API needs OpenRegister\'s settings plane (' . $class . ' is missing).');
			}
		}
	}//end assertAvailable()

	/**
	 * Build the settings plane for one app.
	 *
	 * @param ContainerInterface $c     The app's container.
	 * @param string             $appId The app id.
	 *
	 * @return object The settings plane.
	 */
	private function plane(ContainerInterface $c, string $appId): object {
		$services = $this->servicesClass;
		$settings = $this->settingsClass;

		return new $settings(
			appId: $appId,
			services: new $services(
				appConfig: $c->get('OCP\\IAppConfig'),
				appManager: $c->get('OCP\\App\\IAppManager'),
				container: $c,
				logger: $c->get('Psr\\Log\\LoggerInterface')
			),
			groupManager: $c->get('OCP\\IGroupManager'),
			userSession: $c->get('OCP\\IUserSession')
		);
	}//end plane()
}//end class
