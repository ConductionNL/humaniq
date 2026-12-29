<?php

/**
 * Humaniq DayTimeline
 *
 * The caller's timeline for one day: the events, the blocks, the minutes
 * proposed per object, and the sources that could not be read.
 *
 * @category Service
 * @package  OCA\\Humaniq\\Service\\DayTimeline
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

use JsonSerializable;
use Override;

/**
 * One person's day, as proposals that book nothing.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */
final class DayTimeline implements JsonSerializable {

	/**
	 * Constructor.
	 *
	 * @param string               $date    The day, as YYYY-MM-DD.
	 * @param list<TimelineEvent>  $events  Every event, in time order.
	 * @param list<TimelineBlock>  $blocks  Every block, in time order.
	 * @param array<string, float> $minutes Proposed minutes per object.
	 * @param list<string>         $missing The sources that could not be read.
	 */
	public function __construct(
		public readonly string $date,
		public readonly array $events,
		public readonly array $blocks,
		public readonly array $minutes,
		public readonly array $missing,
	) {

	}//end __construct()

	/**
	 * The timeline as the endpoint answers it.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	#[Override]
	public function jsonSerialize(): array {
		return [
			'date'           => $this->date,
			'events'         => array_map(
				static fn (TimelineEvent $event): array => ['at' => $event->at, 'object' => $event->object, 'title' => $event->title, 'app' => $event->app],
				$this->events
			),
			'blocks'         => array_map(
				static fn (TimelineBlock $block): array => ['object' => $block->object, 'title' => $block->title, 'app' => $block->app, 'start' => $block->start, 'end' => $block->end],
				$this->blocks
			),
			'proposed'       => $this->minutes,
			'missingSources' => $this->missing,
		];
	}//end jsonSerialize()
}//end class
