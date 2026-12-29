<?php

/**
 * Humaniq DayTimelineService
 *
 * Builds the caller's own timeline for one day from every available source,
 * and proposes minutes per object from it. Computed on request, never stored,
 * and never for anyone but the caller.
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
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The caller's day timeline.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */
final class DayTimelineService {

	/**
	 * Constructor.
	 *
	 * @param DayTimelineSettings           $settings The switch that gates it.
	 * @param TimelineBlockBuilder          $builder  Turns events into blocks.
	 * @param TimeDivision                  $division Divides overlapping time.
	 * @param LoggerInterface               $logger   Notes a source that failed.
	 * @param list<TimelineSourceInterface> $sources  The sources to read.
	 */
	public function __construct(
		private readonly DayTimelineSettings $settings,
		private readonly TimelineBlockBuilder $builder,
		private readonly TimeDivision $division,
		private readonly LoggerInterface $logger,
		private readonly array $sources=[],
	) {

	}//end __construct()

	/**
	 * The timeline of the caller for one day. Reads nothing while the switch is off.
	 *
	 * @param string            $userId The caller's own user id, never another user's.
	 * @param DateTimeImmutable $day    Any moment of the day, in the caller's time zone.
	 *
	 * @return DayTimeline
	 *
	 * @throws DayTimelineOffException When the day timeline is switched off.
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-off-until-an-administrator-switches-it-on-req-dtl-004
	 */
	public function forCaller(string $userId, DateTimeImmutable $day): DayTimeline {
		$this->assertOn();
		$from   = $day->setTime(0, 0);
		$window = new TimelineDay(userId: $userId, from: $from, until: $from->modify('+1 day'));
		$part   = $this->gather(day: $window);
		$events = self::chronological(events: $part->events);
		$blocks = $this->blocksOf(events: $events, appointments: $part->appointments);

		return new DayTimeline(
			date: $window->from->format('Y-m-d'),
			events: $events,
			blocks: $blocks,
			minutes: $this->division->minutesPerObject(blocks: $blocks),
			missing: $part->missing,
		);
	}//end forCaller()

	/**
	 * Refuses while the day timeline is switched off.
	 *
	 * @return void
	 *
	 * @throws DayTimelineOffException When the day timeline is switched off.
	 */
	private function assertOn(): void {
		if ($this->settings->isOn() === false) {
			throw new DayTimelineOffException('The day timeline is switched off. An administrator can switch it on.');
		}
	}//end assertOn()

	/**
	 * Events in the order they happened, then by object.
	 *
	 * @param list<TimelineEvent> $events The events.
	 *
	 * @return list<TimelineEvent>
	 */
	private static function chronological(array $events): array {
		usort($events, static fn (TimelineEvent $left, TimelineEvent $right): int => [$left->at, $left->object] <=> [$right->at, $right->object]);

		return $events;
	}//end chronological()

	/**
	 * The blocks the events make together with the appointments, by start, then by object.
	 *
	 * @param list<TimelineEvent> $events       The events, in order.
	 * @param list<TimelineBlock> $appointments The appointments.
	 *
	 * @return list<TimelineBlock>
	 */
	private function blocksOf(array $events, array $appointments): array {
		$blocks = array_merge($this->builder->blocks(events: $events), $appointments);
		usort($blocks, static fn (TimelineBlock $left, TimelineBlock $right): int => [$left->start, $left->object] <=> [$right->start, $right->object]);

		return $blocks;
	}//end blocksOf()

	/**
	 * Every available source's events and appointments, and the names of the sources that could not be read.
	 *
	 * @param TimelineDay $day The caller and the day.
	 *
	 * @return TimelinePart
	 */
	private function gather(TimelineDay $day): TimelinePart {
		$events       = [];
		$appointments = [];
		$missing      = [];
		foreach ($this->sources as $source) {
			$part = $this->readSource(source: $source, day: $day);
			if ($part === null) {
				$missing[] = $source->name();
				continue;
			}

			array_push($events, ...$part->events);
			array_push($appointments, ...$part->appointments);
		}

		return new TimelinePart(events: $events, appointments: $appointments, missing: $missing);
	}//end gather()

	/**
	 * One source's part, or null when it is unavailable or fails.
	 *
	 * @param TimelineSourceInterface $source The source.
	 * @param TimelineDay             $day    The caller and the day.
	 *
	 * @return TimelinePart|null
	 */
	private function readSource(TimelineSourceInterface $source, TimelineDay $day): ?TimelinePart {
		if ($source->isAvailable() === false) {
			return null;
		}

		try {
			return $source->read(day: $day);
		} catch (Throwable $exception) {
			$this->logger->warning('Day timeline source {source} failed: {message}', ['source' => $source->name(), 'message' => $exception->getMessage()]);
			return null;
		}
	}//end readSource()
}//end class
