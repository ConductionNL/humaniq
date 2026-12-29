<?php

/**
 * Humaniq FilesActivityTimelineSource
 *
 * The files the caller changed on a day, from the Activity app's own record
 * of file actions. Only actions the caller did on their own files are read;
 * a change someone else made to a shared file is not the caller's work.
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

use OCP\App\IAppManager;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Override;

/**
 * Files activity as events of the caller's day.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */
final class FilesActivityTimelineSource implements TimelineSourceInterface {

	/**
	 * The Activity types of a person's own file changes.
	 */
	public const TYPES = ['file_created', 'file_changed', 'file_deleted', 'file_restored'];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db   The database the Activity app writes to.
	 * @param IAppManager   $apps Tells whether the Activity app is enabled.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IAppManager $apps,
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
		return 'files';
	}//end name()

	/**
	 * Whether the Activity app is enabled.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	#[Override]
	public function isAvailable(): bool {
		return $this->apps->isEnabledForAnyone('activity');
	}//end isAvailable()

	/**
	 * The caller's own file actions of the day.
	 *
	 * @param TimelineDay $day The caller and the day.
	 *
	 * @return TimelinePart
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	#[Override]
	public function read(TimelineDay $day): TimelinePart {
		$result = $this->query(day: $day)->executeQuery();
		$events = [];
		while (($row = $result->fetch()) !== false) {
			$events[] = new TimelineEvent(
				at: (int)$row['timestamp'],
				object: 'file/'.(string)$row['object_id'],
				title: basename((string)$row['file']),
				app: 'files',
			);
		}

		$result->closeCursor();

		return new TimelinePart(events: $events);
	}//end read()

	/**
	 * The query for the caller's own file actions of the day, oldest first.
	 *
	 * @param TimelineDay $day The caller and the day.
	 *
	 * @return IQueryBuilder
	 */
	private function query(TimelineDay $day): IQueryBuilder {
		$query = $this->db->getQueryBuilder();
		$query->select('timestamp', 'object_id', 'file')
			->from('activity')
			->where($query->expr()->eq('app', $query->createNamedParameter('files')))
			->andWhere($query->expr()->eq('user', $query->createNamedParameter($day->userId)))
			->andWhere($query->expr()->eq('affecteduser', $query->createNamedParameter($day->userId)))
			->andWhere($query->expr()->in('type', $query->createNamedParameter(self::TYPES, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($query->expr()->gte('timestamp', $query->createNamedParameter($day->from->getTimestamp(), IQueryBuilder::PARAM_INT)))
			->andWhere($query->expr()->lt('timestamp', $query->createNamedParameter($day->until->getTimestamp(), IQueryBuilder::PARAM_INT)))
			->orderBy('timestamp', 'ASC');

		return $query;
	}//end query()
}//end class
