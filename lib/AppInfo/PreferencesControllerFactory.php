<?php

/**
 * Builds the per-user preferences controller from OpenRegister's AppHost.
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
 * @spec openspec/specs/first-time-setup/spec.md#REQ-FTS-013
 */

declare(strict_types=1);

namespace OCA\Humaniq\AppInfo;

use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The preferences API (`GET`/`PUT /api/preferences/{key}`) that nextcloud-vue
 * reads and writes for column layouts, the saved-view menu and dashboard
 * layouts, served by OpenRegister's GenericPreferencesController under
 * humaniq's app id. The class is named by string and checked before use
 * (ADR-083): without OpenRegister the route answers an error, and the library
 * falls back to its per-browser copy.
 *
 * @spec openspec/specs/first-time-setup/spec.md#REQ-FTS-013
 */
final class PreferencesControllerFactory {

	public const CONTROLLER_CLASS = 'OCA\\OpenRegister\\AppHost\\Controller\\GenericPreferencesController';

	/**
	 * Constructor.
	 *
	 * @param string $controllerClass The preferences controller class.
	 */
	public function __construct(
		private readonly string $controllerClass = self::CONTROLLER_CLASS,
	) {
	}//end __construct()

	/**
	 * Build the preferences controller for one app.
	 *
	 * @param ContainerInterface $c     The app's container.
	 * @param string             $appId The app id the preferences are stored under.
	 *
	 * @return object The controller.
	 *
	 * @throws RuntimeException When OpenRegister does not provide the controller.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#REQ-FTS-013
	 */
	public function build(ContainerInterface $c, string $appId): object {
		if (class_exists($this->controllerClass) === false) {
			throw new RuntimeException('The preferences API needs OpenRegister (' . $this->controllerClass . ' is missing).');
		}

		$controller = $this->controllerClass;

		return new $controller(
			appName: $appId,
			request: $c->get('OCP\\IRequest'),
			config: $c->get('OCP\\IConfig'),
			userSession: $c->get('OCP\\IUserSession')
		);
	}//end build()
}//end class
