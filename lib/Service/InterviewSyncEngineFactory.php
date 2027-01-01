<?php

/**
 * Interview Sync Engine Factory
 *
 * Builds the interview sync engine, naming attendees and inviting them when
 * the user and calendar managers are there (REQ-INTV-010).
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
 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCP\Calendar\IManager;
use OCP\IUserManager;

/**
 * Builds the sync engine of an interview calendar run.
 *
 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-010
 */
final class InterviewSyncEngineFactory {

	/**
	 * @param InterviewRepository $repository Reads interviews and their applications and vacancies.
	 */
	public function __construct(
		private readonly InterviewRepository $repository,
	) {

	}//end __construct()

	/**
	 * The sync engine, naming attendees and inviting them when the managers are there.
	 *
	 * @param IUserManager|null $users           Names the interviewers as attendees.
	 * @param IManager|null     $calendarManager Delivers an event to its attendees' own calendars.
	 *
	 * @return InterviewSyncEngine
	 *
	 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-010
	 */
	public function create(?IUserManager $users, ?IManager $calendarManager): InterviewSyncEngine {
		$attendees = null;
		if ($users !== null) {
			$attendees = new InterviewAttendees(users: $users);
		}

		$scheduler = null;
		if ($calendarManager !== null) {
			$scheduler = new SchedulingCalendarWriter(calendars: $calendarManager);
		}

		return new InterviewSyncEngine($this->repository, new InterviewIcsRenderer(), $attendees, $scheduler);
	}//end create()
}//end class
