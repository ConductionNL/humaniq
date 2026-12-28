<?php

/**
 * Humaniq TimeEntryRateListener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pre-save listener on OpenRegister's `ObjectCreatingEvent` /
 * `ObjectUpdatingEvent` for the `TimeEntry` schema (REQ-TEC-009): a billable
 * booking carries the rate it is billed at, `hourlyRate` in integer cents,
 * taken from its project's rate when the entry is written. A rate already on
 * the entry is kept, so the project manager's edit stands; a booking that is
 * not billable carries no rate. It runs after TimeEntryStampListener and
 * merges into, never replaces, what that listener stamped.
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/time-entry-capture/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\ProjectRateReader;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Stamps a billable booking's rate from its project.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/time-entry-capture/spec.md#requirement-a-billable-booking-shall-carry-the-rate-it-is-billed-at-req-tec-009
 */
class TimeEntryRateListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param HoursRegisterGateway $gateway The schema slug of an entity.
	 * @param ProjectRateReader    $rates   The project's rate.
	 * @param InternalWriteMarker  $marker  humaniq's own internal writes, which own their values.
	 */
	public function __construct(
		private readonly HoursRegisterGateway $gateway,
		private readonly ProjectRateReader $rates,
		private readonly InternalWriteMarker $marker,
	) {

	}//end __construct()

	/**
	 * Stamp or clear `hourlyRate` on a TimeEntry create or update.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#requirement-a-billable-booking-shall-carry-the-rate-it-is-billed-at-req-tec-009
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($this->marker->isInternal() === true) {
			return;
		}

		if (($event instanceof ObjectCreatingEvent) === true || ($event instanceof ObjectUpdatingEvent) === true) {
			$this->stampSave(event: $event);
		}
	}//end handle()

	/**
	 * Stamp or clear `hourlyRate` on the object a create or update is about to save, when it is a time entry.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The save event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#requirement-a-billable-booking-shall-carry-the-rate-it-is-billed-at-req-tec-009
	 */
	private function stampSave(ObjectCreatingEvent|ObjectUpdatingEvent $event): void {
		$entity = $this->timeEntryOf(event: $event);
		if ($entity === null) {
			return;
		}

		$stamped = $event->getModifiedData();
		$stamp = $this->rateStamp(entry: array_merge(($entity->getObject() ?? []), $stamped));
		if ($stamp !== null) {
			$event->setModifiedData(array_merge($stamped, $stamp));
		}
	}//end stampSave()

	/**
	 * The object a create or update is about to save when it is a time entry, or null.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The dispatched event.
	 *
	 * @return object|null The entry's ObjectEntity.
	 */
	private function timeEntryOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): ?object {
		$entity = ($event instanceof ObjectCreatingEvent) ? $event->getObject() : $event->getNewObject();

		if (strtolower($this->gateway->resolveSchemaSlug((string)$entity->getSchema())) !== TimeEntryStampListener::TIMEENTRY_SLUG) {
			return null;
		}

		return $entity;
	}//end timeEntryOf()

	/**
	 * The `hourlyRate` change for the entry as it will be saved, or null for none.
	 *
	 * @param array<string, mixed> $entry The entry with every stamp applied.
	 *
	 * @return array{hourlyRate: int|null}|null
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#requirement-a-billable-booking-shall-carry-the-rate-it-is-billed-at-req-tec-009
	 */
	public function rateStamp(array $entry): ?array {
		$rate = ($entry['hourlyRate'] ?? null);
		if (($entry['billable'] ?? false) !== true) {
			return ($rate === null) ? null : ['hourlyRate' => null];
		}

		return $this->billableStamp(entry: $entry, rate: $rate);
	}//end rateStamp()

	/**
	 * The stamp of a billable entry: nothing when it already has a rate,
	 * else the project's rate when there is one.
	 *
	 * @param array<string, mixed> $entry The TimeEntry.
	 * @param mixed                $rate  The rate the entry carries.
	 *
	 * @return array<string, mixed>|null
	 */
	private function billableStamp(array $entry, mixed $rate): ?array {
		if ($rate !== null && $rate !== '') {
			return null;
		}

		$cents = $this->rates->rateCents(projectId: (string)($entry['projectId'] ?? ''));

		return ($cents === null) ? null : ['hourlyRate' => $cents];
	}//end billableStamp()
}//end class
