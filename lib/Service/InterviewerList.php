<?php

/**
 * Humaniq InterviewerList
 *
 * The interviewers an Interview stores, read as user ids or as description
 * text. Pure functions without Nextcloud services, so a calendar write without
 * an attendee resolver can still name the interviewers.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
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
 * @spec openspec/changes/interview-in-the-interviewers-calendars/specs/interview-scheduling/spec.md#requirement-an-interview-shall-be-a-calendar-event-with-the-interviewers-as-attendees-req-intv-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Reads the stored interviewers of an Interview.
 *
 * @spec openspec/changes/interview-in-the-interviewers-calendars/specs/interview-scheduling/spec.md#requirement-an-interview-shall-be-a-calendar-event-with-the-interviewers-as-attendees-req-intv-010
 */
final class InterviewerList {

	/**
	 * The user ids an Interview names, trimmed and once each.
	 *
	 * @param mixed $interviewers The stored value: a list of user ids.
	 *
	 * @return string[]
	 *
	 * @spec openspec/changes/interview-in-the-interviewers-calendars/specs/interview-scheduling/spec.md#requirement-an-interview-shall-be-a-calendar-event-with-the-interviewers-as-attendees-req-intv-010
	 */
	public function ids(mixed $interviewers): array {
		if (is_array($interviewers) === false) {
			return [];
		}

		$ids = array_map(static fn (mixed $id): string => (is_scalar($id) === true) ? trim((string)$id) : '', $interviewers);

		return array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== '')));
	}//end ids()

	/**
	 * The interviewers as description text, for an event that names no attendees:
	 * the user ids joined with commas, or text stored before they were ids.
	 *
	 * @param mixed $interviewers The stored value: user ids, or text stored before they were.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/interview-in-the-interviewers-calendars/specs/interview-scheduling/spec.md#requirement-an-interview-shall-be-a-calendar-event-with-the-interviewers-as-attendees-req-intv-010
	 */
	public function text(mixed $interviewers): string {
		if (is_array($interviewers) === true) {
			return implode(', ', $this->ids(interviewers: $interviewers));
		}

		return trim((string)$interviewers);
	}//end text()
}//end class
