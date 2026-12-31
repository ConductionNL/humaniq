<?php

/**
 * Manager access stamps failure test
 *
 * The failure branches of the manager access pass: a schema read that hits
 * the row cap, a lookup read that was cut off (no restamp on partial data),
 * a lookup that throws mid-record, and a refresh whose whole pass throws.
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
 *
 * @spec openspec/changes/manager-record-access/specs/mss-team-scope/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\ManagerAccessStamps;
use OCA\Humaniq\Service\OrgLookups;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A pass never restamps on partial or failing reads, and says so in the log.
 */
#[CoversClass(\OCA\Humaniq\Service\ManagerAccessStamps::class)]
#[UsesClass(\OCA\Humaniq\Service\InternalWriteMarker::class)]
class ManagerAccessStampsFailureTest extends TestCase {

	/**
	 * @var HoursRegisterGateway&MockObject
	 */
	private HoursRegisterGateway&MockObject $gateway;

	/**
	 * @var OrgLookups&MockObject
	 */
	private OrgLookups&MockObject $org;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Rows per schema that loadAll answers.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->rows = [];
		$this->gateway = $this->createMock(HoursRegisterGateway::class);
		$this->gateway->method('loadAll')->willReturnCallback(fn (string $schema): array => ($this->rows[$schema] ?? []));
		$this->org = $this->createMock(OrgLookups::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return ManagerAccessStamps
	 */
	private function service(): ManagerAccessStamps {
		return new ManagerAccessStamps($this->gateway, new InternalWriteMarker(), $this->org, $this->logger);
	}//end service()

	/**
	 * The lookups answer complete or cut off.
	 *
	 * @param bool $complete Whether every lookup read was complete.
	 *
	 * @return void
	 */
	private function lookups(bool $complete): void {
		$this->org->method('read')->willReturn(['assignments' => [], 'units' => [], 'employees' => [], 'complete' => $complete]);
	}//end lookups()

	/**
	 * A schema read that reaches the row cap counts as failed and is logged.
	 *
	 * @return void
	 */
	public function testAReadAtTheRowCapIsAFailure(): void {
		$this->lookups(true);
		$this->rows['Employee'] = array_fill(0, HoursRegisterGateway::MAX_ROWS, []);
		$this->gateway->expects(self::never())->method('save');
		$this->logger->expects(self::once())->method('error')->with('humaniq: manager access read was cut off', ['schema' => 'Employee', 'rows' => HoursRegisterGateway::MAX_ROWS]);

		$report = $this->service()->run(false, '2026-07-01');

		self::assertSame(['inspected' => HoursRegisterGateway::MAX_ROWS, 'changed' => 0, 'failed' => 1], $report['Employee']);
		self::assertSame(['inspected' => 0, 'changed' => 0, 'failed' => 0], $report['SickLeaveCase']);
	}//end testAReadAtTheRowCapIsAFailure()

	/**
	 * A stale stamp is not rewritten while a lookup read was cut off.
	 *
	 * @return void
	 */
	public function testAStaleStampIsNotRewrittenOnPartialLookups(): void {
		$this->lookups(false);
		$this->org->method('managerOf')->with('emp-sam', '2026-07-01')->willReturn('mila');
		$this->org->method('accountOf')->willReturn('sam');
		$this->org->method('deputiesOf')->willReturn([]);
		$this->rows['SickLeaveCase'] = [['id' => 'sl-1', 'employeeId' => 'emp-sam', 'managerUserId' => 'kees']];
		$this->gateway->expects(self::never())->method('save');
		$this->logger->expects(self::once())->method('error')->with('humaniq: manager access not restamped, a lookup read was cut off', ['schema' => 'SickLeaveCase', 'id' => 'sl-1']);

		$report = $this->service()->run(false, '2026-07-01');

		self::assertSame(['inspected' => 1, 'changed' => 0, 'failed' => 1], $report['SickLeaveCase']);
	}//end testAStaleStampIsNotRewrittenOnPartialLookups()

	/**
	 * A stale stamp on complete lookups is rewritten with the resolved manager.
	 *
	 * @return void
	 */
	public function testAStaleStampIsRewrittenOnCompleteLookups(): void {
		$this->lookups(true);
		$this->org->method('managerOf')->willReturn('mila');
		$this->org->method('accountOf')->willReturn('sam');
		$this->org->method('deputiesOf')->with('mila', '2026-07-01')->willReturn(['sam', 'mila', 'dirk']);
		$this->rows['SickLeaveCase'] = [['id' => 'sl-1', 'employeeId' => 'emp-sam', 'managerUserId' => 'kees', '@self' => ['id' => 'sl-1']]];
		$this->gateway->expects(self::once())->method('save')->with(['id' => 'sl-1', 'employeeId' => 'emp-sam', 'managerUserId' => 'mila', 'deputyUserIds' => ['dirk']], 'SickLeaveCase', 'sl-1');
		$this->logger->expects(self::never())->method('error');

		$report = $this->service()->run(false, '2026-07-01');

		self::assertSame(['inspected' => 1, 'changed' => 1, 'failed' => 0], $report['SickLeaveCase']);
	}//end testAStaleStampIsRewrittenOnCompleteLookups()

	/**
	 * A lookup that throws mid-record fails that record only and is logged.
	 *
	 * @return void
	 */
	public function testAThrowingLookupFailsTheRecord(): void {
		$this->lookups(true);
		$this->org->method('managerOf')->willThrowException(new RuntimeException('org unit missing'));
		$this->rows['LeaveTransaction'] = [['id' => 'lt-1', 'employeeId' => 'emp-sam']];
		$this->gateway->expects(self::never())->method('save');
		$this->logger->expects(self::once())->method('error')->with('humaniq: manager access could not be restamped', ['schema' => 'LeaveTransaction', 'id' => 'lt-1', 'error' => 'org unit missing']);

		$report = $this->service()->run(false, '2026-07-01');

		self::assertSame(['inspected' => 1, 'changed' => 0, 'failed' => 1], $report['LeaveTransaction']);
	}//end testAThrowingLookupFailsTheRecord()

	/**
	 * A refresh whose pass throws is logged as a warning and does not propagate.
	 *
	 * @return void
	 */
	public function testAFailingRefreshIsLoggedNotThrown(): void {
		$this->org->method('read')->willThrowException(new RuntimeException('register down'));
		$this->logger->expects(self::once())->method('warning')->with('humaniq: manager access refresh failed', ['exception' => 'register down']);

		$this->service()->refresh('2026-07-01');
	}//end testAFailingRefreshIsLoggedNotThrown()
}//end class
