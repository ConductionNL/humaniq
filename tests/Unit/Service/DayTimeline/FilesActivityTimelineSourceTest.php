<?php

/**
 * FilesActivityTimelineSource unit tests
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
use OCA\Humaniq\Service\DayTimeline\FilesActivityTimelineSource;
use OCA\Humaniq\Service\DayTimeline\TimelineDay;
use OCA\Humaniq\Service\DayTimeline\TimelineEvent;
use OCP\App\IAppManager;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * The caller's own file actions of the day become events.
 */
class FilesActivityTimelineSourceTest extends TestCase {

	/**
	 * The parameters the query was given, in order.
	 *
	 * @var list<mixed>
	 */
	private array $parameters = [];

	/**
	 * The conditions the query was given, as "column op".
	 *
	 * @var list<string>
	 */
	private array $conditions = [];

	/**
	 * The source over a query builder that answers the given rows.
	 *
	 * @param list<array<string, mixed>> $rows      The activity rows.
	 * @param bool                       $available Whether the Activity app is enabled.
	 *
	 * @return FilesActivityTimelineSource
	 */
	private function source(array $rows, bool $available=true): FilesActivityTimelineSource {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(...array_merge($rows, [false]));

		$db = $this->createMock(IDBConnection::class);
		if (self::hasDoctrine() === true) {
			$db->method('getQueryBuilder')->willReturn($this->query(result: $result));
		}

		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForAnyone')->with('activity')->willReturn($available);

		return new FilesActivityTimelineSource(db: $db, apps: $apps);
	}//end source()

	/**
	 * Whether Doctrine DBAL is loaded, which IQueryBuilder and IExpressionBuilder need to be mocked.
	 *
	 * @return bool
	 */
	private static function hasDoctrine(): bool {
		return class_exists('Doctrine\\DBAL\\Types\\Types') === true
			&& class_exists('Doctrine\\DBAL\\Query\\Expression\\ExpressionBuilder') === true;
	}//end hasDoctrine()

	/**
	 * A query builder that records its parameters and answers the given result.
	 *
	 * @param IResult $result The result it answers.
	 *
	 * @return IQueryBuilder
	 */
	private function query(IResult $result): IQueryBuilder {
		$query = $this->createMock(IQueryBuilder::class);
		$query->method('expr')->willReturn($this->expressions());
		foreach (['select', 'from', 'where', 'andWhere', 'orderBy'] as $chained) {
			$query->method($chained)->willReturnSelf();
		}

		$query->method('createNamedParameter')->willReturnCallback(
			function (mixed $value): string {
				$this->parameters[] = $value;
				return ':p'.count($this->parameters);
			}
		);
		$query->method('executeQuery')->willReturn($result);

		return $query;
	}//end query()

	/**
	 * An expression builder that records each condition as "column op".
	 *
	 * @return IExpressionBuilder
	 */
	private function expressions(): IExpressionBuilder {
		$expr = $this->createMock(IExpressionBuilder::class);
		foreach (['eq', 'in', 'gte', 'lt'] as $operator) {
			$expr->method($operator)->willReturnCallback(
				function (string $column) use ($operator): string {
					$this->conditions[] = $column.' '.$operator;
					return $column.' '.$operator;
				}
			);
		}

		return $expr;
	}//end expressions()

	/**
	 * Rows become events on file objects, titled by the file's name.
	 *
	 * @return void
	 */
	public function testTheCallersFileActionsBecomeEvents(): void {
		if (self::hasDoctrine() === false) {
			$this->markTestSkipped('IExpressionBuilder needs Doctrine DBAL, which the Nextcloud server tree provides.');
		}

		$from  = new DateTimeImmutable('2026-12-29', new DateTimeZone('UTC'));
		$until = $from->modify('+1 day');
		$part  = $this->source(
			rows: [
				['timestamp' => '1798534800', 'object_id' => '42', 'file' => '/Projects/D.docx'],
				['timestamp' => '1798535400', 'object_id' => '42', 'file' => '/Projects/D.docx'],
			]
		)->read(day: new TimelineDay(userId: 'alice', from: $from, until: $until));

		self::assertSame(
			expected: [[1798534800, 'file/42', 'D.docx', 'files'], [1798535400, 'file/42', 'D.docx', 'files']],
			actual: array_map(static fn (TimelineEvent $event): array => [$event->at, $event->object, $event->title, $event->app], $part->events)
		);
		self::assertSame(expected: [], actual: $part->appointments);
	}//end testTheCallersFileActionsBecomeEvents()

	/**
	 * The query asks for the caller's own actions on their own files within the day only.
	 *
	 * @return void
	 */
	public function testTheQueryIsScopedToTheCallerAndTheDay(): void {
		if (self::hasDoctrine() === false) {
			$this->markTestSkipped('IExpressionBuilder needs Doctrine DBAL, which the Nextcloud server tree provides.');
		}

		$from = new DateTimeImmutable('2026-12-29', new DateTimeZone('UTC'));
		$this->source(rows: [])->read(day: new TimelineDay(userId: 'alice', from: $from, until: $from->modify('+1 day')));

		self::assertSame(expected: ['app eq', 'user eq', 'affecteduser eq', 'type in', 'timestamp gte', 'timestamp lt'], actual: $this->conditions);
		self::assertSame(
			expected: ['files', 'alice', 'alice', FilesActivityTimelineSource::TYPES, $from->getTimestamp(), ($from->getTimestamp() + 86400)],
			actual: $this->parameters
		);
	}//end testTheQueryIsScopedToTheCallerAndTheDay()

	/**
	 * Without the Activity app the source is unavailable.
	 *
	 * @return void
	 */
	public function testWithoutTheActivityAppTheSourceIsUnavailable(): void {
		self::assertFalse($this->source(rows: [], available: false)->isAvailable());
		self::assertTrue($this->source(rows: [])->isAvailable());
		self::assertSame(expected: 'files', actual: $this->source(rows: [])->name());
	}//end testWithoutTheActivityAppTheSourceIsUnavailable()
}//end class
