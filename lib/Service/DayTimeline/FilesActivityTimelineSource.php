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

use DateTimeImmutable;
use OCA\Humaniq\Kernel\Contracts\TimelineSourceInterface;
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
		$query = $this->db->getQueryBuilder();
		$query->select('timestamp', 'object_id', 'file')
			->from('activity')
			->where($query->expr()->eq('app', $query->createNamedParameter('files')))
			->andWhere($query->expr()->eq('user', $query->createNamedParameter($userId)))
			->andWhere($query->expr()->eq('affecteduser', $query->createNamedParameter($userId)))
			->andWhere($query->expr()->in('type', $query->createNamedParameter(self::TYPES, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($query->expr()->gte('timestamp', $query->createNamedParameter($from->getTimestamp(), IQueryBuilder::PARAM_INT)))
			->andWhere($query->expr()->lt('timestamp', $query->createNamedParameter($until->getTimestamp(), IQueryBuilder::PARAM_INT)))
			->orderBy('timestamp', 'ASC');

		$result = $query->executeQuery();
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
}//end class
