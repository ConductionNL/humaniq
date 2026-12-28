<?php

/**
 * Reads humaniq's feature toggles: the declarations in the register
 * configuration, merged with an administrator's choices by OpenRegister.
 *
 * @category Support
 * @package  OCA\Humaniq\Support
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

namespace OCA\Humaniq\Support;

use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Service\RegisterConfigReader;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The toggle map the page hands to the frontend as initial state `features`.
 *
 * OpenRegister owns the stored overrides and the merge (FeatureTogglesInterface,
 * openregister feature-toggle-surface). Humaniq only names its declarations.
 * The contract is checked with interface_exists() first (ADR-083), so an
 * OpenRegister without it, or one that fails, gives no map at all and the
 * frontend falls back to each toggle's declared default.
 *
 * @spec openspec/changes/feature-toggle-surface/specs/feature-toggle-surface/spec.md
 */
class FeatureToggleState {

	/**
	 * OpenRegister's toggle contract.
	 *
	 * @var string
	 */
	public const CONTRACT = 'OCA\\OpenRegister\\Kernel\\Contracts\\FeatureTogglesInterface';

	/**
	 * Constructor.
	 *
	 * @param RegisterConfigReader $reader    The merged register configuration.
	 * @param ContainerInterface   $container Where OpenRegister's toggle service is found.
	 * @param LoggerInterface      $logger    The logger.
	 * @param string               $contract  The contract to look up; a test names its own.
	 */
	public function __construct(
		private readonly RegisterConfigReader $reader,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly string $contract = self::CONTRACT,
	) {
	}//end __construct()

	/**
	 * The declared toggles: the `features` block of the register configuration.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/changes/feature-toggle-surface/specs/feature-toggle-surface/spec.md
	 */
	public function declarations(): array {
		$config   = $this->reader->read();
		$declared = ($config['data']['features'] ?? null);
		if (is_array($declared) === false) {
			return [];
		}

		return array_values($declared);
	}//end declarations()

	/**
	 * The effective toggles, or null when OpenRegister cannot answer.
	 *
	 * @return array<string, bool>|null
	 *
	 * @spec openspec/changes/feature-toggle-surface/specs/feature-toggle-surface/spec.md
	 */
	public function current(): ?array {
		if (interface_exists($this->contract) === false) {
			return null;
		}

		try {
			return $this->merged();
		} catch (\Throwable $e) {
			$this->logger->debug(
				'humaniq: feature toggles not read; the page uses the declared defaults.',
				['exceptionClass' => $e::class]
			);

			return null;
		}
	}//end current()

	/**
	 * Ask OpenRegister for the merged map; null when nothing is declared.
	 *
	 * @return array<string, bool>|null
	 */
	private function merged(): ?array {
		$declarations = $this->declarations();
		if ($declarations === []) {
			return null;
		}

		return $this->container->get($this->contract)->merged(Application::APP_ID, $declarations);
	}//end merged()
}//end class
