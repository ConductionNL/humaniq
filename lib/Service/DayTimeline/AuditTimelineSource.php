<?php

/**
 * Humaniq AuditTimelineSource
 *
 * The objects the caller read, created, updated or deleted in any app built
 * on OpenRegister, from OpenRegister's audit trail. OpenRegister answers the
 * caller's own entries through an in-process contract
 * (ConductionNL/openregister#21589). It is checked with interface_exists()
 * first (ADR-083), so without it this source is reported as missing.
 *
 * @category Service
 * @package  OCA\Humaniq\Service\DayTimeline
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
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\DayTimeline;

use DateTimeImmutable;
use OCA\Humaniq\Kernel\Contracts\TimelineSourceInterface;
use Override;
use Psr\Container\ContainerInterface;

/**
 * OpenRegister audit entries of the caller as events of their day.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */
final class AuditTimelineSource implements TimelineSourceInterface {

	/**
	 * OpenRegister's contract for a user's own audit entries.
	 */
	public const CONTRACT = 'OCA\\OpenRegister\\Kernel\\Contracts\\Core\\OwnAuditActivityInterface';

	/**
	 * The actions that count as touching an object.
	 */
	public const ACTIONS = ['read', 'create', 'update', 'delete'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Where OpenRegister's contract is found.
	 * @param string             $contract  The contract to look up; a test names its own.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly string $contract=self::CONTRACT,
	) {

	}//end __construct()

	/**
	 * The source's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	#[Override]
	public function name(): string {
		return 'audit';
	}//end name()

	/**
	 * Whether OpenRegister offers the contract and its audit trail is on.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	#[Override]
	public function isAvailable(): bool {
		if (interface_exists($this->contract) === false || $this->container->has($this->contract) === false) {
			return false;
		}

		return $this->container->get($this->contract)->isEnabled() === true;
	}//end isAvailable()

	/**
	 * The caller's own reads and writes of the day.
	 *
	 * @param string            $userId The caller.
	 * @param DateTimeImmutable $from   Start of the day.
	 * @param DateTimeImmutable $until  End of the day.
	 *
	 * @return TimelinePart
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	#[Override]
	public function read(string $userId, DateTimeImmutable $from, DateTimeImmutable $until): TimelinePart {
		$events = [];
		foreach ($this->container->get($this->contract)->entriesOf($userId, $from, $until) as $entry) {
			$event = $this->event(entry: $entry);
			if ($event !== null) {
				$events[] = $event;
			}
		}

		return new TimelinePart(events: $events);
	}//end read()

	/**
	 * The event one entry makes, or null for an action that does not count or an entry without an object.
	 *
	 * @param mixed $entry The entry, as the contract answers it.
	 *
	 * @return TimelineEvent|null
	 */
	private function event(mixed $entry): ?TimelineEvent {
		if (is_array($entry) === false || in_array(($entry['action'] ?? ''), self::ACTIONS, true) === false) {
			return null;
		}

		$created = strtotime((string)($entry['created'] ?? ''));
		$object  = (string)($entry['object'] ?? '');
		if ($created === false || $object === '') {
			return null;
		}

		return new TimelineEvent(
			at: $created,
			object: (string)($entry['register'] ?? '').'/'.(string)($entry['schema'] ?? '').'/'.$object,
			title: (string)($entry['title'] ?? $object),
			app: (string)($entry['app'] ?? 'openregister'),
		);
	}//end event()
}//end class
