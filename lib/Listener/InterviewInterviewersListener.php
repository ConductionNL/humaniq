<?php

/**
 * Humaniq InterviewInterviewersListener: an Interview names its interviewers as Nextcloud users.
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/interview-in-the-interviewers-calendars/specs/interview-scheduling/spec.md#requirement-an-interview-shall-be-a-calendar-event-with-the-interviewers-as-attendees-req-intv-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Service\InterviewAttendees;
use OCA\Humaniq\Service\InterviewerList;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Refuses a save whose interviewers name a user id that is not a Nextcloud user, naming it.
 *
 * Registered for the Interview schema only. The stored list is the trimmed
 * user ids, each once.
 *
 * @spec openspec/changes/interview-in-the-interviewers-calendars/specs/interview-scheduling/spec.md#requirement-an-interview-shall-be-a-calendar-event-with-the-interviewers-as-attendees-req-intv-010
 *
 * @template-implements IEventListener<Event>
 */
class InterviewInterviewersListener implements IEventListener {

	/**
	 * The schema this listener guards.
	 *
	 * @var string
	 */
	public const SCHEMA_SLUG = 'interview';

	/**
	 * Constructor.
	 *
	 * @param InterviewAttendees $attendees       Tells which ids are Nextcloud users.
	 * @param InterviewerList    $interviewerList Reads the stored interviewers as user ids.
	 */
	public function __construct(
		private readonly InterviewAttendees $attendees,
		private readonly InterviewerList $interviewerList = new InterviewerList(),
	) {
	}//end __construct()

	/**
	 * Check the interviewers of an Interview being created or updated.
	 *
	 * @param Event $event The creating or updating event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/interview-in-the-interviewers-calendars/specs/interview-scheduling/spec.md#requirement-an-interview-shall-be-a-calendar-event-with-the-interviewers-as-attendees-req-intv-010
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false && ($event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		$record = $this->recordOf($event);
		if (($record['interviewers'] ?? null) === null) {
			return;
		}

		$refusal = $this->refusalFor(interviewers: $record['interviewers']);
		if ($refusal !== null) {
			$event->setErrors(['message' => $refusal]);
			$event->stopPropagation();
			return;
		}

		$ids = $this->interviewerList->ids(interviewers: $record['interviewers']);
		if ($ids !== $record['interviewers']) {
			$event->setModifiedData(['interviewers' => $ids]);
		}
	}//end handle()

	/**
	 * The Interview being created or updated, or an empty record for any other event.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The event.
	 *
	 * @return array<string, mixed>
	 */
	private function recordOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): array {
		// ObjectUpdatingEvent has no getObject(); calling it first fatals every update.
		if ($event instanceof ObjectUpdatingEvent) {
			return ($event->getNewObject()->getObject() ?? []);
		}

		return ($event->getObject()->getObject() ?? []);
	}//end recordOf()

	/**
	 * Why the interviewers cannot be saved, if they cannot.
	 *
	 * @param mixed $interviewers The interviewers as written.
	 *
	 * @return string|null Null when every interviewer is a Nextcloud user.
	 */
	private function refusalFor(mixed $interviewers): ?string {
		if (is_array($interviewers) === false) {
			return 'Interviewers moeten Nextcloud-gebruikers zijn, geen vrije tekst.';
		}

		$unknown = $this->attendees->unknown(ids: $this->interviewerList->ids(interviewers: $interviewers));
		if ($unknown !== []) {
			return 'Deze interviewers zijn geen Nextcloud-gebruikers: ' . implode(', ', $unknown) . '.';
		}

		return null;
	}//end refusalFor()
}//end class
