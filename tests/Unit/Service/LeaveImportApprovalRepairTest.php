<?php

/**
 * Tests for LeaveImportApprovalRepair and the command that runs it.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Command\LeaveClearImportApprovalsCommand;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\LeaveImportApprovalRepair;
use OCA\Humaniq\Support\ProcessFieldRepairScope;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Only an import stamp is cleared; a real approval is never touched.
 */
class LeaveImportApprovalRepairTest extends TestCase {

	private const AT = '2026-12-22T09:00:00Z';

	/**
	 * A leave request the import stamped: never submitted, approved by admin at AT with a matching decision.
	 *
	 * @return array<string, mixed>
	 */
	private static function stamped(): array {
		return [
			'id' => 'lr-imported',
			'status' => 'approved',
			'submittedAt' => null,
			'approvedBy' => 'admin',
			'approvedAt' => self::AT,
			'decisions' => [['step' => 'manager', 'decision' => 'approved', 'by' => 'admin', 'at' => self::AT, 'remark' => null]],
		];
	}

	/**
	 * A real approval: submitted first, approved by a manager.
	 *
	 * @return array<string, mixed>
	 */
	private static function real(): array {
		return array_merge(self::stamped(), ['id' => 'lr-real', 'submittedAt' => '2026-12-01T08:00:00Z']);
	}

	public function testOnlyEverySignTogetherCountsAsAnImportStamp(): void {
		$this->assertTrue(LeaveImportApprovalRepair::isImportStamp(self::stamped(), 'admin'));
		$this->assertFalse(LeaveImportApprovalRepair::isImportStamp(self::real(), 'admin'), 'a submitted request was approved for real');
		$this->assertFalse(LeaveImportApprovalRepair::isImportStamp(self::stamped(), 'hr1'), 'another account');
		$this->assertFalse(LeaveImportApprovalRepair::isImportStamp(array_merge(self::stamped(), ['decisions' => []]), 'admin'), 'no matching decision');
		$this->assertFalse(LeaveImportApprovalRepair::isImportStamp(array_merge(self::stamped(), ['approvedAt' => '2026-12-22T09:00:01Z']), 'admin'), 'decision at another time');
		$this->assertFalse(LeaveImportApprovalRepair::isImportStamp(array_merge(self::stamped(), ['approvedAt' => null]), 'admin'));
	}

	public function testTheDecisionTimeMatchesApprovedAtWhateverItsFormat(): void {
		$stored = array_merge(self::stamped(), ['approvedAt' => '2026-12-22T14:31:46Z']);
		$stored['decisions'][0]['at'] = '2026-12-22T14:31:46+00:00';
		$this->assertTrue(LeaveImportApprovalRepair::isImportStamp($stored, 'admin'), 'Z against +00:00');

		$swapped = array_merge(self::stamped(), ['approvedAt' => '2026-12-22T14:31:46+00:00']);
		$swapped['decisions'][0]['at'] = '2026-12-22T14:31:46Z';
		$this->assertTrue(LeaveImportApprovalRepair::isImportStamp($swapped, 'admin'), '+00:00 against Z');

		$this->assertSame([], LeaveImportApprovalRepair::cleared($stored, 'admin')['decisions'], 'the stamped decision is the one removed');
	}

	public function testSameSecondComparesInstantsNotStrings(): void {
		$this->assertTrue(LeaveImportApprovalRepair::sameSecond('2026-12-22T14:31:46Z', '2026-12-22T15:31:46+01:00'));
		$this->assertTrue(LeaveImportApprovalRepair::sameSecond('2026-12-22T14:31:46.400Z', '2026-12-22T14:31:46+00:00'), 'second precision');
		$this->assertFalse(LeaveImportApprovalRepair::sameSecond('2026-12-22T14:31:46Z', '2026-12-22T14:31:47Z'));
		$this->assertFalse(LeaveImportApprovalRepair::sameSecond(null, null), 'no time is no match');
		$this->assertFalse(LeaveImportApprovalRepair::sameSecond('', '2026-12-22T14:31:46Z'));
		$this->assertFalse(LeaveImportApprovalRepair::sameSecond('not a time', 'not a time'));
	}

	public function testClearingKeepsOtherDecisions(): void {
		$earlier = ['step' => 'manager', 'decision' => 'rejected', 'by' => 'manager0', 'at' => '2026-11-01T08:00:00Z', 'remark' => 'x'];
		$row = self::stamped();
		array_unshift($row['decisions'], $earlier);

		$cleared = LeaveImportApprovalRepair::cleared($row, 'admin');

		$this->assertNull($cleared['approvedBy']);
		$this->assertNull($cleared['approvedAt']);
		$this->assertSame([$earlier], $cleared['decisions']);
		$this->assertSame('approved', $cleared['status'], 'the imported state stays');
	}

	public function testApplyWritesOnlyCandidatesInsideTheRepairScope(): void {
		$scope = new ProcessFieldRepairScope();
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('loadAll')->willReturn([self::stamped(), self::real()]);
		$writes = [];
		$gateway->method('save')->willReturnCallback(function (array $payload, string $schema, ?string $uuid) use (&$writes, $scope): object {
			$writes[] = [$uuid, $payload['approvedBy'], $scope->isActive()];
			return new \stdClass();
		});

		$repair = new LeaveImportApprovalRepair($gateway, $scope);
		$this->assertSame(1, $repair->apply($repair->candidates('admin'), 'admin'));
		$this->assertSame([['lr-imported', null, true]], $writes);
		$this->assertFalse($scope->isActive(), 'the scope ends after the write');
	}

	public function testTheCommandIsADryRunUnlessApplied(): void {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('loadAll')->willReturn([self::stamped(), self::real()]);
		$gateway->expects($this->once())->method('save')->willReturn(new \stdClass());
		$tester = new CommandTester(new LeaveClearImportApprovalsCommand(new LeaveImportApprovalRepair($gateway, new ProcessFieldRepairScope())));

		$tester->execute([]);
		$this->assertStringContainsString('1 leave requests carry an import stamp by admin. Nothing was written', $tester->getDisplay());
		$this->assertStringContainsString('lr-imported', $tester->getDisplay());
		$this->assertStringNotContainsString('lr-real', $tester->getDisplay());

		$tester->execute(['--apply' => true]);
		$this->assertStringContainsString('Cleared the import stamp on 1 leave requests.', $tester->getDisplay());
	}
}
