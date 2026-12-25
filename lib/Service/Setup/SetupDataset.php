<?php
/**
 * Humaniq SetupDataset.
 *
 * The setup wizard's example-data step, server side. It resolves the dataset a
 * card's Load button posted, or the one picked a step earlier, then declines or
 * imports it and records the answer once the work is done.
 *
 * @category Service
 * @package  OCA\Humaniq\Service\Setup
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
 * @spec openspec/changes/wizard-dataset-card-load/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\Setup;

use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Kernel\Contracts\DemoDataServiceInterface;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Loads, declines and records the example dataset of the setup wizard.
 *
 * @spec openspec/changes/wizard-dataset-card-load/specs/first-time-setup/spec.md
 */
class SetupDataset {

	/**
	 * App-config key recording that the example-data step was answered (`installed` or `skipped`).
	 *
	 * @var string
	 */
	public const DECIDED_KEY = 'demo_data_decided';

	/**
	 * App-config key holding the picked dataset id.
	 *
	 * @var string
	 */
	public const DATASET_KEY = 'demo_dataset';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig               $appConfig       Holds the pick and the answer.
	 * @param DemoDataServiceInterface $demoDataService Lists and imports the shipped datasets.
	 * @param LoggerInterface          $logger          Logs a failed import.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly DemoDataServiceInterface $demoDataService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Act on the posted dataset, or on the stored pick when nothing is posted.
	 *
	 * Nothing is stored before a load succeeds: a failed load must leave the
	 * step open for an operator who asked for data and got none.
	 *
	 * @param string $actionId The action that asked, which decides what an unanswered choice means.
	 * @param mixed  $posted   The posted `dataset`, or null when the request names none.
	 *
	 * @return array{success: bool, message: string, status: int}
	 *
	 * @spec openspec/changes/wizard-dataset-card-load/specs/first-time-setup/spec.md
	 */
	public function load(string $actionId, mixed $posted): array {
		$refusal = $this->refusal(posted: $posted);
		if ($refusal !== null) {
			return $refusal;
		}

		$picked = $this->picked(posted: $posted);
		if ($picked === DemoDataServiceInterface::NONE_DATASET) {
			return $this->decline();
		}

		// `install-demo-data` carries no answer of its own, so posting it says
		// which one. `load-demo-data` with nothing recorded is unanswered, and
		// guessing would import data nobody asked for.
		if ($picked === '' && $actionId === 'load-demo-data') {
			return ['success' => false, 'message' => 'Pick a dataset first.', 'status' => Http::STATUS_BAD_REQUEST];
		}

		return $this->install(dataset: $picked);
	}//end load()

	/**
	 * The refusal of a posted dataset id no dataset answers to, or null.
	 *
	 * @param mixed $posted The posted value, or null when nothing is posted.
	 *
	 * @return array{success: bool, message: string, status: int}|null
	 *
	 * @spec openspec/changes/wizard-dataset-card-load/specs/first-time-setup/spec.md
	 */
	private function refusal(mixed $posted): ?array {
		if ($posted === null) {
			return null;
		}

		$known = array_column($this->demoDataService->listChoices(), 'id');
		if (is_scalar($posted) === true && in_array((string)$posted, $known, true) === true) {
			return null;
		}

		$named = (is_scalar($posted) === true) ? (string)$posted : 'that';

		return ['success' => false, 'message' => 'No dataset is called "' . $named . '".', 'status' => Http::STATUS_BAD_REQUEST];
	}//end refusal()

	/**
	 * The posted dataset, else the one stored a step earlier ('' when none).
	 *
	 * @param mixed $posted The posted value, already known to be a dataset id, or null.
	 *
	 * @return string
	 */
	private function picked(mixed $posted): string {
		if ($posted === null) {
			return $this->appConfig->getValueString(Application::APP_ID, self::DATASET_KEY, '');
		}

		return (string)$posted;
	}//end picked()

	/**
	 * Record that the operator declined example data, importing nothing.
	 *
	 * @return array{success: bool, message: string, status: int}
	 *
	 * @spec openspec/changes/wizard-dataset-card-load/specs/first-time-setup/spec.md
	 */
	private function decline(): array {
		$this->appConfig->setValueString(Application::APP_ID, self::DATASET_KEY, DemoDataServiceInterface::NONE_DATASET);
		$this->appConfig->setValueString(Application::APP_ID, self::DECIDED_KEY, 'skipped');

		return ['success' => true, 'message' => 'No example data imported, as chosen.', 'status' => Http::STATUS_OK];
	}//end decline()

	/**
	 * Import the shipped demo dataset and record it as the pick.
	 *
	 * Reports the FAILURE rather than a quiet success: an operator who asked
	 * for demo data and got none must be told, which is why
	 * DemoDataService::install() throws instead of returning an empty result.
	 *
	 * @param string $dataset The dataset id, '' for the default one.
	 *
	 * @return array{success: bool, message: string, status: int}
	 *
	 * @spec openspec/changes/wizard-dataset-card-load/specs/first-time-setup/spec.md
	 */
	private function install(string $dataset): array {
		try {
			$imported = $this->demoDataService->install();
		} catch (\Throwable $e) {
			$this->logger->error('SetupDataset: installing the demo data failed.', ['exceptionClass' => $e::class]);

			return ['success' => false, 'message' => 'Could not import the demo data: ' . $e->getMessage(), 'status' => Http::STATUS_INTERNAL_SERVER_ERROR];
		}

		// Loading IS choosing the set, so the pick is recorded too.
		$this->appConfig->setValueString(Application::APP_ID, self::DATASET_KEY, ($dataset === '') ? DemoDataServiceInterface::DEMO_DATASET : $dataset);
		$this->appConfig->setValueString(Application::APP_ID, self::DECIDED_KEY, 'installed');

		return ['success' => true, 'message' => 'Imported ' . $imported['objects'] . ' demo object(s).', 'status' => Http::STATUS_OK];
	}//end install()
}//end class
