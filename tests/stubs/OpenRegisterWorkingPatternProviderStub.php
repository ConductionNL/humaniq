<?php

/**
 * Stand-ins for openregister's working-pattern provider contract
 * (lib/Service/Flow/Timer on openregister main), signatures copied.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

/**
 * Answers with one person's working pattern.
 */
interface WorkingPatternProviderInterface {

	/**
	 * The provider's app id.
	 *
	 * @return string
	 */
	public function appId(): string;

	/**
	 * The person's working pattern, or null.
	 *
	 * @param string $userId The Nextcloud user id.
	 *
	 * @return array<string, mixed>|null
	 */
	public function patternFor(string $userId): ?array;
}//end interface

/**
 * Stand-in for openregister's provider registry.
 */
class WorkingPatternProviders {

	/**
	 * Registered providers.
	 *
	 * @var array<int, WorkingPatternProviderInterface>
	 */
	public array $providers = [];

	/**
	 * Register a provider.
	 *
	 * @param WorkingPatternProviderInterface $provider The provider.
	 *
	 * @return void
	 */
	public function register(WorkingPatternProviderInterface $provider): void {
		$this->providers[] = $provider;
	}//end register()
}//end class

/**
 * Carries the registry an app registers its provider on.
 */
class RegisterWorkingPatternProvidersEvent extends \OCP\EventDispatcher\Event {

	/**
	 * Constructor.
	 *
	 * @param WorkingPatternProviders $registry The registry.
	 */
	public function __construct(private readonly WorkingPatternProviders $registry) {
		parent::__construct();
	}//end __construct()

	/**
	 * Register a provider.
	 *
	 * @param WorkingPatternProviderInterface $provider The provider.
	 *
	 * @return void
	 */
	public function register(WorkingPatternProviderInterface $provider): void {
		$this->registry->register(provider: $provider);
	}//end register()
}//end class
