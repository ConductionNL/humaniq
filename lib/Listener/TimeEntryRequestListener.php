<?php

/**
 * TimeEntryRequestListener
 *
 * Thin adapter from the two typed time-entry commands to
 * {@see TimeEntryRequestService}: a sibling app dispatches
 * TimeEntryRequestedEvent to book hours and TimeEntriesRequestedEvent to read
 * them, and humaniq answers on the same instance (ADR-041).
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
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

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Event\TimeEntriesRequestedEvent;
use OCA\Humaniq\Event\TimeEntryRequestedEvent;
use OCA\Humaniq\Service\TimeEntryRequestService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Answers the time-entry commands of sibling apps.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
 */
class TimeEntryRequestListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param TimeEntryRequestService $requests The seams.
	 */
	public function __construct(
		private readonly TimeEntryRequestService $requests,
	) {
	}//end __construct()

	/**
	 * Answer a booking or a read; ignore every other event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof TimeEntryRequestedEvent) {
			$this->requests->book($event);
			return;
		}

		if ($event instanceof TimeEntriesRequestedEvent) {
			$this->requests->read($event);
		}
	}//end handle()
}//end class
