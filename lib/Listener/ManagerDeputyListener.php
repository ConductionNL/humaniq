<?php

/**
 * Manager Deputy Listener
 *
 * Judges a ManagerDeputy record before it is saved (self-service-approvals-inbox
 * D2): a record filed without a manager is the writer's own; only the manager
 * or HR may write it; a manager cannot be their own deputy, and the last day
 * cannot come before the first. A refused write is stopped with the reason.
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
 * @spec openspec/specs/approvals-inbox/spec.md#REQ-API-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Kernel\Contracts\ManagerDeputiesInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Override;

/**
 * Pre-save checks on a deputy record.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/approvals-inbox/spec.md#REQ-API-002
 */
class ManagerDeputyListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ManagerDeputiesInterface $deputies The rules.
	 * @param IUserSession $userSession The writer.
	 */
	public function __construct(
		private readonly ManagerDeputiesInterface $deputies,
		private readonly IUserSession $userSession,
	) {

	}//end __construct()

	/**
	 * Check the record and stop the save when it is refused.
	 *
	 * @param Event $event The pre-save event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approvals-inbox/spec.md#REQ-API-002
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false && ($event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		[$record, $stored] = self::recordsOf($event);
		$writer = trim((string)($this->userSession->getUser()?->getUID() ?? ''));
		$stamps = self::managerStamp(record: $record, writer: $writer);
		$record = ($stamps + $record);

		$refusal = ($this->deputies->authorityRefusal(writer: $writer, record: $record, stored: $stored) ?? $this->deputies->refusal(record: $record));
		if ($refusal !== null) {
			$event->setErrors(['message' => $refusal]);
			$event->stopPropagation();
		} else if ($stamps !== []) {
			$event->setModifiedData($stamps);
		}
	}//end handle()

	/**
	 * The manager stamp for a record that has none, defaulting to the writer.
	 *
	 * @param array<string, mixed> $record The record being written.
	 * @param string               $writer The writing user's id.
	 *
	 * @return array<string, string> The stamp, or [].
	 */
	private static function managerStamp(array $record, string $writer): array {
		if (trim((string)($record['managerUserId'] ?? '')) === '' && $writer !== '') {
			return ['managerUserId' => $writer];
		}

		return [];
	}//end managerStamp()

	/**
	 * The record being written and, on an update, the stored one.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The pre-save event.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>}
	 */
	private static function recordsOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): array {
		if ($event instanceof ObjectUpdatingEvent) {
			return [($event->getNewObject()->getObject() ?? []), ($event->getOldObject()?->getObject() ?? [])];
		}

		return [($event->getObject()->getObject() ?? []), []];
	}//end recordsOf()

}//end class
