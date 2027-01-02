<?php

/**
 * CloseDayProposal unit tests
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
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-hours-already-booked-shall-not-be-proposed-twice-req-dtl-cd-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service\DayTimeline;

use OCA\Humaniq\Service\DayTimeline\CloseDayProposal;
use OCA\Humaniq\Service\DayTimeline\DayLedger;
use OCA\Humaniq\Service\DayTimeline\DayTimeline;
use OCA\Humaniq\Service\DayTimeline\ObjectLinkResolver;
use OCA\Humaniq\Service\DayTimeline\TimelineBlock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The close-day rows: one per proposed object, less what is booked, without what is discarded.
 */
#[CoversClass(CloseDayProposal::class)]
#[CoversClass(DayLedger::class)]
#[CoversClass(ObjectLinkResolver::class)]
#[CoversClass(\OCA\Humaniq\Service\DayTimeline\CloseDayRow::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\DayTimeline::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\TimelineBlock::class)]
final class CloseDayProposalTest extends TestCase {

	/**
	 * A day with 45 min on case A, 45 min on lead B and 50 min on meeting M.
	 *
	 * @return DayTimeline
	 */
	private static function day(): DayTimeline {
		return new DayTimeline(
			date: '2026-12-30',
			events: [],
			blocks: [
				new TimelineBlock(object: 'r/case/a', title: 'Case A', app: 'dossiq', start: 1000, end: 1600),
				new TimelineBlock(object: 'r/lead/b', title: 'Lead B', app: 'pipelinq', start: 2000, end: 4700),
				new TimelineBlock(object: 'r/case/a', title: 'Case A', app: 'dossiq', start: 5000, end: 7100),
				new TimelineBlock(object: 'cal/m', title: 'Meeting M', app: 'calendar', start: 8000, end: 11000),
			],
			minutes: ['r/case/a' => 45.0, 'r/lead/b' => 45.0, 'cal/m' => 50.0],
			missing: [],
		);
	}//end day()

	/**
	 * One row per object, with its title, app and own blocks, and the day total.
	 *
	 * @return void
	 */
	public function testOneRowPerObjectWithTitleAppBlocksAndTotal(): void {
		$result = (new CloseDayProposal())->rows(timeline: self::day(), ledger: new DayLedger(booked: [], discarded: []));

		self::assertSame('2026-12-30', $result['date']);
		self::assertSame(['r/case/a', 'r/lead/b', 'cal/m'], array_column($result['rows'], 'object'));
		self::assertSame(['2026-12-30'], array_values(array_unique(array_column($result['rows'], 'date'))));
		self::assertSame('Case A', $result['rows'][0]['title']);
		self::assertSame('dossiq', $result['rows'][0]['app']);
		self::assertSame(
			[
				['start' => 1000, 'end' => 1600, 'from' => date('H:i', 1000), 'to' => date('H:i', 1600)],
				['start' => 5000, 'end' => 7100, 'from' => date('H:i', 5000), 'to' => date('H:i', 7100)],
			],
			$result['rows'][0]['blocks']
		);
		self::assertArrayNotHasKey('url', $result['rows'][0]);
		self::assertSame([45, 45, 50], array_column($result['rows'], 'proposedMinutes'));
		self::assertSame(140, $result['proposedMinutes']);
		self::assertSame(0, $result['bookedMinutes']);
	}//end testOneRowPerObjectWithTitleAppBlocksAndTotal()

	/**
	 * A row carries its object's address in the owning app when the resolver knows one.
	 *
	 * @return void
	 */
	public function testARowLinksToItsObjectWhenTheResolverKnowsTheAddress(): void {
		$links = $this->createMock(ObjectLinkResolver::class);
		$links->method('urlFor')->willReturnCallback(static fn (string $object): ?string => ($object === 'r/case/a' ? '/apps/dossiq/cases/a' : null));

		$result = (new CloseDayProposal(links: $links))->rows(timeline: self::day(), ledger: new DayLedger(booked: [], discarded: []));

		self::assertSame('/apps/dossiq/cases/a', $result['rows'][0]['url']);
		self::assertArrayNotHasKey('url', $result['rows'][1]);
		self::assertArrayNotHasKey('url', $result['rows'][2]);
	}//end testARowLinksToItsObjectWhenTheResolverKnowsTheAddress()

