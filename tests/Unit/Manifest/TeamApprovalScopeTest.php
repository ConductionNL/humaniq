<?php

/**
 * The team timesheet-approval queue against the seed.
 *
 * TeamUrengoedkeuring is the Timesheet index with a fixed `managerUserId: @me`
 * base filter and a `status: submitted` default filter. This applies both to
 * the seeded timesheets for the `admin` user, the way the index asks
 * OpenRegister once `@me` is resolved.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Manifest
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
 * @spec openspec/specs/mss-team-scope/spec.md#REQ-MSS-002
 * @spec openspec/specs/performance-reviews/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the team-scoped timesheet queue.
 */
class TeamApprovalScopeTest extends TestCase {

	/**
	 * Every seeded Timesheet in the register fragments.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function seededTimesheets(): array {
		$rows = [];
		foreach (glob(dirname(__DIR__, 3) . '/lib/Settings/{register.d,demo.d}/*.json', GLOB_BRACE) as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			foreach (($fragment['components']['objects'] ?? []) as $object) {
				if (($object['@self']['schema'] ?? null) === 'Timesheet') {
					$rows[] = $object;
				}
			}
		}
		return $rows;
	}//end seededTimesheets()

	/**
	 * Mss-team-scope "Team queue shows only my team's submitted records": for `admin` the queue lists the
	 * submitted timesheets stamped `managerUserId: admin` and nothing else; a submitted timesheet without
	 * that stamp and a stamped one that is not submitted stay out.
	 *
	 * @spec openspec/specs/mss-team-scope/spec.md#REQ-MSS-002
	 *
	 * @return void
	 */
	public function testTheTeamQueueListsOnlyMyTeamsSubmittedTimesheets(): void {
		$raw    = file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		$pages  = array_column(json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['pages'], null, 'id');
		$config = $pages['TeamUrengoedkeuring']['config'];

		self::assertSame('Timesheet', $config['schema']);
		self::assertSame('@me', $config['filter']['managerUserId']);
		self::assertSame('submitted', $config['defaultFilters']['status']);

		$query = array_merge($config['defaultFilters'], $config['filter']);
		unset($query['administrationId']);
		$query = array_map(static fn ($value) => ($value === '@me') ? 'admin' : $value, $query);

		$seeded = $this->seededTimesheets();
		$extra  = [
			['@self' => ['slug' => 'other-team-submitted'], 'status' => 'submitted', 'managerUserId' => 'sanne'],
			['@self' => ['slug' => 'mine-approved'], 'status' => 'approved', 'managerUserId' => 'admin'],
		];
		$listed = array_filter(
			array_merge($seeded, $extra),
			static function (array $row) use ($query): bool {
				foreach ($query as $field => $value) {
					if (($row[$field] ?? null) !== $value) {
						return false;
					}
				}
				return true;
			}
		);
		$slugs = array_map(static fn (array $row): string => $row['@self']['slug'], array_values($listed));

		$expected = [];
		foreach ($seeded as $row) {
			if (($row['status'] ?? null) === 'submitted' && ($row['managerUserId'] ?? null) === 'admin') {
				$expected[] = $row['@self']['slug'];
			}
		}
		self::assertNotSame([], $expected, 'the seed carries a submitted timesheet stamped for admin');
		self::assertSame($expected, $slugs);
		self::assertNotContains('timesheet-elidrissi-2026-09', $slugs, 'submitted but not stamped for admin');
	}//end testTheTeamQueueListsOnlyMyTeamsSubmittedTimesheets()

	/**
	 * Performance-reviews "Employee sees own review only": MijnBeoordelingen filters PerformanceReview on a
	 * required `userId: @me`, so for `admin` exactly the seeded review stamped `userId: admin` is listed.
	 *
	 * @spec openspec/specs/performance-reviews/spec.md
	 *
	 * @return void
	 */
	public function testMijnBeoordelingenListsOnlyTheCallersReview(): void {
		$raw    = file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		$pages  = array_column(json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['pages'], null, 'id');
		$config = $pages['MijnBeoordelingen']['config'];

		self::assertSame('PerformanceReview', $config['schema']);
		self::assertSame('@me', $config['filter']['userId']);

		$reviews = [];
		foreach (glob(dirname(__DIR__, 3) . '/lib/Settings/{register.d,demo.d}/*.json', GLOB_BRACE) as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			foreach (($fragment['components']['objects'] ?? []) as $object) {
				if (($object['@self']['schema'] ?? null) === 'PerformanceReview') {
					$reviews[] = $object;
				}
			}
		}
		self::assertGreaterThan(1, count($reviews), 'the seed carries more than one review');

		$listed = array_values(
			array_filter($reviews, static fn (array $review): bool => ($review['userId'] ?? null) === 'admin')
		);
		self::assertSame(['review-jansen-2026'], array_map(static fn (array $r): string => $r['@self']['slug'], $listed));
	}//end testMijnBeoordelingenListsOnlyTheCallersReview()
}//end class
