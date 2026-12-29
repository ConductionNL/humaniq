<?php

/**
 * Humaniq AuditTimelineSource
 *
 * The objects the caller read, created, updated or deleted in any app built
 * on OpenRegister, from OpenRegister's audit trail. OpenRegister answers the
 * caller's own entries through an in-process contract
 * (ConductionNL/openregister#21589): entriesOf(user, AuditWindow), where the
 * window is OpenRegister's own value object for [from, until). It is checked with interface_exists()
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
	public const CONTRACT = 'OCA\\OpenRegister\\Kernel\\Contracts\\Core\\Audit\\OwnAuditActivityInterface';

	/**
	 * OpenRegister's value object for the stretch of time the contract reads.
	 */
	public const WINDOW = 'OCA\\OpenRegister\\Kernel\\Contracts\\Core\\Audit\\AuditWindow';

	/**
	 * The actions that count as touching an object.
	 */
	public const ACTIONS = ['read', 'create', 'update', 'delete'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Where OpenRegister's contract is found.
	 * @param string             $contract  The contract to look up; a test names its own.
	 * @param string             $window    The contract's window class; a test names its own.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly string $contract=self::CONTRACT,
		private readonly string $window=self::WINDOW,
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
	 * Whether OpenRegister offers the contract and its window, and its audit trail is on.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	#[Override]
	public function isAvailable(): bool {
		if (interface_exists($this->contract) === false
			|| class_exists($this->window) === false
			|| $this->container->has($this->contract) === false
		) {
			return false;
		}

		return $this->container->get($this->contract)->isEnabled() === true;
	}//end isAvailable()

	/**
	 * The caller's own reads and writes of the day.
	 *
	 * @param TimelineDay $day The caller and the day.
	 *
	 * @return TimelinePart
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	#[Override]
	public function read(TimelineDay $day): TimelinePart {
		$windowClass = $this->window;
		$window      = new $windowClass($day->from, $day->until);

		$events = [];
		foreach ($this->container->get($this->contract)->entriesOf($day->userId, $window) as $entry) {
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
		if ($this->counts(entry: $entry) === false) {
			return null;
		}

		$created = strtotime((string)($entry['created'] ?? ''));
		$object  = (string)($entry['object'] ?? '');
		if ($created === false || $object === '') {
			return null;
		}

		return $this->build(entry: $entry, created: $created);
	}//end event()

	/**
	 * The event of an entry that counts and names its object.
	 *
	 * @param array<string, mixed> $entry   The entry.
	 * @param int                  $created When it happened.
	 *
	 * @return TimelineEvent
	 */
	private function build(array $entry, int $created): TimelineEvent {
		$object = (string)$entry['object'];

		return new TimelineEvent(
			at: $created,
			object: (string)($entry['register'] ?? '').'/'.(string)($entry['schema'] ?? '').'/'.$object,
			title: self::orElse(value: ($entry['title'] ?? ''), fallback: $object),
			app: self::orElse(value: ($entry['app'] ?? ''), fallback: 'openregister'),
		);
	}//end build()

	/**
	 * Whether an entry is an action that counts toward the timeline.
	 *
	 * @param mixed $entry The entry, as the contract answers it.
	 *
	 * @return bool
	 */
	private function counts(mixed $entry): bool {
		return is_array($entry) === true && in_array(($entry['action'] ?? ''), self::ACTIONS, true) === true;
	}//end counts()

	/**
	 * A value as text, or the fallback when it is empty.
	 *
	 * @param mixed  $value    The value.
	 * @param string $fallback What to use instead of an empty value.
	 *
	 * @return string
	 */
	private static function orElse(mixed $value, string $fallback): string {
		$text = (string)$value;

		return ($text !== '' ? $text : $fallback);
	}//end orElse()
}//end class
