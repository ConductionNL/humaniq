<?php
/**
 * Humaniq ShellRegistrations.
 *
 * What the app shell serves beside its pages: the setup-status carry in the
 * page head, and the store controller behind the Marketplace page and the
 * setup wizard's Sjablonen step.
 *
 * @category AppInfo
 * @package  OCA\Humaniq\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-store-page-shall-install-published-configuration-sets-through-openregister-req-fts-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\AppInfo;

use OCA\Humaniq\Listener\SetupStatusInitialStateListener;
use OCP\App\IAppManager;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\Server;

/**
 * Registers the setup-status carry and the store controller binding.
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-store-page-shall-install-published-configuration-sets-through-openregister-req-fts-006
 */
final class ShellRegistrations {

	/**
	 * Register the setup-status carry, and bind the store controller.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-store-page-shall-install-published-configuration-sets-through-openregister-req-fts-006
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-page-carries-the-setup-status-for-an-administrator-req-fts-012
	 */
	public function register(IRegistrationContext $context): void {
		// self-service-mobile (design.md D1): the web manifest is NOT linked here.
		// Core's layout links image_path(<app>, 'manifest.json') before any app
		// header, so humaniq ships img/manifest.json and core links Mijn HR's.
		// ADR-124: an administrator's page carries the setup status, so the
		// shell asks no endpoint for it (REQ-FTS-012).
		$context->registerEventListener(BeforeTemplateRenderedEvent::class, SetupStatusInitialStateListener::class);

		$this->bindStoreController(context: $context);
	}//end register()

	/**
	 * Bind OpenRegister's store controller as this app's StoreController.
	 *
	 * configuration-store D1: the Marketplace page and the Sjablonen step read
	 * and install configuration sets through `/api/store/items`, which
	 * OpenRegister serves; humaniq holds no store code. humaniq registers
	 * before OpenRegister (apps register in sorted order), so a loader for
	 * OpenRegister's `lib/` is registered first (the ADR-040 prelude, in the
	 * Nextcloud 35 form: `OC_App::registerAutoloading()` no longer exists there,
	 * and calling it threw into the catch below, so the store stayed unbound
	 * and `/api/store/items` answered 500). Without OpenRegister nothing is bound.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Server::get and Bootstrap::aliasStoreController are the published one-call contracts for this binding.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-store-page-shall-install-published-configuration-sets-through-openregister-req-fts-006
	 */
	private function bindStoreController(IRegistrationContext $context): void {
		try {
			$orPath = rtrim(Server::get(IAppManager::class)->getAppPath('openregister'), '/');
		} catch (\Throwable) {
			// OpenRegister absent or disabled: the store stays unbound.
			return;
		}

		self::autoloadOpenRegister(orPath: $orPath);

		// A literal name, not a constant: psalm narrows on it only as a literal
		// once a loader has been registered above.
		if (class_exists('OCA\\OpenRegister\\AppHost\\Bootstrap') === true) {
			\OCA\OpenRegister\AppHost\Bootstrap::aliasStoreController(context: $context, appId: Application::APP_ID, controllerNs: 'OCA\\Humaniq\\Controller');
		}
	}//end bindStoreController()

	/**
	 * Load OpenRegister's classes from its app directory.
	 *
	 * Only answers for OpenRegister's prefix and only with a file that exists, so it is
	 * harmless when OpenRegister's own loader is up too.
	 *
	 * @param string $orPath OpenRegister's app path.
	 *
	 * @return void
	 */
	private static function autoloadOpenRegister(string $orPath): void {
		spl_autoload_register(
			static function (string $class) use ($orPath): void {
				$prefix = 'OCA\\OpenRegister\\';
				if (str_starts_with($class, $prefix) === false) {
					return;
				}

				$file = $orPath.'/lib/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
				if (is_file($file) === true) {
					include_once $file;
				}
			}
		);
	}//end autoloadOpenRegister()
}//end class
