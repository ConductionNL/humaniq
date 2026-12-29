<?php

/**
 * Interview orphan reconciler test
 *
 * The orphan sweep over the interview calendar: a backend that cannot list
 * its objects stops the sweep with a warning, a backend without a delete
 * reports each orphan as failed, and only hrmq-interview objects whose
 * source is gone are removed.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\InterviewCalendarTarget;
use OCA\Humaniq\Service\InterviewOrphanReconciler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The orphan sweep removes only gone hrmq-interview objects and reports each.
 */
#[CoversClass(\OCA\Humaniq\Service\InterviewOrphanReconciler::class)]
#[UsesClass(\OCA\Humaniq\Service\CalendarTarget::class)]
class InterviewOrphanReconcilerTest extends TestCase {

	/**
	 * A target over the given backend.
	 *
	 * @param object $backend The CalDAV backend double.
	 *
	 * @return InterviewCalendarTarget
	 */
	private function target(object $backend): InterviewCalendarTarget {
		return new InterviewCalendarTarget($backend, 7, 'principals/users/hr', 'interviews');
	}//end target()

	/**
	 * A backend that cannot list its objects stops the sweep with a warning.
	 *
	 * @return void
	 */
	public function testAListingFailureStopsTheSweep(): void {
		$backend = new class {
			public function getCalendarObjects($calendarId): array {
				throw new RuntimeException('dav down');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with('InterviewOrphanReconciler: kon kalenderobjecten niet ophalen voor reconciliatie: dav down');
		$results = [['kept' => true]];

		(new InterviewOrphanReconciler($logger))->reconcile($this->target($backend), [], $results);

		self::assertSame([['kept' => true]], $results);
	}//end testAListingFailureStopsTheSweep()

	/**
	 * A backend without a delete reports each orphan as failed, naming why.
	 *
	 * @return void
	 */
	public function testABackendWithoutDeleteReportsTheOrphanFailed(): void {
		$backend = new class {
			public function getCalendarObjects($calendarId): array {
				return [['uri' => 'hrmq-interview-int-9.ics']];
			}
		};
		$results = [];

		(new InterviewOrphanReconciler(new NullLogger()))->reconcile($this->target($backend), [], $results);

		self::assertSame([['type' => 'interview', 'sourceId' => 'int-9', 'status' => 'failed', 'message' => 'Verwijderen weeskalenderobject mislukt: CalDavBackend::deleteCalendarObject is not available.']], $results);
	}//end testABackendWithoutDeleteReportsTheOrphanFailed()

	/**
	 * Only hrmq-interview objects whose source is gone are deleted; a failing delete is reported.
	 *
	 * @return void
	 */
	public function testOnlyGoneInterviewObjectsAreRemoved(): void {
		$backend = new class {
			public array $deleted = [];
			public function getCalendarObjects($calendarId): array {
				return [['uri' => 'hrmq-interview-live.ics'], ['uri' => 'hrmq-interview-gone.ics'], ['uri' => 'other.ics'], ['uri' => 'hrmq-interview-stuck.ics'], 'not-an-array'];
			}
			public function deleteCalendarObject($calendarId, string $uri): void {
				if ($uri === 'hrmq-interview-stuck.ics') {
					throw new RuntimeException('locked');
				}

				$this->deleted[] = [$calendarId, $uri];
			}
		};
		$results = [];

		(new InterviewOrphanReconciler(new NullLogger()))->reconcile($this->target($backend), ['live'], $results);

		self::assertSame([[7, 'hrmq-interview-gone.ics']], $backend->deleted);
		self::assertSame([['gone', 'removed'], ['stuck', 'failed']], array_map(static fn (array $r): array => [$r['sourceId'], $r['status']], $results));
		self::assertSame('Verwijderen weeskalenderobject mislukt: locked', $results[1]['message']);
	}//end testOnlyGoneInterviewObjectsAreRemoved()
}//end class
