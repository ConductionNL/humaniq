<?php

/**
 * Humaniq TimeEntriesRequested Event.
 *
 * ADR-041 typed query for sibling apps: "give me these time entries". A
 * consumer such as pipelinq names the TimeEntry ids its own records point at
 * and reads `date`, `hours`, `userId`, `description` and the approval state
 * back, server side, without reading humaniq's register itself.
 *
 * Request: `ids` (list of TimeEntry uuids).
 * Answer: `entries`, keyed by id; an id that does not exist, or that the
 * signed-in caller may not read, is absent. Refusal: `code`, `reason`.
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
 */

declare(strict_types=1);

namespace OCA\Humaniq\Event;

use OCP\EventDispatcher\Event;

/**
 * Typed cross-app query: "read these time entries".
 *
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
 */
class TimeEntriesRequestedEvent extends Event {

	use AnswersCommand;

	/**
	 * The requested ids, trimmed, blanks and repeats dropped.
	 *
	 * @var list<string>
	 */
	private readonly array $ids;

	/**
	 * Constructor.
	 *
	 * @param string      $sourceApp The asking app's id.
	 * @param array<mixed> $ids      The TimeEntry ids to read.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
	 */
	public function __construct(private readonly string $sourceApp, array $ids) {
		parent::__construct();
		$clean = [];
		foreach ($ids as $id) {
			$id = (is_scalar($id) === true ? trim((string)$id) : '');
			if ($id !== '' && in_array($id, $clean, true) === false) {
				$clean[] = $id;
			}
		}

		$this->ids = $clean;
	}//end __construct()

	/**
	 * The asking app's id, for the log.
	 *
	 * @return string The app id.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
	 */
	public function getSourceApp(): string {
		return $this->sourceApp;
	}//end getSourceApp()

	/**
	 * The requested ids.
	 *
	 * @return list<string> The ids.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
	 */
	public function getIds(): array {
		return $this->ids;
	}//end getIds()

	/**
	 * The entries read, keyed by id, or an empty list before an answer.
	 *
	 * @return array<string, array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-011
	 */
	public function getEntries(): array {
		$entries = ($this->getResult()['entries'] ?? []);

		return (is_array($entries) === true ? $entries : []);
	}//end getEntries()
}//end class