	/**
	 * Booked time on an object is shown and only the rest is proposed.
	 *
	 * @return void
	 */
	public function testBookedTimeIsShownAndOnlyTheRestProposed(): void {
		$booked = [
			['domainObjectType' => 'r:case', 'domainObjectRef' => 'a', 'hours' => 0.5],
			['domainObjectType' => 'other:object', 'domainObjectRef' => 'x', 'hours' => 2],
		];

		$result = (new CloseDayProposal())->rows(timeline: self::day(), ledger: new DayLedger(booked: $booked, discarded: []));

		self::assertSame(30, $result['rows'][0]['bookedMinutes']);
		self::assertSame(15, $result['rows'][0]['proposedMinutes']);
		self::assertSame(0, $result['rows'][1]['bookedMinutes']);
		self::assertSame(110, $result['proposedMinutes']);
		self::assertSame(30, $result['bookedMinutes']);
	}//end testBookedTimeIsShownAndOnlyTheRestProposed()

	/**
	 * A row booked in full, or more, proposes nothing and is left out; its booked minutes still count.
	 *
	 * @return void
	 */
	public function testMoreBookedThanProposedLeavesNothingToPropose(): void {
		$booked = [
			['domainObjectType' => 'r:lead', 'domainObjectRef' => 'b', 'hours' => '0.75'],
			['domainObjectType' => 'r:lead', 'domainObjectRef' => 'b', 'hours' => 0.25],
		];

		$result = (new CloseDayProposal())->rows(timeline: self::day(), ledger: new DayLedger(booked: $booked, discarded: []));

		self::assertSame(['r/case/a', 'cal/m'], array_column($result['rows'], 'object'));
		self::assertSame(95, $result['proposedMinutes']);
		self::assertSame(60, $result['bookedMinutes']);
	}//end testMoreBookedThanProposedLeavesNothingToPropose()

	/**
	 * A day booked in full has no rows left, so the page shows its empty state.
	 *
	 * @return void
	 */
	public function testAFullyBookedDayHasNoRows(): void {
		$booked = [
			['domainObjectType' => 'r:case', 'domainObjectRef' => 'a', 'hours' => 0.75],
			['domainObjectType' => 'r:lead', 'domainObjectRef' => 'b', 'hours' => 0.75],
		];
		$result = (new CloseDayProposal())->rows(timeline: self::day(), ledger: new DayLedger(booked: $booked, discarded: ['cal/m']));

		self::assertSame([], $result['rows']);
		self::assertSame(0, $result['proposedMinutes']);
		self::assertSame(90, $result['bookedMinutes']);
	}//end testAFullyBookedDayHasNoRows()

	/**
	 * Entries without an object or without numeric hours count for nothing.
	 *
	 * @return void
	 */
	public function testEntriesWithoutObjectOrNumericHoursCountForNothing(): void {
		$booked = [
			['hours' => 1],
			['domainObjectType' => 'r:lead', 'domainObjectRef' => '', 'hours' => 1],
			['domainObjectType' => 'r:lead', 'domainObjectRef' => 'b', 'hours' => 'none'],
			['domainObjectType' => 'r:lead', 'domainObjectRef' => 'b'],
		];

		$result = (new CloseDayProposal())->rows(timeline: self::day(), ledger: new DayLedger(booked: $booked, discarded: []));

		self::assertSame(0, $result['bookedMinutes']);
		self::assertSame(140, $result['proposedMinutes']);
	}//end testEntriesWithoutObjectOrNumericHoursCountForNothing()

	/**
	 * A discarded row is hidden and leaves the total.
	 *
	 * @return void
	 */
	public function testDiscardedRowIsHiddenAndLeavesTheTotal(): void {
		$result = (new CloseDayProposal())->rows(timeline: self::day(), ledger: new DayLedger(booked: [], discarded: ['r/lead/b']));

		self::assertSame(['r/case/a', 'cal/m'], array_column($result['rows'], 'object'));
		self::assertSame(95, $result['proposedMinutes']);
	}//end testDiscardedRowIsHiddenAndLeavesTheTotal()

	/**
	 * An object without a block falls back to its key as title.
	 *
	 * @return void
	 */
	public function testObjectWithoutBlockFallsBackToItsKey(): void {
		$timeline = new DayTimeline(date: '2026-12-29', events: [], blocks: [], minutes: ['x/y/z' => 12.6], missing: []);

		$row = (new CloseDayProposal())->rows(timeline: $timeline, ledger: new DayLedger(booked: [], discarded: []))['rows'][0];

		self::assertSame('x/y/z', $row['title']);
		self::assertSame('', $row['app']);
		self::assertSame([], $row['blocks']);
		self::assertSame(13, $row['proposedMinutes']);
	}//end testObjectWithoutBlockFallsBackToItsKey()
}//end class
