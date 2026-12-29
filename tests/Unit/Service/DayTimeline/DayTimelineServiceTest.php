<?php

/**
 * DayTimelineService unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service\DayTimeline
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

namespace OCA\Humaniq\Tests\Unit\Service\DayTimeline;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Humaniq\Service\DayTimeline\TimelineSourceInterface;
use OCA\Humaniq\Service\DayTimeline\DayTimelineOffException;
use OCA\Humaniq\Service\DayTimeline\DayTimelineService;
use OCA\Humaniq\Service\DayTimeline\DayTimelineSettings;
use OCA\Humaniq\Service\DayTimeline\TimeDivision;
use OCA\Humaniq\Service\DayTimeline\TimelineBlock;
use OCA\Humaniq\Service\DayTimeline\TimelineBlockBuilder;
use OCA\Humaniq\Service\DayTimeline\TimelineEvent;
use OCA\Humaniq\Service\DayTimeline\TimelineDay;
use OCA\Humaniq\Service\DayTimeline\TimelinePart;
use OCA\Humaniq\Support\FeatureToggleState;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The caller's day timeline from its sources, gated by the switch.
 */
class DayTimelineServiceTest extends TestCase {

	/**
	 * A Unix timestamp on 29 December 2026.
	 *
	 * @param string $time Hours and minutes.
	 *
	 * @return int
	 */
	private static function at(string $time): int {
		return (new DateTimeImmutable('2026-12-29 '.$time, new DateTimeZone('UTC')))->getTimestamp();
	}//end at()

	/**
	 * A source that answers a fixed part, records who it was asked for, or fails.
	 *
	 * @param string            $name      The source's name.
	 * @param bool              $available Whether it is available.
	 * @param TimelinePart|null $part      What it answers; null makes it throw.
	 * @param list<string>      $askedFor  Receives the user id of each read.
	 *
	 * @return TimelineSourceInterface
	 */
	private function source(string $name, bool $available, ?TimelinePart $part, array &$askedFor=[]): TimelineSourceInterface {
		$source = $this->createMock(TimelineSourceInterface::class);
		$source->method('name')->willReturn($name);
		$source->method('isAvailable')->willReturn($available);
		$source->method('read')->willReturnCallback(
			static function (TimelineDay $day) use ($part, &$askedFor): TimelinePart {
				$askedFor[] = $day->userId;
				if ($part === null) {
					throw new RuntimeException('down');
				}

				return $part;
			}
		);
		return $source;
	}//end source()

	/**
	 * The service with the switch in the given position.
	 *
	 * @param bool                          $on      Whether the switch is on.
	 * @param list<TimelineSourceInterface> $sources The sources.
	 *
	 * @return DayTimelineService
	 */
	private function service(bool $on, array $sources): DayTimelineService {
		$toggles = $this->createMock(FeatureToggleState::class);
		$toggles->method('current')->willReturn(['dayTimeline' => $on]);
		return new DayTimelineService(
			settings: new DayTimelineSettings(toggles: $toggles),
			builder: new TimelineBlockBuilder(),
			division: new TimeDivision(),
			logger: $this->createMock(LoggerInterface::class),
			sources: $sources,
		);
	}//end service()

	/**
	 * Audit and Files events and a calendar appointment come together, for the caller only.
	 *
	 * @return void
	 */
	public function testTheTimelineIsBuiltFromWhatTheCallerTouched(): void {
		$asked    = [];
		$audit    = new TimelinePart(
			events: [
				new TimelineEvent(at: self::at(time: '09:00'), object: 'zaken/zaak/A', title: 'Case A', app: 'dossiq'),
				new TimelineEvent(at: self::at(time: '09:10'), object: 'zaken/zaak/A', title: 'Case A', app: 'dossiq'),
				new TimelineEvent(at: self::at(time: '10:00'), object: 'crm/lead/B', title: 'Lead B', app: 'pipelinq'),
			]
		);
		$files    = new TimelinePart(events: [new TimelineEvent(at: self::at(time: '13:00'), object: 'file/42', title: 'D.docx', app: 'files')]);
		$calendar = new TimelinePart(
			appointments: [new TimelineBlock(object: 'calendar/M', title: 'Meeting M', app: 'calendar', start: self::at(time: '11:00'), end: self::at(time: '12:00'))]
		);

		$timeline = $this->service(
			on: true,
			sources: [
				$this->source(name: 'audit', available: true, part: $audit, askedFor: $asked),
				$this->source(name: 'files', available: true, part: $files, askedFor: $asked),
				$this->source(name: 'calendar', available: true, part: $calendar, askedFor: $asked),
			]
		)->forCaller(userId: 'alice', day: new DateTimeImmutable('2026-12-29 15:00', new DateTimeZone('UTC')));

		self::assertSame(expected: ['alice', 'alice', 'alice'], actual: $asked);
		self::assertSame(expected: '2026-12-29', actual: $timeline->date);
		self::assertCount(expectedCount: 4, haystack: $timeline->events);
		self::assertSame(expected: [], actual: $timeline->missing);
		self::assertEqualsWithDelta(expected: 10.0, actual: $timeline->minutes['zaken/zaak/A'], delta: 0.0001);
		self::assertEqualsWithDelta(expected: 60.0, actual: $timeline->minutes['calendar/M'], delta: 0.0001);

		$json = $timeline->jsonSerialize();
		self::assertSame(expected: ['at' => self::at(time: '09:00'), 'object' => 'zaken/zaak/A', 'title' => 'Case A', 'app' => 'dossiq'], actual: $json['events'][0]);
		self::assertSame(expected: 'calendar/M', actual: $json['blocks'][2]['object']);
	}//end testTheTimelineIsBuiltFromWhatTheCallerTouched()

	/**
	 * An unavailable or failing source is left out and named; the rest still shows.
	 *
	 * @return void
	 */
	public function testAMissingSourceIsSkipped(): void {
		$asked = [];
		$files = new TimelinePart(events: [new TimelineEvent(at: self::at(time: '13:00'), object: 'file/42', title: 'D.docx', app: 'files')]);

		$timeline = $this->service(
			on: true,
			sources: [
				$this->source(name: 'audit', available: true, part: null, askedFor: $asked),
				$this->source(name: 'files', available: true, part: $files, askedFor: $asked),
				$this->source(name: 'calendar', available: false, part: new TimelinePart(), askedFor: $asked),
			]
		)->forCaller(userId: 'alice', day: new DateTimeImmutable('2026-12-29', new DateTimeZone('UTC')));

		self::assertSame(expected: ['audit', 'calendar'], actual: $timeline->missing);
		self::assertCount(expectedCount: 1, haystack: $timeline->events);
		self::assertSame(expected: ['alice', 'alice'], actual: $asked, message: 'an unavailable source is not read');
	}//end testAMissingSourceIsSkipped()

	/**
	 * While the switch is off nothing is built and no source is read.
	 *
	 * @return void
	 */
	public function testNothingIsReadWhileTheTimelineIsOff(): void {
		$asked   = [];
		$service = $this->service(on: false, sources: [$this->source(name: 'audit', available: true, part: new TimelinePart(), askedFor: $asked)]);

		try {
			$service->forCaller(userId: 'alice', day: new DateTimeImmutable('2026-12-29'));
			self::fail('The switched-off timeline was built.');
		} catch (DayTimelineOffException $exception) {
			self::assertStringContainsString(needle: 'administrator can switch it on', haystack: $exception->getMessage());
		}

		self::assertSame(expected: [], actual: $asked);
	}//end testNothingIsReadWhileTheTimelineIsOff()
}//end class
