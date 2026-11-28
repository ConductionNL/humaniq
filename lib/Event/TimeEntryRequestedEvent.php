<?php

/**
 * Humaniq TimeEntryRequested Event.
 *
 * ADR-041 typed command for sibling apps: "book these hours in humaniq". A
 * consumer such as pipelinq names the user, the day, the hours and the object
 * the hours were worked on, dispatches the event and reads the stored entry or
 * the refusal off the same instance. Hours live once, on humaniq's TimeEntry,
 * and no other app writes humaniq's register (ADR-022, ADR-066).
 *
 * Request: `user` (Nextcloud uid), `date` (Y-m-d), `hours` (number),
 * `description` (?string), `domainObjectType` (`<app>:<schema>`),
 * `domainObjectRef` (uuid), `origin` (`import` or `migration`).
 * Answer: `entry` (the stored TimeEntry, as {@see TimeEntriesRequestedEvent}
 * returns it) and `created` (false when the object already had its entry).
 * Refusal: `code`, `reason`.
 *
 * @category Event
 * @package  OCA\Humaniq\Event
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

namespace OCA\Humaniq\Event;

use OCP\EventDispatcher\Event;

/**
 * Typed cross-app command: "store this booking as a humaniq time entry".
 *
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
 */
class TimeEntryRequestedEvent extends Event {

	use AnswersCommand;

	/**
	 * The request, as the asking app sent it.
	 *
	 * @var array<string, mixed>
	 */
	private readonly array $request;

	/**
	 * Constructor.
	 *
	 * @param string               $sourceApp The asking app's id.
	 * @param array<string, mixed> $request   The booking, see the class docblock.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	public function __construct(private readonly string $sourceApp, array $request) {
		parent::__construct();
		$this->request = $request;
	}//end __construct()

	/**
	 * The asking app's id, for the log and the refusal.
	 *
	 * @return string The app id.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	public function getSourceApp(): string {
		return $this->sourceApp;
	}//end getSourceApp()

	/**
	 * The request as the asking app sent it; humaniq validates it.
	 *
	 * @return array<string, mixed> The request.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	public function getRequest(): array {
		return $this->request;
	}//end getRequest()
}//end class
