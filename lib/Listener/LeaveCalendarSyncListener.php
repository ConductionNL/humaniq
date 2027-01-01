<?php

/**
 * Leave Calendar Sync Listener
 *
 * Queues the leave calendar sync after a leave request or sick leave case is saved or deleted. It does no calendar work itself, so the save is never slowed or broken by the calendar.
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
 * @spec openspec/specs/leave-calendar-nc/spec.md#REQ-LC-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\BackgroundJob\LeaveCalendarSyncJob;
use OCA\Humaniq\Support\ResolvesSchemaSlug;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Container\ContainerInterface;

/**
 * Queues the leave calendar sync when absence changes.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/leave-calendar-nc/spec.md#REQ-LC-007
 */
class LeaveCalendarSyncListener implements IEventListener {

	use ResolvesSchemaSlug;

	/**
	 * The schema slugs this listener is subscribed for.
	 *
	 * @var list<string>
	 */
	public const SLUGS = ['leaverequest', 'sickleavecase'];

	/**
	 * Constructor.
	 *
	 * @param IJobList           $jobList   Queues the sync.
	 * @param ContainerInterface $container The DI container, for the lazy schema lookup.
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#REQ-LC-007
	 */
	public function __construct(
		private readonly IJobList $jobList,
		private readonly ContainerInterface $container,
	) {

	}//end __construct()

	/**
	 * Queue the sync after a saved or deleted leave request or sick leave case.
	 *
	 * @param Event $event The post-save or post-delete event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#REQ-LC-007
	 */
	#[Override]
	public function handle(Event $event): void {
		$schema = $this->schemaOf(event: $event);
		if ($schema === null) {
			return;
		}

		$slug = $this->resolveSchemaSlug($schema);
		if (in_array(strtolower($slug), self::SLUGS, true) === true) {
			$this->jobList->add(LeaveCalendarSyncJob::class);
		}
	}//end handle()

	/**
	 * The schema id of the saved or deleted object an event is about, or null for any other event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return string|null
	 */
	private function schemaOf(Event $event): ?string {
		$object = null;
		if ($event instanceof ObjectUpdatedEvent) {
			$object = $event->getNewObject();
		}

		if ($event instanceof ObjectCreatedEvent || $event instanceof ObjectDeletedEvent) {
			$object = $event->getObject();
		}

		return $object?->getSchema();
	}//end schemaOf()

}//end class
