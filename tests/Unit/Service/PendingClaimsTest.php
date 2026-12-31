<?php

/**
 * Pending claims test
 *
 * The claim arbitration between two processes handing one run off: a fresh
 * pending claim or any other active record is a rival, a stale pending claim
 * is not, the claim never rivals itself, and a rival of another run is told
 * apart from one of the same run.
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

use OCA\Humaniq\Service\PendingClaims;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Rival, stale and other-run arbitration of handoff claims.
 */
#[CoversClass(\OCA\Humaniq\Service\PendingClaims::class)]
class PendingClaimsTest extends TestCase {

	/**
	 * A record whose last update was the given number of seconds ago.
	 *
	 * @param string $id      The record id.
	 * @param string $status  The status.
	 * @param int    $ageSecs Seconds since the last update.
	 * @param string $runId   The payroll run id.
	 *
	 * @return array<string, mixed>
	 */
	private static function record(string $id, string $status, int $ageSecs, string $runId = 'run-1'): array {
		return ['id' => $id, 'status' => $status, 'payrollRunId' => $runId, '@self' => ['updated' => gmdate('c', time() - $ageSecs)]];
	}//end record()

	/**
	 * A fresh pending claim of another process is a rival; the claim itself never is.
	 *
	 * @return void
	 */
	public function testAFreshPendingClaimIsARival(): void {
		$claims = new PendingClaims(['pending', 'created']);
		$own = self::record('mine', 'pending', 0);
		$fresh = self::record('theirs', 'pending', 60);

		self::assertSame($fresh, $claims->rival([$own, $fresh], $own));
		self::assertNull($claims->rival([$own], $own));
	}//end testAFreshPendingClaimIsARival()

	/**
	 * A stale pending claim is no rival but stale; an inactive record is neither; a created one rivals at any age.
	 *
	 * @return void
	 */
	public function testStaleAndInactiveRecordsAreNoRivals(): void {
		$claims = new PendingClaims(['pending', 'created']);
		$own = ['@self' => ['id' => 'mine'], 'status' => 'pending'];
		$stale = self::record('old', 'pending', 901);
		$failed = self::record('gone', 'failed', 10);
		$created = self::record('done', 'created', 86400);

		self::assertNull($claims->rival([$own, $stale, $failed], $own));
		self::assertSame([$stale], $claims->staleOthers([$own, $stale, $failed, $created], $own));
		self::assertSame($created, $claims->rival([$stale, $failed, $created], $own));
	}//end testStaleAndInactiveRecordsAreNoRivals()

	/**
	 * A record without a timestamp is never fresh.
	 *
	 * @return void
	 */
	public function testARecordWithoutATimestampIsNeverFresh(): void {
		$claims = new PendingClaims(['pending']);

		self::assertFalse($claims->isFresh(['status' => 'pending']));
		self::assertTrue($claims->isFresh(['@self' => ['created' => gmdate('c')]]));
	}//end testARecordWithoutATimestampIsNeverFresh()

	/**
	 * A rival of another payroll run is told apart from one of the same run, ignoring whitespace.
	 *
	 * @return void
	 */
	public function testARivalOfAnotherRunIsToldApart(): void {
		$claims = new PendingClaims(['pending']);

		self::assertTrue($claims->isAnotherRun(['payrollRunId' => 'run-2'], ['payrollRunId' => 'run-1']));
		self::assertFalse($claims->isAnotherRun(['payrollRunId' => ' run-1 '], ['payrollRunId' => 'run-1']));
	}//end testARivalOfAnotherRunIsToldApart()
}//end class
