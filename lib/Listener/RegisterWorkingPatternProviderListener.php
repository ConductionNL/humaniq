<?php

/**
 * Register Working Pattern Provider Listener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Puts humaniq's working-pattern provider on OpenRegister's registry when
 * OpenRegister asks for providers (openregister working-calendar-admin
 * REQ-WCA-006). Registered by class name behind a class_exists() guard, so an
 * instance without OpenRegister never loads it.
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Service\HumaniqWorkingPatternProvider;
use OCA\OpenRegister\Service\Flow\Timer\RegisterWorkingPatternProvidersEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Registers humaniq's working-pattern provider with OpenRegister.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
 */
class RegisterWorkingPatternProviderListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param HumaniqWorkingPatternProvider $provider The provider.
	 *
	 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
	 */
	public function __construct(
		private readonly HumaniqWorkingPatternProvider $provider,
	) {

	}//end __construct()

	/**
	 * Register the provider on the event's registry.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof RegisterWorkingPatternProvidersEvent === false) {
			return;
		}

		$event->register(provider: $this->provider);
	}//end handle()
}//end class
