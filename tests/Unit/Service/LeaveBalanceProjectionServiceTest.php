<?php

/**
 * Unit tests for LeaveBalanceProjectionService.
 *
 * Pins the contract that `LeaveBalance.usedHours` is the SUM of the approved
 * LeaveRequests behind it: approving moves the balance, leaving `approved`
 * returns the hours, and an unchanged projection writes nothing at all. Also
 * pins the hours-derivation rules for the common case of a multi-day request
 * that carries only start and end dates.
 *
 * Drives the service through the same fake ObjectService double the
 * LeaveBuySellSettlementService suite uses (a fake collaborator, not a fake of
 * the logic under test) because the real OpenRegister ObjectService is a
 * sibling-app dependency this standalone suite does not have. Every assertion
 * is against what the fake RECORDED being written, never against the service's
 * own return value.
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
 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\LeaveBalanceProjectionService;
use OCA\Humaniq\Service\LeaveHoursCalculator;
use OCA\Humaniq\Service\LeaveTypeResolver;
use OCA\Humaniq\Service\LeaveUsedHoursScope;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Service\WorkingCalendarReader;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for LeaveBalanceProjectionService.
 *
 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
 */
class LeaveBalanceProjectionServiceTest extends TestCase {

	/**
	 * Build a fake ObjectService double supporting the subset the projection
	 * service uses: `setRegister()`/`setSchema()`/`findAll()` and
	 * `saveObject()`, recording every write.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
	 *
	 * @return object The fake ObjectService.
	 */
	private function fakeObjectService(array $rowsBySchema = []): object {
		return new class($rowsBySchema) {
			/**
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Every saveObject() call, as `['schema' => ..., 'object' => ...]`.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
			 */
			public function __construct(
				public array $rowsBySchema,
			) {

			}//end __construct()

			/**
			 * @param string $register Register slug (unused by the fake).
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}//end setRegister()

			/**
			 * @param string $schema Schema name.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * @param array<string, mixed> $options Query options (unused by the fake).
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $options = []): array {
				return $this->rowsBySchema[$this->schema] ?? [];
			}//end findAll()

			/**
			 * @param array<string, mixed> $object The object to save.
			 * @param string|null $register Register slug (unused by the fake).
			 * @param string|null $schema Schema name.
			 * @param string|null $uuid Existing id when updating.
			 * @param bool $_rbac Unused by the fake.
			 * @param bool $_multitenancy Unused by the fake.
			 *
			 * @return array<string, mixed> The saved object (with its id).
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$targetSchema = ($schema ?? $this->schema);
				$id = ($uuid ?? (string)($object['id'] ?? ''));
				$saved = array_merge($object, ['id' => $id]);

				$this->saved[] = ['schema' => $targetSchema, 'object' => $saved];

				$rows = ($this->rowsBySchema[$targetSchema] ?? []);
				$replaced = false;
				foreach ($rows as $i => $row) {
					if ((string)($row['id'] ?? '') === $id) {
						$rows[$i] = $saved;
						$replaced = true;
						break;
					}
				}

				if ($replaced === false) {
					$rows[] = $saved;
				}

				$this->rowsBySchema[$targetSchema] = $rows;

				return $saved;
			}//end saveObject()

		};

	}//end fakeObjectService()

	/**
	 * Build a fully-wired projection service plus its fake ObjectService double.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
	 *
	 * @return array{0: LeaveBalanceProjectionService, 1: object}
	 */
	private function service(array $rowsBySchema = [], ?LoggerInterface $logger = null): array {
		$fake = $this->fakeObjectService($rowsBySchema);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($fake);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		// ADR-083: objectService() establishes availability first, and a bare
		// createMock() answers a bool method with false.
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		$logger = ($logger ?? $this->createMock(LoggerInterface::class));

		return [new LeaveBalanceProjectionService($container, $settings, $logger), $fake];

	}//end service()

	/**
	 * One holiday balance for 2026 plus the requests given.
	 *
	 * @param array<int, array<string, mixed>> $requests The LeaveRequest rows.
	 * @param array<string, mixed> $balanceOverrides Fields to override on the balance.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function fixture(array $requests, array $balanceOverrides = []): array {
		$balance = array_merge(
			[
				'id' => 'bal-1',
				'employeeId' => 'emp-1',
				'year' => 2026,
				'leaveType' => 'holiday',
				'entitledHours' => 160.0,
				'bovenwettelijkHours' => 0.0,
				'usedHours' => 0.0,
				'contractHoursPerWeek' => 40.0,
			],
			$balanceOverrides
		);

		return [
			'LeaveBalance' => [$balance],
			'LeaveRequest' => $requests,
		];

	}//end fixture()

	/**
	 * The usedHours value written onto the balance, or null when nothing was written.
	 *
	 * @param object $fake The fake ObjectService.
	 *
	 * @return float|null The written usedHours.
	 */
	private function writtenUsedHours(object $fake): ?float {
		foreach ($fake->saved as $write) {
			if ($write['schema'] === 'LeaveBalance') {
				return (float)$write['object']['usedHours'];
			}
		}

		return null;

	}//end writtenUsedHours()

	/**
	 * An approved request moves the balance by its explicit hours.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
	 */
	public function testApprovedRequestIsProjectedOntoTheBalance(): void {
		$request = [
			'id' => 'req-1',
			'employeeId' => 'emp-1',
			'leaveType' => 'holiday',
			'startDate' => '2026-03-02',
			'endDate' => '2026-03-06',
			'hours' => 40,
			'status' => 'approved',
		];

		[$service, $fake] = $this->service($this->fixture([$request]));
		$service->projectForRequest($request);

		$this->assertSame(40.0, $this->writtenUsedHours($fake));

	}//end testApprovedRequestIsProjectedOntoTheBalance()

	/**
	 * A type that draws no balance posts nothing: the same approved request,
	 * with `unpaid` administered as `drawsFromBalance` false, leaves the
	 * balance where it was.
	 *
	 * The drawing type above is the control. Without it, "nothing was written"
	 * could equally mean the projection never runs in this harness.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-T01
	 */
	public function testATypeThatDrawsNoBalancePostsNothing(): void {
		$request = [
			'id' => 'req-1',
			'employeeId' => 'emp-1',
			'leaveType' => 'unpaid',
			'startDate' => '2026-03-02',
			'endDate' => '2026-03-06',
			'hours' => 40,
			'status' => 'approved',
		];

		$rows = $this->fixture([$request]);
		$rows['LeaveBalance'][0]['leaveType'] = 'unpaid';
		$rows['LeaveType'] = [
			['id' => 'type-unpaid', 'code' => 'unpaid', 'label' => 'Onbetaald verlof', 'drawsFromBalance' => false],
		];

		[$service, $fake] = $this->service($rows);
		$service->projectForRequest($request);

		$this->assertNull($this->writtenUsedHours($fake), 'An unpaid approval must not move a balance');
	}//end testATypeThatDrawsNoBalancePostsNothing()

	/**
	 * Unreadable leave types (a row that cannot be serialised) are logged and
	 * the request projects as before, drawing from the balance, so a register
	 * hiccup never stops counting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-T01
	 */
	public function testUnreadableLeaveTypesProjectAsBefore(): void {
		$request = [
			'id' => 'req-1',
			'employeeId' => 'emp-1',
			'leaveType' => 'holiday',
			'startDate' => '2026-03-02',
			'endDate' => '2026-03-06',
			'hours' => 40,
			'status' => 'approved',
		];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->atLeastOnce())->method('info')
			->with('humaniq: the leave types could not be read, so the balance projection ran as before: LeaveType unreadable');
		$rows = $this->fixture([$request]);
		$rows['LeaveType'] = [
			new class implements \JsonSerializable {
				/**
				 * @return array<string, mixed>
				 */
				public function jsonSerialize(): array {
					throw new \RuntimeException('LeaveType unreadable');
				}//end jsonSerialize()
			},
		];

		[$service, $fake] = $this->service($rows, $logger);
		$service->projectForRequest($request);

		$this->assertSame(40.0, $this->writtenUsedHours($fake));
	}//end testUnreadableLeaveTypesProjectAsBefore()

	/**
	 * A request that is not approved contributes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
	 */
	public function testAnUnapprovedRequestContributesNothing(): void {
		$request = [
			'id' => 'req-1',
			'employeeId' => 'emp-1',
			'leaveType' => 'holiday',
			'startDate' => '2026-03-02',
			'endDate' => '2026-03-06',
			'hours' => 40,
			'status' => 'submitted',
		];

		// The balance already carries 40 from a previous approval, so a correct
		// recompute must write 0 rather than leave the stale value alone.
		$rows = $this->fixture([$request], ['usedHours' => 40.0]);

		[$service, $fake] = $this->service($rows);
		$service->projectForRequest($request);

		$this->assertSame(0.0, $this->writtenUsedHours($fake));

	}//end testAnUnapprovedRequestContributesNothing()

	/**
	 * An unchanged projection issues no write at all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
	 */
	public function testAnUnchangedProjectionWritesNothing(): void {
		$request = [
			'id' => 'req-1',
			'employeeId' => 'emp-1',
			'leaveType' => 'holiday',
			'startDate' => '2026-03-02',
			'endDate' => '2026-03-06',
			'hours' => 40,
			'status' => 'approved',
		];

		$rows = $this->fixture(
			[$request],
			['usedHours' => 40.0, 'usedStatutoryHours' => 40.0, 'usedBovenwettelijkHours' => 0.0, 'expiredHours' => 0.0, 'bovenwettelijkExpiryDate' => '2031-12-31']
		);

		[$service, $fake] = $this->service($rows);
		$service->projectForRequest($request, '2026-03-10');

		$this->assertSame([], $fake->saved);

	}//end testAnUnchangedProjectionWritesNothing()

	/**
	 * Several approved requests sum, and other employees are excluded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
	 */
	public function testOnlyTheBalancesOwnApprovedRequestsAreSummed(): void {
		$mine = [
			'id' => 'req-1',
			'employeeId' => 'emp-1',
			'leaveType' => 'holiday',
			'startDate' => '2026-03-02',
			'endDate' => '2026-03-06',
			'hours' => 40,
			'status' => 'approved',
		];
		$alsoMine = array_merge($mine, ['id' => 'req-2', 'hours' => 8]);
		$otherEmployee = array_merge($mine, ['id' => 'req-3', 'employeeId' => 'emp-2', 'hours' => 100]);
		$otherType = array_merge($mine, ['id' => 'req-4', 'leaveType' => 'sick', 'hours' => 100]);
		$otherYear = array_merge(
			$mine,
			['id' => 'req-5', 'startDate' => '2025-03-03', 'endDate' => '2025-03-07', 'hours' => 100]
		);

		$rows = $this->fixture([$mine, $alsoMine, $otherEmployee, $otherType, $otherYear]);

		[$service, $fake] = $this->service($rows);
		$service->projectForRequest($mine);

		$this->assertSame(48.0, $this->writtenUsedHours($fake));

	}//end testOnlyTheBalancesOwnApprovedRequestsAreSummed()

	/**
	 * With no matching balance nothing is written and nothing is created.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
	 */
	public function testAMissingBalanceIsNeverCreated(): void {
		$request = [
			'id' => 'req-1',
			'employeeId' => 'emp-unknown',
			'leaveType' => 'holiday',
			'startDate' => '2026-03-02',
			'endDate' => '2026-03-06',
			'hours' => 40,
			'status' => 'approved',
		];

		[$service, $fake] = $this->service($this->fixture([$request]));
		$service->projectForRequest($request);

		$this->assertSame([], $fake->saved);

	}//end testAMissingBalanceIsNeverCreated()

	/**
	 * The whole answer of each basis: explicit hours in their own year and
	 * in another, no contract, and the contract average.
	 *
	 * @return void
	 */
	public function testTheWholeRequestHoursAnswers(): void {
		self::assertSame(['hours' => 6.5, 'derivable' => true, 'basis' => 'explicit', 'days' => []], LeaveHoursCalculator::requestHours(['hours' => '6.5', 'startDate' => '2026-12-31'], null, 2026));
		self::assertSame(['hours' => 0.0, 'derivable' => true, 'basis' => 'explicit', 'days' => []], LeaveHoursCalculator::requestHours(['hours' => 6.5, 'startDate' => '2026-12-31'], 40.0, 2027));
		self::assertSame(['hours' => 0.0, 'derivable' => false, 'basis' => 'contract-average', 'days' => []], LeaveHoursCalculator::requestHours(['startDate' => '2026-06-01', 'endDate' => '2026-06-05'], 0.0, 2026));
		self::assertSame(['hours' => 16.0, 'derivable' => true, 'basis' => 'contract-average', 'days' => []], LeaveHoursCalculator::requestHours(['hours' => 0, 'startDate' => '2026-12-30', 'endDate' => '2027-01-04'], 40.0, 2027));
	}//end testTheWholeRequestHoursAnswers()

	/**
	 * A full working week with no explicit hours derives from the contract.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-002
	 */
	public function testHoursAreDerivedFromWorkingDaysWhenAbsent(): void {
		// Monday 2026-03-02 to Friday 2026-03-06 is five working days at 8h.
		$resolved = LeaveHoursCalculator::requestHours(
			['startDate' => '2026-03-02', 'endDate' => '2026-03-06'],
			40.0,
			2026
		);

		$this->assertTrue($resolved['derivable']);
		$this->assertSame(40.0, $resolved['hours']);

	}//end testHoursAreDerivedFromWorkingDaysWhenAbsent()

	/**
	 * A weekend inside the range is not counted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-002
	 */
	public function testWeekendDaysAreNotCounted(): void {
		// Friday 2026-03-06 to Monday 2026-03-09 is two working days at 8h.
		$resolved = LeaveHoursCalculator::requestHours(
			['startDate' => '2026-03-06', 'endDate' => '2026-03-09'],
			40.0,
			2026
		);

		$this->assertSame(16.0, $resolved['hours']);

	}//end testWeekendDaysAreNotCounted()

	/**
	 * A part-time contract derives proportionally smaller days.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-002
	 */
	public function testAPartTimeContractDerivesShorterDays(): void {
		$resolved = LeaveHoursCalculator::requestHours(
			['startDate' => '2026-03-02', 'endDate' => '2026-03-06'],
			24.0,
			2026
		);

		$this->assertSame(24.0, $resolved['hours']);

	}//end testAPartTimeContractDerivesShorterDays()

	/**
	 * An explicit hours value wins over derivation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-002
	 */
	public function testAnExplicitHoursValueWinsOverDerivation(): void {
		$resolved = LeaveHoursCalculator::requestHours(
			['startDate' => '2026-03-02', 'endDate' => '2026-03-06', 'hours' => 4],
			40.0,
			2026
		);

		$this->assertSame(4.0, $resolved['hours']);

	}//end testAnExplicitHoursValueWinsOverDerivation()

	/**
	 * Without a contract snapshot the hours are not derivable.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-002
	 */
	public function testHoursAreNotDerivableWithoutAContractSnapshot(): void {
		$resolved = LeaveHoursCalculator::requestHours(
			['startDate' => '2026-03-02', 'endDate' => '2026-03-06'],
			null,
			2026
		);

		$this->assertFalse($resolved['derivable']);
		$this->assertSame(0.0, $resolved['hours']);

	}//end testHoursAreNotDerivableWithoutAContractSnapshot()

	/**
	 * An underivable request is named rather than silently counted as zero.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-002
	 */
	public function testAnUnderivableRequestIsNamed(): void {
		$projection = LeaveHoursCalculator::usedHoursFor(
			[
				[
					'id' => 'req-1',
					'employeeId' => 'emp-1',
					'leaveType' => 'holiday',
					'startDate' => '2026-03-02',
					'endDate' => '2026-03-06',
					'status' => 'approved',
				],
			],
			$this->balance()
		);

		$this->assertSame(0.0, $projection['usedHours']);
		$this->assertSame(['req-1'], $projection['underivable']);

	}//end testAnUnderivableRequestIsNamed()

	/**
	 * Only the balance's own approved requests touching its year count, a
	 * request without an id is named "unknown", and the total is rounded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
	 */
	public function testOnlyTheBalancesOwnApprovedRequestsCount(): void {
		$request = ['employeeId' => 'emp-1', 'leaveType' => 'holiday', 'status' => 'approved', 'startDate' => '2026-03-02', 'endDate' => '2026-03-02'];
		$projection = LeaveHoursCalculator::usedHoursFor(
			[
				['id' => 'r-1', 'hours' => 2.333] + $request,
				['id' => 'r-2', 'hours' => 1.111] + $request,
				['id' => 'r-other', 'hours' => 8, 'employeeId' => 'emp-2'] + $request,
				['id' => 'r-type', 'hours' => 8, 'leaveType' => 'unpaid'] + $request,
				['id' => 'r-draft', 'hours' => 8, 'status' => 'submitted'] + $request,
				['id' => 'r-2025', 'hours' => 8, 'startDate' => '2025-03-02', 'endDate' => '2025-03-02'] + $request,
				['hours' => 0, 'startDate' => '2026-03-02', 'endDate' => '2026-03-03'] + $request,
			],
			$this->balance()
		);

		$this->assertSame(['usedHours' => 3.44, 'underivable' => ['unknown']], $projection);

	}//end testOnlyTheBalancesOwnApprovedRequestsCount()

	/**
	 * Withdrawing approved leave gives its hours back: the same request counts
	 * while approved and contributes nothing once its status is withdrawn.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#scenario-withdraw-approved-future-leave
	 */
	public function testWithdrawnApprovedLeaveReturnsItsHours(): void {
		$request = ['id' => 'r-1', 'employeeId' => 'emp-1', 'leaveType' => 'holiday', 'hours' => 16, 'startDate' => '2026-03-02', 'endDate' => '2026-03-03'];

		$approved = LeaveHoursCalculator::usedHoursFor([['status' => 'approved'] + $request], $this->balance());
		$withdrawn = LeaveHoursCalculator::usedHoursFor([['status' => 'withdrawn'] + $request], $this->balance());

		$this->assertSame(16.0, $approved['usedHours']);
		$this->assertSame(['usedHours' => 0.0, 'underivable' => []], $withdrawn);

	}//end testWithdrawnApprovedLeaveReturnsItsHours()

	/**
	 * A request without a start date never counts; one without an end date counts in its start year only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
	 */
	public function testARequestCountsByItsStartYearWhenItHasNoEnd(): void {
		$request = ['employeeId' => 'emp-1', 'leaveType' => 'holiday', 'status' => 'approved', 'hours' => 4];
		$projection = LeaveHoursCalculator::usedHoursFor(
			[
				['id' => 'r-undated', 'endDate' => '2026-03-02'] + $request,
				['id' => 'r-open', 'startDate' => '2026-03-02'] + $request,
				['id' => 'r-open-2025', 'startDate' => '2025-12-30'] + $request,
			],
			$this->balance()
		);

		$this->assertSame(['usedHours' => 4.0, 'underivable' => []], $projection);
	}//end testARequestCountsByItsStartYearWhenItHasNoEnd()

	/**
	 * A derived request spanning New Year splits across both years.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-002
	 */
	public function testADerivedRequestSpanningNewYearSplits(): void {
		// 2026-12-28 (Mon) to 2027-01-01 (Fri): four working days in 2026
		// (Mon to Thu) and one in 2027 (Fri).
		$range = ['startDate' => '2026-12-28', 'endDate' => '2027-01-01'];

		$this->assertSame(32.0, LeaveHoursCalculator::requestHours($range, 40.0, 2026)['hours']);
		$this->assertSame(8.0, LeaveHoursCalculator::requestHours($range, 40.0, 2027)['hours']);

	}//end testADerivedRequestSpanningNewYearSplits()

	/**
	 * Working-day counting handles an inverted and a single-day range.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-002
	 */
	public function testWorkingDayCountingEdgeCases(): void {
		// A single working day.
		$this->assertSame(1, LeaveHoursCalculator::workingDaysBetween('2026-03-02', '2026-03-02'));
		// A single weekend day.
		$this->assertSame(0, LeaveHoursCalculator::workingDaysBetween('2026-03-07', '2026-03-07'));
		// End before start.
		$this->assertSame(0, LeaveHoursCalculator::workingDaysBetween('2026-03-06', '2026-03-02'));
		// Unparseable input.
		$this->assertSame(0, LeaveHoursCalculator::workingDaysBetween('', ''));

	}//end testWorkingDayCountingEdgeCases()


	/**
	 * The fields last written onto one balance.
	 *
	 * @param object $fake The fake ObjectService.
	 * @param string $id The balance id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function writtenBalance(object $fake, string $id): ?array {
		$found = null;
		foreach ($fake->saved as $write) {
			if ($write['schema'] === 'LeaveBalance' && (string)($write['object']['id'] ?? '') === $id) {
				$found = $write['object'];
			}
		}

		return $found;
	}//end writtenBalance()

	/**
	 * February leave draws last year's statutory hours first (REQ-LEX-001).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-expiry-and-carry-over/spec.md#Requirement:-Leave-taken-SHALL-draw-from-the-hours-that-lapse-first-(REQ-LEX-001)
	 */
	public function testLastYearsHoursGoFirst(): void {
		$old = ['id' => 'req-old', 'employeeId' => 'emp-1', 'leaveType' => 'holiday', 'startDate' => '2025-06-02', 'endDate' => '2025-06-20', 'hours' => 144, 'status' => 'approved'];
		$february = ['id' => 'req-feb', 'employeeId' => 'emp-1', 'leaveType' => 'holiday', 'startDate' => '2026-02-09', 'endDate' => '2026-02-11', 'hours' => 24, 'status' => 'approved'];
		$rows = $this->fixture([$old, $february]);
		$rows['LeaveBalance'][] = array_merge($rows['LeaveBalance'][0], ['id' => 'bal-2025', 'year' => 2025, 'usedHours' => 144.0]);

		[$service, $fake] = $this->service($rows);
		$service->projectForRequest($february, '2026-03-10');

		$this->assertSame(160.0, $this->writtenBalance($fake, 'bal-2025')['usedStatutoryHours'] ?? null);
		$this->assertSame(8.0, $this->writtenBalance($fake, 'bal-1')['usedStatutoryHours'] ?? null);
		$this->assertSame(8.0, $this->writtenBalance($fake, 'bal-1')['usedHours'] ?? null);
	}//end testLastYearsHoursGoFirst()

	/**
	 * On 2 July the hours left of last year lapse, and a waiver keeps them (REQ-LEX-003).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-expiry-and-carry-over/spec.md#Requirement:-Statutory-hours-SHALL-lapse-on-their-expiry-date-unless-HR-waives-it-(REQ-LEX-003)
	 */
	public function testTheDailyRunLapsesLastYearsHoursUnlessWaived(): void {
		$rows = [
			'LeaveBalance' => [
				['id' => 'bal-a', 'employeeId' => 'emp-1', 'leaveType' => 'holiday', 'year' => 2025, 'entitledHours' => 8.0, 'bovenwettelijkHours' => 0.0, 'usedHours' => 0.0, 'expiryDate' => '2026-07-01'],
				['id' => 'bal-b', 'employeeId' => 'emp-2', 'leaveType' => 'holiday', 'year' => 2025, 'entitledHours' => 8.0, 'bovenwettelijkHours' => 0.0, 'usedHours' => 0.0, 'expiryDate' => '2026-07-01', 'expiryWaived' => true, 'expiryWaivedReason' => 'long-term sickness'],
			],
			'LeaveRequest' => [],
		];

		[$service, $fake] = $this->service($rows);
		$service->recomputeAll('2026-07-02');

		$this->assertSame(8.0, $this->writtenBalance($fake, 'bal-a')['expiredHours'] ?? null);
		$this->assertSame(0.0, $this->writtenBalance($fake, 'bal-b')['expiredHours'] ?? null);
	}//end testTheDailyRunLapsesLastYearsHoursUnlessWaived()

	/**
	 * The daily run leaves a balance alone that names no leave type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-expiry-and-carry-over/spec.md#Requirement:-Statutory-hours-SHALL-lapse-on-their-expiry-date-unless-HR-waives-it-(REQ-LEX-003)
	 */
	public function testTheDailyRunSkipsABalanceWithoutALeaveType(): void {
		$rows = [
			'LeaveBalance' => [
				['id' => 'bal-typeless', 'employeeId' => 'emp-1', 'year' => 2025, 'entitledHours' => 8.0, 'bovenwettelijkHours' => 0.0, 'usedHours' => 0.0, 'expiryDate' => '2026-07-01'],
				['id' => 'bal-ok', 'employeeId' => 'emp-1', 'leaveType' => 'holiday', 'year' => 2025, 'entitledHours' => 8.0, 'bovenwettelijkHours' => 0.0, 'usedHours' => 0.0, 'expiryDate' => '2026-07-01'],
			],
			'LeaveRequest' => [],
		];

		[$service, $fake] = $this->service($rows);
		$written = $service->recomputeAll('2026-07-02');

		$this->assertSame(1, $written);
		$this->assertSame(8.0, $this->writtenBalance($fake, 'bal-ok')['expiredHours'] ?? null);
		$this->assertNull($this->writtenBalance($fake, 'bal-typeless')['expiredHours'] ?? null);
	}//end testTheDailyRunSkipsABalanceWithoutALeaveType()

	/**
	 * The daily run reads the working calendar once for every balance, costs
	 * each request from the person's pattern, and logs an unread calendar once.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-hours-from-pattern/spec.md#REQ-LHP-001
	 */
	public function testTheCalendarIsReadOncePerProjection(): void {
		$pattern = ['employeeId' => 'emp-1', 'validFrom' => '2026-01-01', 'hoursMonday' => 8, 'hoursTuesday' => 8, 'hoursWednesday' => 8, 'hoursThursday' => 0, 'hoursFriday' => 0];
		$rows = [
			'LeaveBalance' => [
				['id' => 'bal-1', 'employeeId' => 'emp-1', 'leaveType' => 'holiday', 'year' => 2026, 'entitledHours' => 96.0, 'bovenwettelijkHours' => 0.0, 'usedHours' => 0.0, 'contractHoursPerWeek' => 24.0],
				['id' => 'bal-2', 'employeeId' => 'emp-2', 'leaveType' => 'holiday', 'year' => 2026, 'entitledHours' => 160.0, 'bovenwettelijkHours' => 0.0, 'usedHours' => 0.0, 'contractHoursPerWeek' => 40.0],
			],
			'LeaveRequest' => [
				['id' => 'req-1', 'employeeId' => 'emp-1', 'leaveType' => 'holiday', 'startDate' => '2026-03-02', 'endDate' => '2026-03-03', 'status' => 'approved'],
				['id' => 'req-2', 'employeeId' => 'emp-2', 'leaveType' => 'holiday', 'startDate' => '2026-03-02', 'endDate' => '2026-03-03', 'status' => 'approved'],
			],
			'WorkingPattern' => [$pattern],
			'NonWorkingTime' => [],
		];
		$fake = $this->fakeObjectService($rows);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($fake);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$calendar = $this->createMock(WorkingCalendarReader::class);
		$calendar->expects($this->once())->method('nonWorkingDates')->willReturn(['dates' => null, 'resolved' => false, 'reason' => 'no-working-calendar-service']);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('notice')->with($this->stringContains('no-working-calendar-service'));

		$service = new LeaveBalanceProjectionService($container, $settings, $logger, new LeaveTypeResolver(), $calendar);
		$service->recomputeAll('2026-09-30');

		$this->assertSame(16.0, $this->writtenBalance($fake, 'bal-1')['usedHours'] ?? null, 'Monday and Tuesday of a Monday to Wednesday pattern.');
		$this->assertSame(16.0, $this->writtenBalance($fake, 'bal-2')['usedHours'] ?? null, 'No pattern: two days of the 40-hour contract average.');
	}//end testTheCalendarIsReadOncePerProjection()

	/**
	 * The 2026 holiday balance of emp-1, without a contract hours snapshot.
	 *
	 * @return LeaveUsedHoursScope
	 */
	private function balance(): LeaveUsedHoursScope {
		$balance = new LeaveUsedHoursScope();
		$balance->employeeId = 'emp-1';
		$balance->year = 2026;
		$balance->leaveType = 'holiday';

		return $balance;
	}//end balance()
}
