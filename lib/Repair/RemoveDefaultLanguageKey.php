<?php

/**
 * Humaniq Remove Default Language Key Repair Step
 *
 * The setup wizard used to ask a Taal question and store the answer as the
 * app config `default_language`. Humaniq now follows the Nextcloud
 * installation's default language, so the stored answer is no longer read.
 * This step deletes it, so an upgraded install behaves like a fresh one. A
 * second run finds nothing to delete.
 *
 * @category Repair
 * @package  OCA\Humaniq\Repair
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
 * @spec openspec/changes/installation-default-language/specs/first-time-setup/spec.md#scenario-an-install-that-answered-the-old-taal-step
 */

declare(strict_types=1);

namespace OCA\Humaniq\Repair;

use OCA\Humaniq\AppInfo\Application;
use Override;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Deletes the stored answer of the removed Taal step.
 *
 * @spec openspec/changes/installation-default-language/specs/first-time-setup/spec.md#scenario-an-install-that-answered-the-old-taal-step
 */
class RemoveDefaultLanguageKey implements IRepairStep {

	/**
	 * The app-config key the removed Taal step stored its answer under.
	 *
	 * @var string
	 */
	public const KEY = 'default_language';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config store holding the stale key.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The step's name in the repair output.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/installation-default-language/specs/first-time-setup/spec.md#scenario-an-install-that-answered-the-old-taal-step
	 */
	#[Override]
	public function getName(): string {
		return 'Remove the stored answer of the removed Humaniq Taal step';
	}//end getName()

	/**
	 * Delete the stale key when it is present.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/installation-default-language/specs/first-time-setup/spec.md#scenario-an-install-that-answered-the-old-taal-step
	 */
	#[Override]
	public function run(IOutput $output): void {
		if (in_array(self::KEY, $this->appConfig->getKeys(Application::APP_ID), true) === false) {
			return;
		}

		$this->appConfig->deleteKey(Application::APP_ID, self::KEY);
		$output->info('Removed the stale app config key ' . self::KEY . '.');
	}//end run()
}//end class
