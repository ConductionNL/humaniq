<?php

/**
 * Cross-app command registrations of humaniq.
 *
 * The listeners of typed events another app dispatches to humaniq, or that
 * humaniq answers, registered by event class name so humaniq installs and
 * boots whether or not the other app is there.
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\AppInfo;

use OCA\Humaniq\Event\TimeEntriesRequestedEvent;
use OCA\Humaniq\Event\TimeEntryRequestedEvent;
use OCA\Humaniq\Listener\OfferHrAssistantListener;
use OCA\Humaniq\Listener\TimeEntryRequestListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the cross-app command listeners.
 *
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
 */
final class CommandRegistrations {

	/**
	 * Register the listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
	 */
	public function register(IRegistrationContext $context): void {
		// self-service-policy-assistant D2: offer Hermiq the HR-vraagbaak template.
		// The event is named by string, so humaniq installs without Hermiq.
		$context->registerEventListener(OfferHrAssistantListener::EVENT, OfferHrAssistantListener::class);

		// REQ-TEC-010/011: the typed time-entry commands sibling apps dispatch to
		// book hours in humaniq and read them back, so hours live once, here.
		$context->registerEventListener(TimeEntryRequestedEvent::class, TimeEntryRequestListener::class);
		$context->registerEventListener(TimeEntriesRequestedEvent::class, TimeEntryRequestListener::class);
	}//end register()
}//end class
