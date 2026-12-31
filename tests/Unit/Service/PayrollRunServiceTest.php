<?php

/**
 * Unit tests for PayrollRunService.
 *
 * Pins the payroll-core-engine service contract (design.md D4/D5): the
 * probe-before-create idempotency per (period, administrationId), the
 * draft-only recalculation guard (approved runs refuse and change nothing),
 * the (payrollRunId, employeeId)-keyed upsert + orphan cleanup that never
 * touches hand-entered payslips, per-employee skip reasons (no contract /
 * no monthly salary / anoniementarief preconditions / non-NL), payslip
 * stamping (payrollRunId, userId, arbeidskorting, zvwMode) and the
 * cents-exact totals roll-up + engineVersion/calculatedAt stamps. Drives the
 * service through a fake ObjectService double (a fake collaborator, not a
 * fake of the service logic under test) since the real OpenRegister
 * ObjectService is a sibling-app dependency not available in this standalone
 * suite; the anchor-case euro amounts asserted here are the design.md D2
 * hand-computed figures.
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
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-003
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-004
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-005
 * @spec openspec/specs/fleet-bijtelling/spec.md#REQ-FLEET-003
 * @spec openspec/specs/dga-payroll-mode/spec.md#REQ-DGA-001
 * @spec openspec/specs/dga-payroll-mode/spec.md#REQ-DGA-002
 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Payroll\SickPayCalculator;
use OCA\Humaniq\Service\AwfReviewService;
use OCA\Humaniq\Service\CaoComponentCalculator;
use OCA\Humaniq\Service\CaoComponentPayService;
use OCA\Humaniq\Service\CostAllocationService;
use OCA\Humaniq\Service\EmployerPremiumSettings;
use OCA\Humaniq\Service\EmploymentTermsResolver;
use OCA\Humaniq\Service\HoursPayService;
use OCA\Humaniq\Service\WorkingCalendarReader;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\PayrollBookkeepingSettings;
use OCA\Humaniq\Service\PayrollExpenseFoldService;
use OCA\Humaniq\Service\PayrollGLPostService;
use OCA\Humaniq\Service\PayrollRetentionGuardService;
use OCA\Humaniq\Service\StatutoryFloorHold;
use OCA\Humaniq\Service\PayrollRunCheckService;
use OCA\Humaniq\Service\PayrollRunService;
use OCA\Humaniq\Service\FinalLeavePayoutService;
use OCA\Humaniq\Service\PayslipLineageService;
use OCA\Humaniq\Service\ReservationPayoutRunService;
use OCA\Humaniq\Service\SettingsService;
use OCP\AppFramework\Services\IAppConfig;
use PHPUnit\Framework\TestCase;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Tests\Support\LegacyObjectArgs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for PayrollRunService.
 *
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-003
 * @spec openspec/specs/dga-payroll-mode/spec.md#REQ-DGA-001
 */
class PayrollRunServiceTest extends TestCase {

	/**
	 * Build a fake ObjectService double: `findAll()` returns the seeded rows
	 * for the current schema, `saveObject()` records every write (assigning a
	 * generated id when no uuid is given) and reflects it back into the
	 * seeded rows, `deleteObject()` records + removes the row.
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
			 * @var int
			 */
			private int $nextId = 1;

			/**
			 * Every saveObject() call, as `['schema' => ..., 'object' => ...]`.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * Every deleteObject() uuid, in delete order.
			 *
			 * @var array<int, string>
			 */
			public array $deleted = [];

			/**
			 * Every find() call: the one ObjectService read that leaves a `read` audit entry.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $found = [];

			/**
			 * Schemas whose saveObject() throws, to drive the save-failure paths.
			 *
			 * @var array<int, string>
			 */
			public array $failOn = [];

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
				if (in_array($targetSchema, $this->failOn, true) === true) {
					throw new \RuntimeException('register unavailable');
				}

				$id = ($uuid ?? ('generated-' . $targetSchema . '-' . $this->nextId++));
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

			/**
			 * @param string $uuid The object id to delete.
			 * @param string|null $register Register slug (unused by the fake).
			 * @param string|null $schema Schema name.
			 * @param bool $_rbac Unused by the fake.
			 * @param bool $_multitenancy Unused by the fake.
			 *
			 * @return bool
			 */
			/**
			 * A single-object read, recorded; it answers nothing.
			 *
			 * @param mixed ...$args The call's arguments.
			 *
			 * @return null
			 */
			public function find(mixed ...$args): mixed {
				$args = LegacyObjectArgs::flatten(args: $args);
				$this->found[] = $args;
				return null;
			}//end find()

			public function deleteObject(
				ObjectDeletion $deletion,
				bool $_rbac = true,
				bool $_multitenancy = true,
				bool $_retentionSweep = false
			): bool {
				$uuid = $deletion->uuid;
				$register = $deletion->target->register;
				$schema = $deletion->target->schema;
				$this->deleted[] = $uuid;

				$targetSchema = ($schema ?? $this->schema);
				$rows = ($this->rowsBySchema[$targetSchema] ?? []);
				foreach ($rows as $i => $row) {
					if ((string)($row['id'] ?? '') === $uuid) {
						unset($rows[$i]);
						break;
					}
				}

				$this->rowsBySchema[$targetSchema] = array_values($rows);

				return true;
			}//end deleteObject()

		};

	}//end fakeObjectService()

	/**
	 * Build a fully-wired PayrollRunService plus its fake ObjectService
	 * double (for assertions on what was saved/deleted).
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
	 * @param PayrollRetentionGuardService|null $retentionGuard A mocked retention guard, or null for a permissive default (hrmq#99 -- `savePayslip()` places the AWR floor hold on every seal; most tests here are not exercising that behaviour, so a plain mock with no expectations is the default).
	 * @param HoursPayService|null $hoursPay The hours-and-overtime fold, or null for a run without it.
	 * @param PayrollExpenseFoldService|null $expenses The claims-and-allowances fold, or null for a run without it.
	 * @param PayrollRunCheckService|null $runCheck The run check, or null for a run without it.
	 * @param CaoComponentPayService|null $caoComponents The CAO components fold, or null for a run without it.
	 * @param CostAllocationService|null $costAllocation The cost allocation, or null for a run without it.
	 * @param AwfReviewService|null $awfReview The Awf review, or null for a run without it.
	 * @param ReservationPayoutRunService|null $reservations The reserve payouts, or null for a run without them.
	 * @param bool $withLineage Whether the run writes payslip lines (payroll-mutation-lineage).
	 * @param bool $withLeavePayout Whether the run pays a leaver's open leave balance (REQ-OFC-005).
	 * @param WorkingCalendarReader|null $calendar The working calendar, or null for a run without it.
	 *
	 * @return array{0: PayrollRunService, 1: object, 2: PayrollRetentionGuardService&\PHPUnit\Framework\MockObject\MockObject}
	 */
	private function service(array $rowsBySchema = [], ?PayrollRetentionGuardService $retentionGuard = null, ?HoursPayService $hoursPay = null, ?PayrollExpenseFoldService $expenses = null, ?PayrollRunCheckService $runCheck = null, ?CaoComponentPayService $caoComponents = null, ?CostAllocationService $costAllocation = null, ?AwfReviewService $awfReview = null, ?ReservationPayoutRunService $reservations = null, bool $withLineage = false, bool $withLeavePayout = false, ?WorkingCalendarReader $calendar = null): array {
		$fake = $this->fakeObjectService($rowsBySchema);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($fake);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		// objectService() now establishes availability first (ADR-083). A bare
		// createMock() answers a bool method with false, so without this the
		// guard trips and the test fails on a missing app, not on its subject.
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		$logger = $this->createMock(LoggerInterface::class);

		if ($retentionGuard === null) {
			$retentionGuard = $this->createMock(PayrollRetentionGuardService::class);
		}

		$lineage = null;
		if ($withLineage === true) {
			// payroll-mutation-lineage: the lines go through the same fake
			// register; the audit trail answers with no rows.
			$audit = new class {
				/**
				 * @param string $uuid The object.
				 *
				 * @return array<int, mixed>
				 */
				public function getLogs(string $uuid): array {
					return [];
				}//end getLogs()
			};
			$lineageContainer = $this->createMock(ContainerInterface::class);
			$lineageContainer->method('get')->willReturnCallback(
				static fn (string $id): object => ($id === 'OCA\OpenRegister\Service\ObjectService' ? $fake : $audit)
			);
			$lineage = new PayslipLineageService($lineageContainer, $settings, $logger);
		}

		$leavePayout = null;
		if ($withLeavePayout === true) {
			$leavePayout = new FinalLeavePayoutService($container, $settings, $logger);
		}

		return [
			new PayrollRunService($container, $settings, new EmployerPremiumSettings($this->createMock(IAppConfig::class)), new PayrollCalculator(), new SickPayCalculator(), $retentionGuard, $logger, hoursPay: $hoursPay, calendar: $calendar, expenses: $expenses, runCheck: $runCheck, caoComponents: $caoComponents, costAllocation: $costAllocation, awfReview: $awfReview, reservations: $reservations, lineage: $lineage, leavePayout: $leavePayout),
			$fake,
			$retentionGuard,
		];

	}//end service()

	/**
	 * payroll-mutation-lineage REQ-PML-001 "Two corrections are two lines":
	 * two applied corrections settling in the period keep their summed retro
	 * figure on the payslip and get one line each, naming the correction.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-payroll-mutation-lineage/tasks.md#task-2.1
	 */
	public function testTwoCorrectionsAreOneTotalAndTwoLines(): void {
		$adjustment = ['employeeId' => 'emp-1', 'originalPeriod' => '2026-01', 'status' => 'applied', 'settlementPeriod' => '2026-02', 'deltaLoonheffing' => 0.00];
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'PayrollAdjustment' => [
					array_merge($adjustment, ['id' => 'adj-100', 'correctionRef' => 'c1', 'deltaNet' => 100.00]),
					array_merge($adjustment, ['id' => 'adj-50', 'correctionRef' => 'c2', 'deltaNet' => 50.00]),
					array_merge($adjustment, ['id' => 'adj-draft', 'correctionRef' => 'c3', 'deltaNet' => 999.00, 'status' => 'draft']),
				],
			],
			withLineage: true
		);

		$this->assertSame('calculated', $service->runFor('2026-02')['status']);

		$payslip = $this->savedFor($fake, 'Payslip')[0];
		$this->assertSame(150.00, $payslip['retroAdjustment']);

		$lines = $this->savedFor($fake, 'PayslipLine');
		$retro = array_values(array_filter($lines, static fn (array $line): bool => $line['component'] === 'retroAdjustment'));
		$this->assertSame(['adj-100', 'adj-50'], array_column($retro, 'sourceId'));
		$this->assertSame([100.0, 50.0], array_column($retro, 'amount'));
		$this->assertSame(['correction', 'correction'], array_column($retro, 'sourceKind'));
		$this->assertSame($payslip['id'], $retro[0]['payslipId']);

		$salary = array_values(array_filter($lines, static fn (array $line): bool => $line['component'] === 'salary'));
		$this->assertCount(1, $salary);
		$this->assertSame(3800.0, $salary[0]['amount']);
		$this->assertSame('Employee', $salary[0]['sourceSchema']);
		$this->assertSame('emp-1', $salary[0]['sourceId']);

	}//end testTwoCorrectionsAreOneTotalAndTwoLines()

	/**
	 * payroll-mutation-lineage REQ-PML-001 "Recalculation replaces lines": a
	 * draft whose payslip had a bijtelling line, recalculated after the car
	 * assignment ended, keeps only its current lines.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-payroll-mutation-lineage/tasks.md#task-2.3
	 */
	public function testARecalculatedDraftKeepsOnlyItsCurrentLines(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'Asset' => [$this->vehicleAsset()],
				'AssetAssignment' => [$this->vehicleAssignment()],
			],
			withLineage: true
		);

		$service->runFor('2026-02');
		$this->assertSame(['salary', 'bijtelling'], array_column($fake->rowsBySchema['PayslipLine'], 'component'));
		$this->assertSame('ca-1', $fake->rowsBySchema['PayslipLine'][1]['sourceId']);
		$this->assertSame(500.0, $fake->rowsBySchema['PayslipLine'][1]['amount']);

		$fake->rowsBySchema['AssetAssignment'] = [$this->vehicleAssignment(['returnedOn' => '2026-01-15'])];
		$this->assertSame('calculated', $service->runFor('2026-02', null, true)['status']);

		$this->assertSame(['salary'], array_column($fake->rowsBySchema['PayslipLine'], 'component'));
		$this->assertCount(2, array_filter($fake->deleted, static fn (string $id): bool => str_contains($id, 'PayslipLine')));

	}//end testARecalculatedDraftKeepsOnlyItsCurrentLines()

	/**
	 * The anchor-case Employee fixture (design.md D2: €3.800, wit, korting,
	 * below AOW), overridable per test.
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function employee(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'emp-1',
				'employeeNumber' => 'EMP-NL-0001',
				'firstName' => 'Sanne',
				'lastName' => 'de Vries',
				'dateOfBirth' => '1990-04-12',
				'startDate' => '2022-01-01',
				'endDate' => null,
				'grossMonthlySalary' => 3800.00,
				'taxTableColor' => 'wit',
				'loonheffingskortingToegepast' => true,
				'bsn' => '123456782',
				'identityDocumentVerified' => true,
				'nextcloudUserId' => 'sanne',
			],
			$overrides
		);

	}//end employee()

	/**
	 * The covering-contract fixture for the anchor employee.
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function contract(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'ct-1',
				'employeeId' => 'emp-1',
				'type' => 'permanent',
				'writtenContract' => true,
				'startDate' => '2022-01-01',
				'endDate' => null,
				'hoursPerWeek' => 36.0,
				'awfTariff' => 'low',
			],
			$overrides
		);

	}//end contract()

	/**
	 * A calculation reads its rows as lists, never one object at a time, so the
	 * audit trail lists the people who opened a record and not the payroll job
	 * (record-history-on-every-detail-page REQ-RAH-001, design D5): only
	 * ObjectService::find() records a `read` entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/record-audit-history/spec.md#requirement-every-read-and-every-change-of-a-humaniq-record-shall-be-recorded-in-openregisters-audit-trail-req-rah-001
	 */
	public function testACalculationMakesNoSingleObjectReadsThatWouldBeAudited(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(), $this->employee(['id' => 'emp-2', 'employeeNumber' => 'EMP-NL-0002'])],
				'EmploymentContract' => [$this->contract(), $this->contract(['id' => 'ct-2', 'employeeId' => 'emp-2'])],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$result = $service->runFor('2026-02');
		$service->runFor('2026-02', recalculate: true);

		$this->assertCount(2, $result['computed']);
		$this->assertSame([], $fake->found);
	}//end testACalculationMakesNoSingleObjectReadsThatWouldBeAudited()

	/**
	 * payroll-engine-port-from-shillinq REQ-PPP-001 through the real run: a
	 * full-time participant earning 4,000.00 in a scheme with a franchise of
	 * 18,000 at 7.5% and 15% gets a base of 2,500.00, withholds 187.50 and
	 * records 375.00 as an employer charge; an employee without a
	 * participation in the same run keeps zero premiums.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-001
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-002
	 */
	public function testAParticipantsPayslipWithholdsThePensionPremium(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['grossMonthlySalary' => 4000.00]), $this->employee(['id' => 'emp-2', 'employeeNumber' => 'EMP-NL-0002', 'grossMonthlySalary' => 4000.00])],
				// Full time: the pension filing's 40-hour week, so the franchise is whole.
				'EmploymentContract' => [$this->contract(['hoursPerWeek' => 40.0]), $this->contract(['id' => 'ct-2', 'employeeId' => 'emp-2', 'hoursPerWeek' => 40.0])],
				'PayrollRun' => [],
				'Payslip' => [],
				'PensionParticipation' => [['id' => 'pp-1', 'employeeId' => 'emp-1', 'fund' => 'pfab', 'startDate' => '2026-01-01', 'participationFactor' => 1]],
				'PensionScheme' => [
					['id' => 'ps-1', 'administrationId' => 'ADM-001', 'fund' => 'pfab', 'franchise' => 18000, 'maxPensionableSalary' => 137800, 'employeePercentage' => 7.5, 'employerPercentage' => 15, 'validFrom' => '2026-01-01'],
					['id' => 'ps-9', 'administrationId' => 'ADM-009', 'fund' => 'pfab', 'franchise' => 0, 'maxPensionableSalary' => 137800, 'employeePercentage' => 50, 'employerPercentage' => 50, 'validFrom' => '2026-01-01'],
				],
			]
		);

		$service->runFor('2026-04');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(2, $payslips);
		[$participant, $other] = $payslips;
		$this->assertSame(2500.00, $participant['pensionBase']);
		$this->assertSame(187.50, $participant['pensionContribution']);
		$this->assertSame(375.00, $participant['pensionEmployer']);
		$this->assertSame(3087.00, $participant['nettoPay']);
		$this->assertSame(250000, $participant['engineInputSnapshot']['pensionBaseCents']);
		$this->assertSame(0.0, $other['pensionContribution']);
		$this->assertArrayNotHasKey('pensionEmployer', $other);
		$this->assertSame(3181.33, $other['nettoPay']);
		$this->assertArrayNotHasKey('pensionBaseCents', $other['engineInputSnapshot']);
	}//end testAParticipantsPayslipWithholdsThePensionPremium()

	/**
	 * REQ-PPR-001 "A starter on the 16th of a 30-day month": factor 0.5,
	 * gross 1,500.00, and the dates on the payslip.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-partial-period/spec.md#REQ-PPR-001
	 */
	public function testAStarterIsPaidTheCalendarDayShare(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['startDate' => '2026-06-16', 'grossMonthlySalary' => 3000.00])],
				'EmploymentContract' => [$this->contract(['startDate' => '2026-06-16'])],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$service->runFor('2026-06');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$this->assertSame(1500.00, $payslips[0]['grossPay']);
		$this->assertSame(0.5, $payslips[0]['periodFactor']);
		$this->assertSame('2026-06-16', $payslips[0]['periodFactorFrom']);
		$this->assertSame('2026-06-30', $payslips[0]['periodFactorUntil']);
	}//end testAStarterIsPaidTheCalendarDayShare()

	/**
	 * REQ-PPR-001: a leaver on 10 March is paid 10 of 31 days of the salary.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-partial-period/spec.md#REQ-PPR-001
	 */
	public function testALeaverIsPaidUpToTheLastDay(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['endDate' => '2026-03-10', 'grossMonthlySalary' => 3100.00])],
				'EmploymentContract' => [$this->contract(['endDate' => '2026-03-10'])],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$service->runFor('2026-03');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$this->assertSame(1000.00, $payslips[0]['grossPay']);
		$this->assertSame(0.3226, $payslips[0]['periodFactor']);
		$this->assertSame('2026-03-01', $payslips[0]['periodFactorFrom']);
		$this->assertSame('2026-03-10', $payslips[0]['periodFactorUntil']);
	}//end testALeaverIsPaidUpToTheLastDay()

	/**
	 * REQ-PPR-001 "A full month is unchanged": no factor on the payslip and
	 * the anchor gross.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-partial-period/spec.md#REQ-PPR-001
	 */
	public function testAFullMonthCarriesNoPeriodFactor(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$service->runFor('2026-05');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertSame(3800.00, $payslips[0]['grossPay']);
		$this->assertArrayNotHasKey('periodFactor', $payslips[0]);
	}//end testAFullMonthCarriesNoPeriodFactor()

	/**
	 * @return void
	 */
	public function testCreatesDraftRunAndAnchorPayslip(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('calculated', $result['status']);
		$this->assertCount(1, $result['computed']);
		$this->assertSame([], $result['skipped']);

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$payslip = $payslips[0];

		$this->assertSame((string)$result['runId'], (string)$payslip['payrollRunId']);
		$this->assertSame('sanne', $payslip['userId']);
		$this->assertSame('emp-1', $payslip['employeeId']);
		$this->assertSame('2026-02', $payslip['period']);
		$this->assertSame('NL', $payslip['jurisdiction']);
		$this->assertSame('werkgeversheffing', $payslip['zvwMode']);
		// The design.md D2 anchor figures, euro-denominated.
		$this->assertSame(3800.00, $payslip['grossPay']);
		$this->assertSame(718.83, $payslip['loonheffing']);
		$this->assertSame(473.75, $payslip['arbeidskorting']);
		$this->assertSame(231.80, $payslip['zvw']);
		$this->assertSame(419.14, $payslip['werknemersverzekeringen']);
		$this->assertSame(304.00, $payslip['vakantiegeldReserved']);
		$this->assertSame(3081.17, $payslip['nettoPay']);
		$this->assertFalse($payslip['anoniementariefApplied']);

		// The run: created draft once, then updated with totals + stamps.
		$runs = $this->savedFor($fake, 'PayrollRun');
		$this->assertCount(2, $runs);
		$this->assertSame('draft', $runs[0]['status']);
		$final = $runs[1];
		$this->assertSame('draft', $final['status']);
		$this->assertSame(3800.00, $final['totalGross']);
		$this->assertSame(718.83, $final['totalLoonheffing']);
		$this->assertSame(650.94, $final['totalEmployerCharges']);
		$this->assertSame(718.83, $final['totalWithholdings']);
		$this->assertSame(3081.17, $final['totalNet']);
		// jurisdiction-packs design.md D7: engineVersion stamps the jurisdiction
		// PACK that computed the run, `{packId}@{packVersion}`, rather than the
		// bare tables id. Strictly more information — it names the chain as well
		// as the parameter set. Every cents-exact total above is unchanged.
		$this->assertSame('nl-2026@1.3.0', $final['engineVersion']);
		$this->assertNotSame('', trim((string)$final['calculatedAt']));
		$this->assertArrayNotHasKey('glExpensePosted', $final);

	}//end testCreatesDraftRunAndAnchorPayslip()

	/**
	 * payroll-reservation-payouts: in May the holiday allowance is due and is
	 * taxed at the bundled special rate (the published 2026 witte tabel,
	 * 50.47% at an annual wage of 49,248 with loonheffingskorting); the
	 * regular wage tax is unchanged. The IKB accrues on the payslip and an
	 * exempt goal is paid on net. The held path for an unverified table is
	 * ReservationPayoutRunServiceTest's.
	 *
	 * @return void
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-engine-shall-tax-a-special-payment-at-the-special-rate-req-rsp-001
	 */
	public function testReservePayoutsArePaidAtTheSpecialRate(): void {
		$records = $this->createMock(HoursRegisterGateway::class);
		$records->method('loadAll')->willReturnCallback(static fn (string $schema): array => match ($schema) {
			'IkbSpendRequest' => [['id' => 'req-fee', 'employeeId' => 'emp-1', 'year' => 2026, 'goal' => 'goal', 'ikbGoalId' => 'goal-union', 'amount' => 120.0, 'status' => 'approved', 'settlementPeriod' => '2026-05']],
			'IkbGoal' => [['id' => 'goal-union', 'name' => 'Vakbond', 'taxTreatment' => 'exempt', 'wkrCategory' => 'gericht-vrijgesteld']],
			default => [],
		});
		$saved = [];
		$records->method('save')->willReturnCallback(static function (array $payload, string $schema) use (&$saved): object {
			$saved[] = $schema;
			return new \stdClass();
		});
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()], 'EmploymentContract' => [$this->contract(['ikbRate' => 10])], 'PayrollRun' => [], 'Payslip' => []],
			reservations: new ReservationPayoutRunService($records, new InternalWriteMarker())
		);

		$result = $service->runFor('2026-05');

		$this->assertArrayNotHasKey('heldPayouts', $result, 'a verified table holds nothing');
		$payslip = $this->savedFor($fake, 'Payslip')[0];
		$this->assertSame(304.00, $payslip['specialPayment']);
		$this->assertSame(49248.00, $payslip['annualWageReference']);
		$this->assertSame(50.47, $payslip['specialTaxRate']);
		$this->assertSame(153.43, $payslip['specialLoonheffing']);
		$this->assertSame(4104.00, $payslip['grossPay']);
		$this->assertSame(718.83, $payslip['loonheffing'], 'the regular chain never sees the special payment');
		$this->assertSame(380.00, $payslip['ikbAccrued']);
		$this->assertSame(120.00, $payslip['ikbUntaxedPayment']);
		$this->assertSame(round(3081.17 + 304.00 - 153.43 + 120.00, 2), $payslip['nettoPay']);
		$this->assertContains('ReservationPayout', $saved);
		$this->assertContains('WkrDeclaration', $saved);
	}//end testReservePayoutsArePaidAtTheSpecialRate()

	/**
	 * 30-procent-regeling (design.md D4/D5): a granted-ruling employee's
	 * payslip carries `thirtyPercentRulingExemption` €1.140,00 and a `nettoPay`
	 * of €3.548,83 -- HIGHER than the €3.081,17 the same €3.800,00 gross yields
	 * without the ruling, never lower. `grossPay` stays the full €3.800,00.
	 *
	 * @return void
	 */
	public function testGrantedRulingStampsExemptionAndRaisesNetto(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [
					$this->employee(
						[
							'thirtyPercentRulingGranted' => true,
							'thirtyPercentRulingRate' => 30.0,
						]
					),
				],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$result = $service->runFor('2026-02');
		$this->assertSame('calculated', $result['status']);

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$payslip = $payslips[0];

		$this->assertSame(1140.00, $payslip['thirtyPercentRulingExemption'], '30%-ruling: exemption must be €1.140,00 (min(3800, 21833.33) × 30%).');
		$this->assertSame(3800.00, $payslip['grossPay'], '30%-ruling: grossPay stays the full unreduced €3.800,00.');
		$this->assertSame(251.17, $payslip['loonheffing']);
		$this->assertSame(3548.83, $payslip['nettoPay']);
		$this->assertGreaterThan(3081.17, $payslip['nettoPay'], '30%-ruling: nettoPay must RISE relative to the same-gross non-ruling case, never fall.');

	}//end testGrantedRulingStampsExemptionAndRaisesNetto()

	/**
	 * 30-procent-regeling (design.md D5): a non-granted employee's payslip is
	 * byte-identical to the pre-change shape -- `thirtyPercentRulingExemption`
	 * is null and every engine component matches the base anchor exactly.
	 *
	 * @return void
	 */
	public function testNonGrantedRulingPayslipIsByteIdenticalWithNullExemption(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['thirtyPercentRulingGranted' => false])],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$result = $service->runFor('2026-02');
		$this->assertSame('calculated', $result['status']);

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$payslip = $payslips[0];

		$this->assertNull($payslip['thirtyPercentRulingExemption'], 'no ruling: exemption must be null, not €0,00.');
		$this->assertSame(3800.00, $payslip['grossPay']);
		$this->assertSame(718.83, $payslip['loonheffing']);
		$this->assertSame(3081.17, $payslip['nettoPay']);

	}//end testNonGrantedRulingPayslipIsByteIdenticalWithNullExemption()

	/**
	 * A ruling rate on an employee whose ruling is not granted changes
	 * nothing: the payslip is the plain anchor.
	 *
	 * @return void
	 */
	public function testARulingRateWithoutTheGrantLeavesNetPayUnchanged(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['thirtyPercentRulingRate' => 30.0])],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$this->assertSame('calculated', $service->runFor('2026-02')['status']);
		$payslip = $this->savedFor($fake, 'Payslip')[0];

		$this->assertNull($payslip['thirtyPercentRulingExemption']);
		$this->assertSame(718.83, $payslip['loonheffing']);
		$this->assertSame(3081.17, $payslip['nettoPay']);

	}//end testARulingRateWithoutTheGrantLeavesNetPayUnchanged()

	/**
	 * An employee without the loonheffingskorting election gets it applied,
	 * the same payslip as an explicit election.
	 *
	 * @return void
	 */
	public function testAnEmployeeWithoutTheKortingElectionGetsItApplied(): void {
		$employee = $this->employee();
		unset($employee['loonheffingskortingToegepast']);
		[$service, $fake] = $this->service(
			[
				'Employee' => [$employee],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$this->assertSame('calculated', $service->runFor('2026-02')['status']);
		$payslip = $this->savedFor($fake, 'Payslip')[0];

		$this->assertSame(718.83, $payslip['loonheffing']);
		$this->assertSame(3081.17, $payslip['nettoPay']);

	}//end testAnEmployeeWithoutTheKortingElectionGetsItApplied()

	/**
	 * hrmq#99 regression fix: `savePayslip()` places the AWR art. 52 lid 4
	 * statutory-retention legal hold on every sealed Payslip -- a plain NL
	 * Payslip has neither a populated `retainedUntil` nor an OpenRegister-
	 * computed `archiefactiedatum`, so without this call it was left fully
	 * erasable by the guarded DSAR erase (`PayrollRetentionGuardService`'s
	 * class docblock REGRESSION note).
	 *
	 * @return void
	 */
	public function testSavePayslipPlacesTheAwrStatutoryFloorHoldOnEverySeal(): void {
		$retentionGuard = $this->createMock(PayrollRetentionGuardService::class);
		$retentionGuard->expects($this->once())
			->method('placeStatutoryFloorHold')
			->with(
				$this->anything(),
				new StatutoryFloorHold(
					schema: 'Payslip',
					periodField: 'period',
					years: PayrollRetentionGuardService::AWR_RETENTION_YEARS,
					lawReference: PayrollRetentionGuardService::AWR_LAW_REFERENCE
				)
			)
			->willReturn(['held' => true, 'ceiling' => '2033-12-31']);

		[$service] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
			],
			retentionGuard: $retentionGuard
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('calculated', $result['status']);

	}//end testSavePayslipPlacesTheAwrStatutoryFloorHoldOnEverySeal()

	/**
	 * audit-trail-payroll REQ-AUDP-001 (fixing hrmq#98): every engine-
	 * produced payslip carries a decodable `engineInputSnapshot` naming the
	 * exact resolved `CalculationInput` fed to the engine for it -- so it
	 * stays reproducible after the underlying Employee/EmploymentContract is
	 * edited later. `engineVersion`/`calculatedAt` are stamped in the SAME
	 * write; the snapshot is the missing third leg of that traceability.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-001
	 */
	public function testGeneratedPayslipCarriesADecodableEngineInputSnapshotMatchingResolvedInputs(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$service->runFor('2026-02');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$payslip = $payslips[0];

		$this->assertArrayHasKey('engineInputSnapshot', $payslip);
		$decoded = $payslip['engineInputSnapshot'];
		// Stored as a structured object (not a JSON string): OpenRegister's
		// MagicMapper json_decodes any string column on read, so a string field
		// would read back as an array and fail its own `type: string` on the
		// next validated save (hrmq#98 follow-up).
		$this->assertIsArray($decoded);
		$this->assertNotSame([], $decoded);

		// Matches the employee/contract inputs that were actually resolved.
		$this->assertSame(380000, $decoded['grossMonthlySalaryCents']);
		$this->assertSame('wit', $decoded['taxTableColor']);
		$this->assertTrue($decoded['loonheffingskortingToegepast']);
		$this->assertSame('1990-04-12', $decoded['dateOfBirth']);
		$this->assertSame('2026-02', $decoded['period']);
		$this->assertSame('low', $decoded['awfTariff']);
		$this->assertSame('laag', $decoded['aofTariff']);
		$this->assertTrue($decoded['verzekeringsplichtig']);
		$this->assertSame('NL', $decoded['jurisdiction']);

	}//end testGeneratedPayslipCarriesADecodableEngineInputSnapshotMatchingResolvedInputs()

	/**
	 * A later edit to the Employee's data must NOT retroactively change an
	 * already-stamped `engineInputSnapshot` -- the whole point of the
	 * snapshot (fixing hrmq#98). Recalculating a draft run with the CURRENT
	 * (edited) Employee data replaces the snapshot wholesale with the NEW
	 * resolved inputs (mirroring `engineVersion`/`calculatedAt` -- never
	 * edited in place, but a draft recalculation is an explicit, deliberate
	 * regeneration, not a silent retroactive rewrite); the guarantee this
	 * change closes is that a SEALED (non-draft) run's payslip is never
	 * touched again, which `humaniq:payroll:reproduce`'s use of the SEALED
	 * value proves.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-001
	 */
	public function testHandEnteredPayslipHasNoEngineInputSnapshot(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [
					[
						'id' => 'hand-entered-1',
						'payrollRunId' => null,
						'employeeId' => 'emp-1',
						'period' => '2025-01',
						'grossPay' => 3000.00,
						'nettoPay' => 2500.00,
					],
				],
			]
		);

		$service->runFor('2026-02');

		$handEntered = null;
		foreach ($fake->rowsBySchema['Payslip'] as $row) {
			if ((string)($row['id'] ?? '') === 'hand-entered-1') {
				$handEntered = $row;
			}
		}

		$this->assertNotNull($handEntered);
		$this->assertArrayNotHasKey('engineInputSnapshot', $handEntered);

	}//end testHandEnteredPayslipHasNoEngineInputSnapshot()

	/**
	 * @return void
	 */
	public function testSecondRunWithoutRecalculateIsAnIdempotentNoOp(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [
					['id' => 'run-1', 'period' => '2026-02', 'administrationId' => 'ADM-001', 'jurisdiction' => 'NL', 'status' => 'draft'],
				],
				'Payslip' => [],
			]
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('exists', $result['status']);
		$this->assertSame('run-1', $result['runId']);
		$this->assertSame([], $fake->saved, 'An idempotent no-op must write nothing.');
		$this->assertSame([], $fake->deleted);

	}//end testSecondRunWithoutRecalculateIsAnIdempotentNoOp()

	/**
	 * @return void
	 */
	public function testApprovedRunRefusesRecalculationAndChangesNothing(): void {
		$rows = [
			'Employee' => [$this->employee()],
			'EmploymentContract' => [$this->contract()],
			'PayrollRun' => [
				['id' => 'run-1', 'period' => '2026-02', 'administrationId' => 'ADM-001', 'jurisdiction' => 'NL', 'status' => 'approved', 'totalNet' => 3081.17],
			],
			'Payslip' => [],
		];

		[$service, $fake] = $this->service($rows);
		$viaPeriod = $service->runFor('2026-02', null, true);
		$this->assertSame('refused-not-draft', $viaPeriod['status']);
		$this->assertSame([], $fake->saved);
		$this->assertSame([], $fake->deleted);

		[$service2, $fake2] = $this->service($rows);
		$viaRunId = $service2->recalculateRun('run-1');
		$this->assertSame('refused-not-draft', $viaRunId['status']);
		$this->assertSame([], $fake2->saved);
		$this->assertSame([], $fake2->deleted);

	}//end testApprovedRunRefusesRecalculationAndChangesNothing()

	/**
	 * @return void
	 */
	public function testRecalculationUpsertsInPlaceAndDeletesOrphans(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [
					['id' => 'run-1', 'period' => '2026-02', 'administrationId' => 'ADM-001', 'jurisdiction' => 'NL', 'status' => 'draft'],
				],
				'Payslip' => [
					// The existing engine payslip for emp-1 (stale figures) — must be updated IN PLACE.
					['id' => 'ps-emp1', 'payrollRunId' => 'run-1', 'employeeId' => 'emp-1', 'period' => '2026-02', 'nettoPay' => 1.00],
					// An orphaned engine payslip of THIS run (its employee is gone) — must be deleted.
					['id' => 'ps-orphan', 'payrollRunId' => 'run-1', 'employeeId' => 'emp-gone', 'period' => '2026-02', 'nettoPay' => 2.00],
					// A hand-entered payslip (null payrollRunId) — must never be touched.
					['id' => 'ps-hand', 'payrollRunId' => null, 'employeeId' => 'emp-1', 'period' => '2026-02', 'nettoPay' => 3.00],
					// Another run's engine payslip — must never be touched.
					['id' => 'ps-other-run', 'payrollRunId' => 'run-2', 'employeeId' => 'emp-1', 'period' => '2026-01', 'nettoPay' => 4.00],
				],
			]
		);

		$result = $service->runFor('2026-02', 'ADM-001', true);

		$this->assertSame('calculated', $result['status']);

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$this->assertSame('ps-emp1', $payslips[0]['id'], 'The (payrollRunId, employeeId)-keyed payslip must be updated in place.');
		$this->assertSame(3081.17, $payslips[0]['nettoPay']);

		$this->assertSame(['ps-orphan'], $fake->deleted, 'Exactly the orphaned engine payslip of this run is deleted.');

	}//end testRecalculationUpsertsInPlaceAndDeletesOrphans()

	/**
	 * @return void
	 */
	public function testEmployeesAreSkippedWithPerEmployeeReasons(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [
					$this->employee(),
					$this->employee(['id' => 'emp-2', 'employeeNumber' => 'EMP-NL-0002', 'firstName' => 'Geen', 'lastName' => 'Salaris', 'grossMonthlySalary' => null]),
					$this->employee(['id' => 'emp-3', 'employeeNumber' => 'EMP-NL-0003', 'firstName' => 'Geen', 'lastName' => 'Contract']),
					$this->employee(['id' => 'emp-4', 'employeeNumber' => 'EMP-NL-0004', 'firstName' => 'Geen', 'lastName' => 'Bsn', 'bsn' => '']),
					$this->employee(['id' => 'emp-5', 'employeeNumber' => 'EMP-NL-0005', 'firstName' => 'Niet', 'lastName' => 'NL', 'taxTableColor' => null]),
					$this->employee(['id' => 'emp-6', 'employeeNumber' => 'EMP-NL-0006', 'firstName' => 'Al', 'lastName' => 'Weg', 'endDate' => '2025-12-31']),
				],
				'EmploymentContract' => [
					$this->contract(),
					$this->contract(['id' => 'ct-2', 'employeeId' => 'emp-2']),
					$this->contract(['id' => 'ct-4', 'employeeId' => 'emp-4']),
					$this->contract(['id' => 'ct-5', 'employeeId' => 'emp-5']),
				],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('calculated', $result['status']);
		$this->assertCount(1, $result['computed'], 'Only the fully-computable employee gets a payslip.');
		$this->assertCount(1, $this->savedFor($fake, 'Payslip'));

		$reasonsByEmployee = [];
		foreach ($result['skipped'] as $skip) {
			$reasonsByEmployee[(string)$skip['employee']] = (string)$skip['reason'];
		}

		$this->assertCount(4, $reasonsByEmployee, 'Every selected-but-uncomputable employee is reported; the inactive one is not selected at all.');
		$this->assertStringContainsString('no-monthly-salary', $reasonsByEmployee['Geen Salaris']);
		$this->assertStringContainsString('no-contract', $reasonsByEmployee['Geen Contract']);
		$this->assertStringContainsString('anoniementarief-precondition', $reasonsByEmployee['Geen Bsn']);
		$this->assertStringContainsString('non-nl', $reasonsByEmployee['Niet NL']);
		$this->assertArrayNotHasKey('Al Weg', $reasonsByEmployee);

	}//end testEmployeesAreSkippedWithPerEmployeeReasons()

	/**
	 * @return void
	 */
	public function testTotalsAreCentsExactSumsAcrossMultipleEmployees(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [
					$this->employee(),
					$this->employee(['id' => 'emp-2', 'employeeNumber' => 'EMP-NL-0002', 'firstName' => 'Piet', 'lastName' => 'Deeltijd', 'grossMonthlySalary' => 2280.00, 'nextcloudUserId' => 'piet']),
				],
				'EmploymentContract' => [
					$this->contract(),
					$this->contract(['id' => 'ct-2', 'employeeId' => 'emp-2', 'hoursPerWeek' => 21.6]),
				],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('calculated', $result['status']);
		$this->assertCount(2, $result['computed']);

		// Anchor (3800: lh 718.83, net 3081.17, charges 650.94) + part-time
		// fixture (2280: lh 110.33, net 2169.67, charges 390.57).
		$totals = $result['totals'];
		$this->assertSame(6080.00, $totals['totalGross']);
		$this->assertSame(829.16, $totals['totalLoonheffing']);
		$this->assertSame(1041.51, $totals['totalEmployerCharges']);
		$this->assertSame(829.16, $totals['totalWithholdings']);
		$this->assertSame(5250.84, $totals['totalNet']);

	}//end testTotalsAreCentsExactSumsAcrossMultipleEmployees()

	/**
	 * retro-adjustments REQ-RETRO-004: an APPLIED PayrollAdjustment whose
	 * settlementPeriod equals the draft run's period folds its deltaNet into
	 * that employee's payslip retroAdjustment + nettoPay -- and the sealed
	 * historical payslip it corrects is never written by run generation.
	 *
	 * @return void
	 */
	public function testAppliedAdjustmentFoldsIntoCurrentRunPayslip(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [
					// The SEALED original this adjustment corrects (a Jan run) --
					// run generation for Feb must never touch it.
					['id' => 'ps-sealed', 'payrollRunId' => 'run-jan-sealed', 'employeeId' => 'emp-1', 'period' => '2026-01', 'nettoPay' => 2880.00],
				],
				'PayrollAdjustment' => [
					['id' => 'adj-1', 'employeeId' => 'emp-1', 'originalPeriod' => '2026-01', 'originalPayslipId' => 'ps-sealed', 'correctionRef' => 't1', 'status' => 'applied', 'settlementPeriod' => '2026-02', 'settlementLine' => 'nabetaling', 'engineVersion' => 'nl-2026', 'deltaNet' => 201.17],
				],
			]
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('calculated', $result['status']);

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips, 'Only the new Feb payslip is written -- the sealed Jan payslip is untouched.');
		$payslip = $payslips[0];

		// Anchor net 3081.17 + applied delta 201.17 = 3282.34.
		$this->assertSame(201.17, $payslip['retroAdjustment'], 'The applied delta surfaces as a retroAdjustment component.');
		$this->assertSame(3282.34, $payslip['nettoPay'], 'nettoPay includes the retro delta.');

		// The sealed original (ps-sealed) is never saved or deleted.
		foreach ($fake->saved as $entry) {
			$this->assertNotSame('ps-sealed', (string)($entry['object']['id'] ?? ''), 'The sealed historical payslip is never written.');
		}
		$this->assertSame([], $fake->deleted);

		// The run total net reflects the folded delta.
		$this->assertSame(3282.34, $result['totals']['totalNet']);

	}//end testAppliedAdjustmentFoldsIntoCurrentRunPayslip()

	/**
	 * retro-adjustments REQ-RETRO-004: a DRAFT (unsettled) adjustment does not
	 * affect any run -- the payslip carries no retroAdjustment and nettoPay is
	 * the plain engine figure.
	 *
	 * @return void
	 */
	public function testDraftAdjustmentDoesNotAffectTheRun(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'PayrollAdjustment' => [
					['id' => 'adj-1', 'employeeId' => 'emp-1', 'originalPeriod' => '2026-01', 'correctionRef' => 't1', 'status' => 'draft', 'settlementPeriod' => '2026-02', 'deltaNet' => 201.17],
				],
			]
		);

		$result = $service->runFor('2026-02');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$this->assertNull($payslips[0]['retroAdjustment'], 'A draft adjustment adds no retroAdjustment component.');
		$this->assertSame(3081.17, $payslips[0]['nettoPay'], 'nettoPay is the plain engine figure.');

	}//end testDraftAdjustmentDoesNotAffectTheRun()

	/**
	 * The payslip the engine produces for the anchor employee at a given
	 * monthly salary, with nothing folded (humaniq#513 reference figures).
	 *
	 * @param float $grossMonthlySalary The monthly salary to compute.
	 *
	 * @return array<string, mixed> The saved payslip.
	 */
	private function plainPayslipAt(float $grossMonthlySalary): array {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['grossMonthlySalary' => $grossMonthlySalary])],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$service->runFor('2026-02');

		return $this->savedFor($fake, 'Payslip')[0];

	}//end plainPayslipAt()

	/**
	 * leave-buy-sell REQ-BUYSELL-005 (humaniq#513): a settled `sell`
	 * LeaveTransaction is taxable wage. It enters the engine's gross BEFORE
	 * the calculator runs, so loonheffing is withheld on it, instead of the
	 * full gross amount being added to nettoPay after tax. Selling EUR 200 on
	 * the EUR 3.800 anchor yields exactly the engine figures of a EUR 4.000
	 * salary.
	 *
	 * @return void
	 */
	public function testSettledSellLeaveTransactionIsTaxedAsGrossWageBeforeTheCalculator(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'LeaveTransaction' => [
					['id' => 'txn-1', 'employeeId' => 'emp-1', 'transactionType' => 'sell', 'status' => 'settled', 'settlementPeriod' => '2026-02', 'settledAmount' => 200.00],
				],
			]
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('calculated', $result['status']);

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$payslip = $payslips[0];

		$anchor = $this->plainPayslipAt(3800.00);
		$reference = $this->plainPayslipAt(4000.00);

		$this->assertSame(200.00, $payslip['leaveBuySell'], 'The settled sell still surfaces as a leaveBuySell component.');
		$this->assertSame(4000.00, $payslip['grossPay'], 'The sale is gross wage: grossPay includes it.');
		$this->assertSame(400000, $payslip['engineInputSnapshot']['grossMonthlySalaryCents'], 'The calculator received the sale as part of its gross input.');
		$this->assertGreaterThan($anchor['loonheffing'], $payslip['loonheffing'], 'Wage tax is withheld on the sale.');
		$this->assertSame($reference['loonheffing'], $payslip['loonheffing']);
		$this->assertSame($reference['nettoPay'], $payslip['nettoPay'], 'nettoPay is the engine net over salary plus sale, not the old net plus the gross sale.');
		$this->assertLessThan(($anchor['nettoPay'] + 200.00), $payslip['nettoPay'], 'The full gross sale is never added to net untaxed.');
		$this->assertSame($reference['nettoPay'], $result['totals']['totalNet']);
		$this->assertSame(4000.00, $result['totals']['totalGross'], 'The run total gross carries the sale.');

	}//end testSettledSellLeaveTransactionIsTaxedAsGrossWageBeforeTheCalculator()

	/**
	 * REQ-OFC-005 "A leaver with 16 open hours": the March run of an employee
	 * leaving on 31 March pays 16 open hours at 25 euros as one line inside
	 * the taxable gross, and marks the offboarding case paid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/offboarding-completion/spec.md#requirement-the-open-leave-balance-shall-be-paid-on-the-leavers-final-payslip-req-ofc-005
	 */
	public function testALeaverIsPaidTheOpenLeaveBalanceOnTheFinalPayslip(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['endDate' => '2026-03-31'])],
				'EmploymentContract' => [$this->contract(['endDate' => '2026-03-31', 'hourlyWage' => 25.00])],
				'PayrollRun' => [],
				'Payslip' => [],
				'LeaveBalance' => [['id' => 'lb-1', 'employeeId' => 'emp-1', 'year' => 2026, 'entitledHours' => 40, 'bovenwettelijkHours' => 0, 'usedHours' => 24]],
				'Offboarding' => [['id' => 'off-1', 'employeeId' => 'emp-1', 'status' => 'eindafrekening', 'verlofsaldoUitbetaald' => false]],
			],
			withLeavePayout: true
		);

		$result = $service->runFor('2026-03');

		$this->assertSame('calculated', $result['status']);
		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$this->assertSame(['hours' => 16.0, 'amount' => 400.0], $payslips[0]['leavePayout']);
		$this->assertSame(4200.00, $payslips[0]['grossPay'], 'The payout is wage: grossPay includes it.');
		$this->assertSame(420000, $payslips[0]['engineInputSnapshot']['grossMonthlySalaryCents'], 'The calculator taxes the payout.');

		$cases = $this->savedFor($fake, 'Offboarding');
		$this->assertCount(1, $cases);
		$this->assertTrue($cases[0]['verlofsaldoUitbetaald']);

	}//end testALeaverIsPaidTheOpenLeaveBalanceOnTheFinalPayslip()

	/**
	 * REQ-OFC-005 "A leaver with no open hours": no payout line, gross
	 * unchanged, and the offboarding case is not touched.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/offboarding-completion/spec.md#requirement-the-open-leave-balance-shall-be-paid-on-the-leavers-final-payslip-req-ofc-005
	 */
	public function testALeaverWithNoOpenHoursHasNoPayoutLine(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['endDate' => '2026-03-31'])],
				'EmploymentContract' => [$this->contract(['endDate' => '2026-03-31', 'hourlyWage' => 25.00])],
				'PayrollRun' => [],
				'Payslip' => [],
				'LeaveBalance' => [['id' => 'lb-1', 'employeeId' => 'emp-1', 'year' => 2026, 'entitledHours' => 40, 'usedHours' => 40]],
				'Offboarding' => [['id' => 'off-1', 'employeeId' => 'emp-1', 'verlofsaldoUitbetaald' => false]],
			],
			withLeavePayout: true
		);

		$service->runFor('2026-03');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$this->assertArrayNotHasKey('leavePayout', $payslips[0]);
		$this->assertSame(3800.00, $payslips[0]['grossPay']);
		$this->assertSame([], $this->savedFor($fake, 'Offboarding'));

	}//end testALeaverWithNoOpenHoursHasNoPayoutLine()

	/**
	 * leave-buy-sell REQ-BUYSELL-005 (humaniq#513): a settled `buy`
	 * LeaveTransaction reduces the taxable gross before the calculator runs.
	 * Buying EUR 150 on the EUR 3.800 anchor yields exactly the engine
	 * figures of a EUR 3.650 salary.
	 *
	 * @return void
	 */
	public function testSettledBuyLeaveTransactionReducesTheTaxableGrossBeforeTheCalculator(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'LeaveTransaction' => [
					['id' => 'txn-1', 'employeeId' => 'emp-1', 'transactionType' => 'buy', 'status' => 'settled', 'settlementPeriod' => '2026-02', 'settledAmount' => 150.00],
				],
			]
		);

		$result = $service->runFor('2026-02');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$payslip = $payslips[0];

		$reference = $this->plainPayslipAt(3650.00);

		$this->assertSame(-150.00, $payslip['leaveBuySell']);
		$this->assertSame(3650.00, $payslip['grossPay'], 'The purchase is taken off the gross wage.');
		$this->assertSame(365000, $payslip['engineInputSnapshot']['grossMonthlySalaryCents']);
		$this->assertSame($reference['loonheffing'], $payslip['loonheffing']);
		$this->assertSame($reference['nettoPay'], $payslip['nettoPay'], 'nettoPay is the engine net over the reduced gross.');
		$this->assertSame($reference['nettoPay'], $result['totals']['totalNet']);

	}//end testSettledBuyLeaveTransactionReducesTheTaxableGrossBeforeTheCalculator()

	/**
	 * leave-buy-sell REQ-BUYSELL-005: an unsettled (approved) or
	 * wrong-period LeaveTransaction does not fold -- the payslip carries no
	 * leaveBuySell component and nettoPay is the plain engine figure
	 * (byte-identical to before this change).
	 *
	 * @return void
	 */
	public function testUnsettledOrWrongPeriodLeaveTransactionDoesNotFold(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'LeaveTransaction' => [
					['id' => 'txn-1', 'employeeId' => 'emp-1', 'transactionType' => 'sell', 'status' => 'approved', 'settlementPeriod' => '2026-02', 'settledAmount' => null],
					['id' => 'txn-2', 'employeeId' => 'emp-1', 'transactionType' => 'sell', 'status' => 'settled', 'settlementPeriod' => '2026-01', 'settledAmount' => 200.00],
				],
			]
		);

		$result = $service->runFor('2026-02');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$this->assertNull($payslips[0]['leaveBuySell']);
		$this->assertSame(3081.17, $payslips[0]['nettoPay']);

	}//end testUnsettledOrWrongPeriodLeaveTransactionDoesNotFold()

	/**
	 * The run totals PayrollRunService stamps for 2026-02, and the journal
	 * PayrollGLPostService builds from them (humaniq#514).
	 *
	 * @param array<string, array<int, array<string, mixed>>> $extraRows Extra seed rows (adjustments, leave transactions).
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, float>, 2: array<string, mixed>} `[run, amount per account, buildLines result]`.
	 */
	private function runAndJournal(array $extraRows): array {
		[$service, $fake] = $this->service(
			array_merge(
				[
					'Employee' => [$this->employee()],
					'EmploymentContract' => [$this->contract()],
					'PayrollRun' => [],
					'Payslip' => [],
				],
				$extraRows
			)
		);

		$this->assertSame('calculated', $service->runFor('2026-02')['status']);
		$run = $fake->rowsBySchema['PayrollRun'][0];

		$settings = $this->createMock(SettingsService::class);

		$glPost = new PayrollGLPostService(
			$this->createMock(ContainerInterface::class),
			$this->createMock(IAppManager::class),
			$settings,
			new PayrollBookkeepingSettings($this->createMock(IAppConfig::class)),
			$this->createMock(LoggerInterface::class)
		);
		$built = $glPost->buildLines($run);

		$byAccount = [];
		foreach ($built['lines'] as $line) {
			$byAccount[$line['accountNumber']] = $line['amount'];
		}

		return [$run, $byAccount, $built];

	}//end runAndJournal()

	/**
	 * humaniq#514: a retro nabetaling and a leave sale are paid out in net, so
	 * the journal must book them as wage cost. Against the same run without
	 * them, the gross cost line grows by the retro gross delta plus the sale,
	 * the wage tax line by the tax on both, and the net wages liability holds
	 * only net pay plus employer charges: no folded amount is left for the
	 * remainder to absorb.
	 *
	 * @return void
	 */
	public function testRetroAndLeaveFoldsReachTheCostSideOfTheJournal(): void {
		[$plainRun, $plain] = $this->runAndJournal([]);
		[$run, $journal, $built] = $this->runAndJournal(
			[
				'PayrollAdjustment' => [
					['id' => 'adj-1', 'employeeId' => 'emp-1', 'originalPeriod' => '2026-01', 'correctionRef' => 't1', 'status' => 'applied', 'settlementPeriod' => '2026-02', 'settlementLine' => 'nabetaling', 'deltaGross' => 250.00, 'deltaLoonheffing' => 48.83, 'deltaNet' => 201.17, 'deltaZvw' => 16.00, 'deltaWerknemersverzekeringen' => 20.00],
				],
				'LeaveTransaction' => [
					['id' => 'txn-1', 'employeeId' => 'emp-1', 'transactionType' => 'sell', 'status' => 'settled', 'settlementPeriod' => '2026-02', 'settledAmount' => 200.00],
				],
			]
		);

		$this->assertNull($built['error']);

		// The sale is inside the engine gross (humaniq#513); the retro gross
		// delta must join it on the cost side.
		$this->assertEqualsWithDelta(($plain['4001'] + 250.00 + 200.00), $journal['4001'], 0.001, 'The gross cost line books the retro gross delta and the leave sale.');
		// The sale's own employer charges come from the engine: reference is
		// the plain run at salary plus sale.
		[$saleRun] = $this->runAndJournal(['Employee' => [$this->employee(['grossMonthlySalary' => 4000.00])]]);
		$this->assertEqualsWithDelta(($saleRun['totalEmployerCharges'] + 36.00), $run['totalEmployerCharges'], 0.001, 'The retro employer charge deltas reach the run total.');
		$this->assertGreaterThan(($plain['1701'] + 48.83), $journal['1701'], 'The wage tax line carries the retro tax delta and the tax on the sale.');

		// Nothing folded is left for the remainder: the net wages liability is
		// exactly net pay plus employer charges, as for a run without folds.
		$this->assertEqualsWithDelta($plainRun['totalEmployerCharges'], ($plain['1702'] - $plainRun['totalNet']), 0.001, 'Control: without folds the remainder is the employer charges.');
		$this->assertEqualsWithDelta($run['totalEmployerCharges'], ($journal['1702'] - $run['totalNet']), 0.001, 'With folds the remainder is still the employer charges only.');

		$debit = ($journal['4001'] + $journal['4002']);
		$credit = ($journal['1701'] + $journal['1702']);
		$this->assertEqualsWithDelta($debit, $credit, 0.001);

	}//end testRetroAndLeaveFoldsReachTheCostSideOfTheJournal()

	/**
	 * humaniq#514: a back-pay delta larger than the employer charges used to
	 * push the journal remainder below zero, so the whole run could not be
	 * posted ("Inconsistente runtotalen"). With the retro gross and tax on the
	 * cost side, the run posts.
	 *
	 * @return void
	 */
	public function testALargeRetroDeltaNoLongerMakesTheRunUnpostable(): void {
		[, $journal, $built] = $this->runAndJournal(
			[
				'PayrollAdjustment' => [
					['id' => 'adj-1', 'employeeId' => 'emp-1', 'originalPeriod' => '2026-01', 'correctionRef' => 't1', 'status' => 'applied', 'settlementPeriod' => '2026-02', 'settlementLine' => 'nabetaling', 'deltaGross' => 2500.00, 'deltaLoonheffing' => 500.00, 'deltaNet' => 2000.00, 'deltaZvw' => 0.0, 'deltaWerknemersverzekeringen' => 0.0],
				],
			]
		);

		$this->assertNull($built['error'], 'A run with a large nabetaling still posts.');
		$this->assertEqualsWithDelta(6300.00, $journal['4001'], 0.001);

	}//end testALargeRetroDeltaNoLongerMakesTheRunUnpostable()

	/**
	 * The loonbeslag fixture: an `actief` Loonbeslag covering 2026-02 for the
	 * anchor employee, overridable per test.
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function loonbeslag(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'lb-1',
				'employeeId' => 'emp-1',
				'creditor' => 'Gerechtsdeurwaarderskantoor Van Dijk',
				'dossierRef' => 'GDW-2026-00123',
				'totalClaim' => 4200.00,
				'orderedAmount' => 800.00,
				'beslagvrijeVoet' => 2950.00,
				'status' => 'actief',
				'effectiveFrom' => '2026-01-01',
				'effectiveTo' => null,
			],
			$overrides
		);

	}//end loonbeslag()

	/**
	 * loonbeslag REQ-BESLAG-002 Scenario 1 — a large ordered deduction is
	 * clamped at the beslagvrije voet: anchor nettoPay €3.081,17,
	 * orderedAmount €800,00, beslagvrijeVoet €2.950,00 -> loonbeslag
	 * €131,17 (not €800,00), nettoPay exactly €2.950,00.
	 *
	 * @return void
	 */
	public function testLargeOrderedDeductionIsClampedAtBeslagvrijeVoet(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'Loonbeslag' => [$this->loonbeslag()],
			]
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('calculated', $result['status']);

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);

		$this->assertSame(131.17, $payslips[0]['loonbeslag'], 'The deduction is clamped at the headroom above the beslagvrije voet, not the full orderedAmount.');
		$this->assertSame(2950.00, $payslips[0]['nettoPay'], 'nettoPay lands EXACTLY on the beslagvrije voet — never below it.');
		$this->assertSame('lb-1', $payslips[0]['loonbeslagId']);
		$this->assertSame(2950.00, $result['totals']['totalNet']);

	}//end testLargeOrderedDeductionIsClampedAtBeslagvrijeVoet()

	/**
	 * loonbeslag REQ-BESLAG-002 Scenario 2 — a small ordered deduction is
	 * never clamped: the same employee/Loonbeslag but orderedAmount €50,00 ->
	 * the full €50,00 is deducted, nettoPay €3.031,17.
	 *
	 * @return void
	 */
	public function testSmallOrderedDeductionIsNeverClamped(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'Loonbeslag' => [$this->loonbeslag(['orderedAmount' => 50.00])],
			]
		);

		$result = $service->runFor('2026-02');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);

		$this->assertSame(50.00, $payslips[0]['loonbeslag'], 'Headroom exceeds orderedAmount, so the full ordered amount is deducted.');
		$this->assertSame(3031.17, $payslips[0]['nettoPay']);

	}//end testSmallOrderedDeductionIsNeverClamped()

	/**
	 * loonbeslag REQ-BESLAG-002 Scenario 3 — zero headroom deducts nothing:
	 * beslagvrijeVoet set to the anchor's exact folded nettoPay (as if a
	 * large terugvordering retro-adjustment already ate the headroom) ->
	 * `loonbeslag` is null and `nettoPay` is unchanged by the garnishment.
	 * `loonbeslagId` is still stamped -- the Loonbeslag genuinely covers the
	 * period, only the deduction itself is zero.
	 *
	 * @return void
	 */
	public function testZeroHeadroomDeductsNothing(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'Loonbeslag' => [$this->loonbeslag(['beslagvrijeVoet' => 3081.17])],
			]
		);

		$result = $service->runFor('2026-02');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);

		$this->assertNull($payslips[0]['loonbeslag'], 'Zero headroom -- no deduction, represented as null (not 0.00).');
		$this->assertSame(3081.17, $payslips[0]['nettoPay'], 'nettoPay is unchanged by the garnishment.');
		$this->assertSame('lb-1', $payslips[0]['loonbeslagId'], 'The covering Loonbeslag is still stamped even though the deduction is zero.');

	}//end testZeroHeadroomDeductsNothing()

	/**
	 * loonbeslag REQ-BESLAG-004 Scenario 1 — an unaffected payslip stays
	 * byte-identical: no `actief` Loonbeslag covers the period -> both
	 * `loonbeslag`/`loonbeslagId` are null and nettoPay is the plain engine
	 * figure.
	 *
	 * @return void
	 */
	public function testNoActiveLoonbeslagLeavesThePayslipByteIdentical(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'Loonbeslag' => [
					// A concept (not yet activated) Loonbeslag -- must not fold.
					$this->loonbeslag(['id' => 'lb-concept', 'status' => 'concept']),
					// An actief Loonbeslag but for a DIFFERENT employee.
					$this->loonbeslag(['id' => 'lb-other-emp', 'employeeId' => 'emp-2']),
					// An actief Loonbeslag whose effective range does not cover this period.
					$this->loonbeslag(['id' => 'lb-future', 'effectiveFrom' => '2027-01-01']),
				],
			]
		);

		$result = $service->runFor('2026-02');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);

		$this->assertNull($payslips[0]['loonbeslag']);
		$this->assertNull($payslips[0]['loonbeslagId']);
		$this->assertSame(3081.17, $payslips[0]['nettoPay']);

	}//end testNoActiveLoonbeslagLeavesThePayslipByteIdentical()

	/**
	 * loonbeslag REQ-BESLAG-004 Scenario 2 — loonbeslag folds AFTER
	 * retro-adjustment and leave-buy-sell, not before: the floor-clamp
	 * arithmetic uses nettoPay after those two folds, so a same-period
	 * nabetaling widens the garnishable headroom instead of the bare
	 * engine-computed nettoPay being clamped in isolation.
	 *
	 * The €50,00 leave sale is wage, so it enters the engine gross
	 * (humaniq#513): the engine net is the net of a €3.850,00 salary. That net
	 * + retro nabetaling €100,00 is the folded-so-far figure; beslagvrijeVoet
	 * €2.950,00 and orderedAmount €800,00 -> the headroom above the voet is
	 * below orderedAmount, so the deduction is clamped at that headroom,
	 * landing nettoPay EXACTLY on the voet.
	 *
	 * @return void
	 */
	public function testLoonbeslagFoldsAfterRetroAdjustmentAndLeaveBuySell(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [
					['id' => 'ps-sealed', 'payrollRunId' => 'run-jan-sealed', 'employeeId' => 'emp-1', 'period' => '2026-01', 'nettoPay' => 2880.00],
				],
				'PayrollAdjustment' => [
					['id' => 'adj-1', 'employeeId' => 'emp-1', 'originalPeriod' => '2026-01', 'originalPayslipId' => 'ps-sealed', 'correctionRef' => 't1', 'status' => 'applied', 'settlementPeriod' => '2026-02', 'settlementLine' => 'nabetaling', 'engineVersion' => 'nl-2026', 'deltaNet' => 100.00],
				],
				'LeaveTransaction' => [
					['id' => 'txn-1', 'employeeId' => 'emp-1', 'transactionType' => 'sell', 'status' => 'settled', 'settlementPeriod' => '2026-02', 'settledAmount' => 50.00],
				],
				'Loonbeslag' => [$this->loonbeslag()],
			]
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('calculated', $result['status']);

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips, 'Only the new Feb payslip is written -- the sealed Jan payslip is untouched.');
		$payslip = $payslips[0];

		$this->assertSame(100.00, $payslip['retroAdjustment']);
		$this->assertSame(50.00, $payslip['leaveBuySell']);
		// Engine net over 3850.00 + 100.00 = folded-so-far; the headroom
		// above 2950.00 is below the 800.00 ordered -> clamped deduction.
		$reference = $this->plainPayslipAt(3850.00);
		$expectedDeduction = round((($reference['nettoPay'] + 100.00) - 2950.00), 2);
		$this->assertLessThan(800.00, $expectedDeduction);
		$this->assertSame($expectedDeduction, $payslip['loonbeslag'], 'The floor-clamp arithmetic uses nettoPay AFTER retroAdjustment and the taxed leave sale, not the bare engine figure.');
		$this->assertSame(2950.00, $payslip['nettoPay'], 'nettoPay lands exactly on the beslagvrije voet.');
		$this->assertSame(2950.00, $result['totals']['totalNet']);

	}//end testLoonbeslagFoldsAfterRetroAdjustmentAndLeaveBuySell()

	/**
	 * loonbeslag REQ-BESLAG-005 — recalculating a draft run reproduces the
	 * IDENTICAL deduction (no accumulator, no drift across repeated
	 * `--recalculate`).
	 *
	 * @return void
	 */
	public function testRecalculatingALoonbeslagAffectedRunIsIdempotent(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [
					['id' => 'run-1', 'period' => '2026-02', 'administrationId' => 'ADM-001', 'jurisdiction' => 'NL', 'status' => 'draft'],
				],
				'Payslip' => [],
				'Loonbeslag' => [$this->loonbeslag()],
			]
		);

		$first = $service->runFor('2026-02', 'ADM-001', true);
		$this->assertSame('calculated', $first['status']);

		$firstPayslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $firstPayslips);
		$this->assertSame(131.17, $firstPayslips[0]['loonbeslag']);
		$this->assertSame(2950.00, $firstPayslips[0]['nettoPay']);

		$second = $service->runFor('2026-02', 'ADM-001', true);
		$this->assertSame('calculated', $second['status']);

		$secondPayslips = $this->savedFor($fake, 'Payslip');
		// Both saves target the SAME upserted (payrollRunId, employeeId) row.
		$this->assertCount(2, $secondPayslips, 'Recalculation upserts the same row in place -- both saves are recorded, both against the same id.');
		$this->assertSame($secondPayslips[0]['id'], $secondPayslips[1]['id']);
		$this->assertSame(131.17, $secondPayslips[1]['loonbeslag'], 'Recalculating reproduces the IDENTICAL deduction -- no accumulator, no drift.');
		$this->assertSame(2950.00, $secondPayslips[1]['nettoPay']);

	}//end testRecalculatingALoonbeslagAffectedRunIsIdempotent()

	/**
	 * The vehicle-category Asset fixture (fleet-bijtelling design.md D4
	 * anchor: listPrice €45.000,00, companyCarTaxCategory standard/22%;
	 * hrmq-asset-fleet-merge -- renamed from the retired Vehicle schema's
	 * `vehicle()` fixture), overridable per test.
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function vehicleAsset(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'veh-1',
				'name' => 'Tesla Model Y',
				'category' => 'vehicle',
				'licencePlate' => '1-ABC-23',
				'listPrice' => 45000.00,
				'fuelType' => 'fullyElectric',
				'companyCarTaxCategory' => 'standard',
				'status' => 'available',
				'active' => true,
			],
			$overrides
		);

	}//end vehicleAsset()

	/**
	 * The AssetAssignment fixture covering 2026-02 for the anchor employee,
	 * referencing the vehicle-category Asset (fleet-bijtelling design.md D4
	 * anchor: employeeContribution €325,00; hrmq-asset-fleet-merge -- renamed
	 * from the retired CarAssignment schema's `carAssignment()` fixture),
	 * overridable per test.
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function vehicleAssignment(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'ca-1',
				'assetId' => 'veh-1',
				'employeeId' => 'emp-1',
				'issuedOn' => '2026-01-01',
				'returnedOn' => null,
				'employeeContribution' => 325.00,
			],
			$overrides
		);

	}//end vehicleAssignment()

	/**
	 * fleet-bijtelling REQ-FLEET-003 Scenario 1 — the design.md D4
	 * bijtelling-anchor case: the €3.800,00 anchor employee with a covering
	 * vehicle AssetAssignment (listPrice €45.000,00 standard 22%,
	 * employeeContribution €325,00) reproduces every hand-computed D4 figure
	 * digit-for-digit.
	 *
	 * @return void
	 */
	public function testBijtellingFoldsIntoTaxableGrossBeforeTheCalculatorRuns(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'Asset' => [$this->vehicleAsset()],
				'AssetAssignment' => [$this->vehicleAssignment()],
			]
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('calculated', $result['status']);

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$payslip = $payslips[0];

		// The design.md D4 anchor figures, euro-denominated, digit-for-digit.
		$this->assertSame(500.00, $payslip['bijtelling']);
		$this->assertSame('ca-1', $payslip['assetAssignmentId']);
		$this->assertSame(4300.00, $payslip['grossPay'], 'grossPay already includes the bijtelling -- the calculator received the larger tvl.');
		$this->assertSame(970.83, $payslip['loonheffing']);
		$this->assertSame(441.33, $payslip['arbeidskorting']);
		$this->assertSame(262.30, $payslip['zvw']);
		$this->assertSame(474.29, $payslip['werknemersverzekeringen']);
		$this->assertSame(344.00, $payslip['vakantiegeldReserved']);
		$this->assertSame(3329.17, $payslip['nettoPay']);

	}//end testBijtellingFoldsIntoTaxableGrossBeforeTheCalculatorRuns()

	/**
	 * fleet-bijtelling REQ-FLEET-003 Scenario 2 — no covering vehicle
	 * AssetAssignment leaves the payslip byte-identical to the pre-change (no
	 * company car) shape: `bijtelling`/`assetAssignmentId` both null,
	 * `grossPay`/`nettoPay` the plain D2 anchor figures.
	 *
	 * @return void
	 */
	public function testNoCoveringCarAssignmentLeavesThePayslipUnchanged(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'Asset' => [$this->vehicleAsset()],
				'AssetAssignment' => [],
			]
		);

		$result = $service->runFor('2026-02');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);

		$this->assertNull($payslips[0]['bijtelling']);
		$this->assertNull($payslips[0]['assetAssignmentId']);
		$this->assertSame(3800.00, $payslips[0]['grossPay']);
		$this->assertSame(3081.17, $payslips[0]['nettoPay']);

	}//end testNoCoveringCarAssignmentLeavesThePayslipUnchanged()

	/**
	 * fleet-bijtelling REQ-FLEET-003 Scenario 3 — a large employee
	 * contribution floors the bijtelling at zero, never negative: `bijtelling`
	 * is €0,00 (not null -- the AssetAssignment genuinely covers the period,
	 * only the amount is zero) and the taxable gross is unchanged from the
	 * plain salary.
	 *
	 * @return void
	 */
	public function testLargeEigenBijdrageFloorsTheBijtellingAtZero(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'Asset' => [$this->vehicleAsset()],
				// base/12 = €825,00; an employeeContribution of €900,00 exceeds it.
				'AssetAssignment' => [$this->vehicleAssignment(['employeeContribution' => 900.00])],
			]
		);

		$result = $service->runFor('2026-02');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);

		$this->assertSame(0.00, $payslips[0]['bijtelling'], 'Floored at zero, never negative.');
		$this->assertSame('ca-1', $payslips[0]['assetAssignmentId'], 'The covering assignment is still stamped even though the amount is zero.');
		$this->assertSame(3800.00, $payslips[0]['grossPay'], 'The taxable gross is unchanged from the plain salary.');
		$this->assertSame(3081.17, $payslips[0]['nettoPay']);

	}//end testLargeEigenBijdrageFloorsTheBijtellingAtZero()

	/**
	 * fleet-bijtelling design.md D3 — the two-tier `evReducedCapped` blend:
	 * listPrice €45.000,00 with an evReducedCataloguswaardeCap of €30.000,00
	 * (nl-2026) -> base = 30.000 x 18% + 15.000 x 22% = 5.400,00 + 3.300,00 =
	 * 8.700,00; monthly = 8.700,00 / 12 = 725,00, employeeContribution 0 ->
	 * bijtelling €725,00.
	 *
	 * @return void
	 */
	public function testElektrischGeplafonneerdAppliesTheTwoTierBlend(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'Asset' => [$this->vehicleAsset(['companyCarTaxCategory' => 'evReducedCapped'])],
				'AssetAssignment' => [$this->vehicleAssignment(['employeeContribution' => 0.00])],
			]
		);

		$result = $service->runFor('2026-02');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);

		$this->assertSame(725.00, $payslips[0]['bijtelling']);

	}//end testElektrischGeplafonneerdAppliesTheTwoTierBlend()

	/**
	 * hrmq-asset-fleet-merge spec.md REQ-FLEET-003 scenario "An open
	 * AssetAssignment on a non-vehicle Asset does not contribute a
	 * bijtelling": an employee's only open AssetAssignment covering the
	 * period references a `category: laptop` Asset -- the category filter
	 * (`openVehicleAssignmentFor()`) must never treat it as a covering
	 * vehicle assignment, so `bijtelling` stays null and the gross is
	 * unaffected.
	 *
	 * @return void
	 */
	public function testAssetAssignmentOnNonVehicleAssetContributesNoBijtelling(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'Asset' => [
					[
						'id' => 'asset-laptop-1',
						'name' => 'Dell Latitude 5450',
						'category' => 'laptop',
						'status' => 'issued',
						'active' => true,
					],
				],
				'AssetAssignment' => [$this->vehicleAssignment(['assetId' => 'asset-laptop-1'])],
			]
		);

		$result = $service->runFor('2026-02');

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);

		$this->assertNull($payslips[0]['bijtelling'], 'A laptop uitgifte never contributes a company-car tax addition.');
		$this->assertNull($payslips[0]['assetAssignmentId']);
		$this->assertSame(3800.00, $payslips[0]['grossPay']);
		$this->assertSame(3081.17, $payslips[0]['nettoPay']);

	}//end testAssetAssignmentOnNonVehicleAssetContributesNoBijtelling()

	/**
	 * Objects saved to a given schema, in save order.
	 *
	 * @param object $fake The fake ObjectService.
	 * @param string $schema The schema name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function savedFor(object $fake, string $schema): array {
		$out = [];
		foreach ($fake->saved as $entry) {
			if ($entry['schema'] === $schema) {
				$out[] = $entry['object'];
			}
		}

		return $out;
	}//end savedFor()

	/**
	 * dga-payroll-mode REQ-DGA-001/REQ-DGA-002: an Employee with `isDga: true`
	 * produces a Payslip with `werknemersverzekeringen: 0.00`, `isDga: true`,
	 * and a `nettoPay` UNCHANGED from the same-gross non-DGA anchor
	 * (design.md D2 grounding correction — werknemersverzekeringen never
	 * reduced net). The run's `totalEmployerCharges` roll-up reflects the
	 * zeroed premiums (Zvw only).
	 *
	 * @return void
	 */
	public function testDgaEmployeeProducesZeroWerknemersverzekeringenAndUnchangedNetto(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['isDga' => true])],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('calculated', $result['status']);
		$this->assertCount(1, $result['computed']);

		$payslips = $this->savedFor($fake, 'Payslip');
		$this->assertCount(1, $payslips);
		$payslip = $payslips[0];

		$this->assertTrue($payslip['isDga']);
		$this->assertSame(0.00, $payslip['werknemersverzekeringen']);
		// Unchanged: loonheffing/zvw/vakantiegeldReserved/nettoPay stay the
		// design.md D2 anchor figures.
		$this->assertSame(718.83, $payslip['loonheffing']);
		$this->assertSame(231.80, $payslip['zvw']);
		$this->assertSame(304.00, $payslip['vakantiegeldReserved']);
		$this->assertSame(3081.17, $payslip['nettoPay']);

		$final = $this->savedFor($fake, 'PayrollRun')[1];
		$this->assertSame(231.80, $final['totalEmployerCharges'], 'DGA: totalEmployerCharges must reduce to zvw only');
		$this->assertSame(3081.17, $final['totalNet']);

	}//end testDgaEmployeeProducesZeroWerknemersverzekeringenAndUnchangedNetto()

	/**
	 * dga-payroll-mode REQ-DGA-002 scenario: a run mixing a DGA employee and
	 * a regular employee (both €3.800,00 gross) totals correctly --
	 * `totalEmployerCharges` = €231,80 (DGA) + €650,94 (regular) = €882,74 --
	 * and neither payslip's `nettoPay` differs from the other's per-employee
	 * equivalent gross-only calculation (both €3.081,17 at the same gross).
	 *
	 * @return void
	 */
	public function testMixedDgaAndRegularEmployeeRunTotalsCorrectly(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [
					$this->employee(['isDga' => true]),
					$this->employee(['id' => 'emp-2', 'employeeNumber' => 'EMP-NL-0002', 'firstName' => 'Piet', 'lastName' => 'Regulier', 'nextcloudUserId' => 'piet']),
				],
				'EmploymentContract' => [
					$this->contract(),
					$this->contract(['id' => 'ct-2', 'employeeId' => 'emp-2']),
				],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('calculated', $result['status']);
		$this->assertCount(2, $result['computed']);

		$totals = $result['totals'];
		$this->assertSame(882.74, $totals['totalEmployerCharges']);
		$this->assertSame(6162.34, $totals['totalNet']);

		$payslips = $this->savedFor($fake, 'Payslip');
		$byEmployeeId = [];
		foreach ($payslips as $payslip) {
			$byEmployeeId[$payslip['employeeId']] = $payslip;
		}

		$this->assertTrue($byEmployeeId['emp-1']['isDga']);
		$this->assertFalse($byEmployeeId['emp-2']['isDga']);
		$this->assertSame(0.00, $byEmployeeId['emp-1']['werknemersverzekeringen']);
		$this->assertSame(419.14, $byEmployeeId['emp-2']['werknemersverzekeringen']);
		// Same gross -> same nettoPay, DGA or not (werknemersverzekeringen
		// never reduce net).
		$this->assertSame($byEmployeeId['emp-2']['nettoPay'], $byEmployeeId['emp-1']['nettoPay']);
		$this->assertSame(3081.17, $byEmployeeId['emp-1']['nettoPay']);

	}//end testMixedDgaAndRegularEmployeeRunTotalsCorrectly()

	/**
	 * The hours fold with a gateway that records the timesheet stamps.
	 *
	 * @param array<int, array{payload: array<string, mixed>, schema: string, uuid: ?string}> $stamps Receives the writes.
	 *
	 * @return HoursPayService
	 */
	private function hoursPay(array &$stamps): HoursPayService {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('save')->willReturnCallback(function (array $payload, string $schema, ?string $uuid = null) use (&$stamps): object {
			$stamps[] = ['payload' => $payload, 'schema' => $schema, 'uuid' => $uuid];
			return new \stdClass();
		});

		return new HoursPayService(new EmploymentTermsResolver(), $gateway, new InternalWriteMarker());
	}//end hoursPay()

	/**
	 * An hourly employee without a monthly salary is paid the approved hours
	 * times the hourly wage instead of being skipped, and the timesheet is
	 * stamped with the run that paid it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-001
	 */
	public function testAnHourlyEmployeeIsPaidTheApprovedHours(): void {
		$stamps = [];
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['grossMonthlySalary' => null])],
				'EmploymentContract' => [$this->contract(['hoursPerWeek' => 32.0, 'hourlyWage' => 16.00])],
				'Timesheet' => [['id' => 'ts-1', 'employeeId' => 'emp-1', 'period' => '2026-02', 'hours' => 128, 'status' => 'approved']],
				'TimeEntry' => [],
				'PayrollRun' => [],
				'Payslip' => [],
			],
			null,
			$this->hoursPay($stamps)
		);

		$result = $service->runFor('2026-02');

		$this->assertSame([], $result['skipped']);
		$payslip = $this->savedFor($fake, 'Payslip')[0];
		$this->assertSame(2048.00, $payslip['grossPay']);
		$this->assertSame(128.0, $payslip['hoursPaid']);
		$this->assertSame(128.0, $payslip['hoursWorked']);
		$this->assertSame(2048.00, $payslip['hourlyPay']);
		$this->assertSame(['ts-1'], $payslip['timesheetIds']);
		$this->assertSame('ts-1', $stamps[0]['uuid']);
		$this->assertSame((string)$result['runId'], $stamps[0]['payload']['payrollRunId']);
	}//end testAnHourlyEmployeeIsPaidTheApprovedHours()

	/**
	 * The hours fold is handed what the run read: its own run id, every run by
	 * id (so a timesheet another run already paid is told apart), and the
	 * calendar's non-working dates for the overtime categories.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-001
	 */
	public function testTheHoursFoldReceivesTheRunsAndTheNonWorkingDates(): void {
		$paidRun = ['id' => 'run-2026-01', 'period' => '2026-01', 'status' => 'approved'];
		$timesheet = ['id' => 'ts-1', 'employeeId' => 'emp-1', 'period' => '2026-02', 'hours' => 128, 'status' => 'approved'];
		$entry = ['id' => 'te-1', 'employeeId' => 'emp-1', 'date' => '2026-02-16', 'hours' => 8];

		$calendar = $this->createMock(WorkingCalendarReader::class);
		$calendar->expects($this->once())->method('nonWorkingDates')
			->with(new \DateTimeImmutable('2025-01-01'), $this->anything())
			->willReturn(['dates' => ['2026-02-16']]);

		$seen = [];
		$hoursPay = $this->createMock(HoursPayService::class);
		$hoursPay->method('timesheetsToPay')->willReturnCallback(
			static function (array $timesheets, string $employeeId, array $run, array $runsById) use (&$seen): array {
				$seen['toPay'] = ['timesheets' => $timesheets, 'employeeId' => $employeeId, 'period' => $run['period'], 'runId' => $run['runId'], 'runsById' => $runsById];
				return $timesheets;
			}
		);
		$hoursPay->expects($this->once())->method('payFor')->willReturnCallback(
			static function (array $employee, array $work) use (&$seen): array {
				$seen['payFor'] = $work;
				return ['hourlyCents' => 204800, 'overtimeCents' => 0, 'hoursPaid' => 128.0, 'overtimeHours' => 0.0, 'hourlyRate' => 16.0, 'surchargeUnresolved' => false, 'timesheetIds' => ['ts-1'], 'timeCredits' => []];
			}
		);

		[$service] = $this->service(
			[
				'Employee' => [$this->employee(['grossMonthlySalary' => null])],
				'EmploymentContract' => [$this->contract(['hourlyWage' => 16.00])],
				'Timesheet' => [$timesheet],
				'TimeEntry' => [$entry],
				'PayrollRun' => [$paidRun],
				'Payslip' => [],
			],
			null,
			$hoursPay,
			calendar: $calendar
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('emp-1', $seen['toPay']['employeeId']);
		$this->assertSame('2026-02', $seen['toPay']['period']);
		$this->assertSame([$timesheet], $seen['toPay']['timesheets']);
		$this->assertArrayHasKey('run-2026-01', $seen['toPay']['runsById']);
		$this->assertSame('approved', $seen['toPay']['runsById']['run-2026-01']['status']);
		$this->assertSame((string) $result['runId'], $seen['toPay']['runId']);
		$this->assertSame([$timesheet], $seen['payFor']['timesheets']);
		$this->assertSame([$entry], $seen['payFor']['entries']);
		$this->assertSame(['2026-02-16'], $seen['payFor']['nonWorkingDates']);
	}//end testTheHoursFoldReceivesTheRunsAndTheNonWorkingDates()

	/**
	 * An hourly employee with no approved hours is skipped with a reason, never
	 * paid zero; one with neither a salary nor an hourly wage says so.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-001
	 */
	public function testAnHourlyEmployeeWithoutHoursIsSkippedWithAReason(): void {
		$stamps = [];
		[$service] = $this->service(
			[
				'Employee' => [$this->employee(['grossMonthlySalary' => null]), $this->employee(['id' => 'emp-2', 'employeeNumber' => 'EMP-NL-0002', 'grossMonthlySalary' => null])],
				'EmploymentContract' => [$this->contract(['hourlyWage' => 16.00]), $this->contract(['id' => 'ct-2', 'employeeId' => 'emp-2'])],
				'Timesheet' => [],
				'PayrollRun' => [],
				'Payslip' => [],
			],
			null,
			$this->hoursPay($stamps)
		);

		$result = $service->runFor('2026-02');

		$this->assertSame(['no-approved-hours', 'no-salary-and-no-hourly-wage'], array_column($result['skipped'], 'reason'));
	}//end testAnHourlyEmployeeWithoutHoursIsSkippedWithAReason()

	/**
	 * A salaried employee without overtime keeps a byte-identical payslip.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-003
	 */
	public function testASalariedEmployeeWithoutOvertimeKeepsAnIdenticalPayslip(): void {
		$rows = ['Employee' => [$this->employee()], 'EmploymentContract' => [$this->contract()], 'Timesheet' => [], 'PayrollRun' => [], 'Payslip' => []];
		[$without, $fakeWithout] = $this->service($rows);
		$without->runFor('2026-02');
		$stamps = [];
		[$with, $fakeWith] = $this->service($rows, null, $this->hoursPay($stamps));
		$with->runFor('2026-02');

		$this->assertEquals($this->savedFor($fakeWithout, 'Payslip'), $this->savedFor($fakeWith, 'Payslip'));
		$this->assertSame([], $stamps);
	}//end testASalariedEmployeeWithoutOvertimeKeepsAnIdenticalPayslip()

	/**
	 * Four paid Saturday overtime hours under a 50% contract override land on the
	 * payslip and in its gross: 4 x (3800.00 / 156) x 1.5 = 146.15.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-001
	 */
	public function testSaturdayOvertimeIsPaidInTheGross(): void {
		$contract = $this->contract(
			[
				'hoursPerWeek' => 36.0,
				'overtimeToeslagPercentages' => ['doordeweeks' => 25, 'zaterdag' => 50, 'zondag' => 100, 'feestdag' => 100],
				'overtimeTermsOverrideReason' => 'Arbeidsvoorwaardenregeling 2026, artikel 4.',
			]
		);
		$rows = [
			'Employee' => [$this->employee(['grossMonthlySalary' => 3800.00])],
			'EmploymentContract' => [$contract],
			'Timesheet' => [],
			'TimeEntry' => [],
			'PayrollRun' => [],
			'Payslip' => [],
		];
		$stamps = [];
		[$plain, $plainFake] = $this->service($rows, null, $this->hoursPay($stamps));
		$plain->runFor('2026-05');
		$before = $this->savedFor($plainFake, 'Payslip')[0];

		$rows['Timesheet'] = [['id' => 'ts-may', 'employeeId' => 'emp-1', 'period' => '2026-05', 'hours' => 4, 'overtimeHours' => 4, 'status' => 'approved']];
		$rows['TimeEntry'] = [['timesheetId' => 'ts-may', 'employeeId' => 'emp-1', 'date' => '2026-05-16', 'hours' => 4, 'overtime' => true, 'overtimeCompensation' => 'pay']];
		[$service, $fake] = $this->service($rows, null, $this->hoursPay($stamps));
		$service->runFor('2026-05');
		$payslip = $this->savedFor($fake, 'Payslip')[0];

		$this->assertSame(4.0, $payslip['overtimeHours']);
		$this->assertSame(146.15, $payslip['overtimePay']);
		$this->assertEqualsWithDelta($before['grossPay'] + 146.15, $payslip['grossPay'], 0.001);
	}//end testSaturdayOvertimeIsPaidInTheGross()

	/**
	 * A contract naming the example agreement's 10% shift allowance gets it
	 * on the payslip, in the gross the wage tax is computed over; a contract
	 * naming no component keeps a byte-identical payslip with the fold wired.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-003
	 */
	public function testCaoComponentsArePaidAsWage(): void {
		$rows = ['Employee' => [$this->employee()], 'EmploymentContract' => [$this->contract()], 'PayrollRun' => [], 'Payslip' => []];
		$fold = new CaoComponentPayService(new EmploymentTermsResolver(), new CaoComponentCalculator(), $this->createMock(LoggerInterface::class));
		[$plainService, $plainFake] = $this->service($rows);
		$plainService->runFor('2026-05');
		$plain = $this->savedFor($plainFake, 'Payslip');
		[$unnamed, $unnamedFake] = $this->service($rows, null, null, null, null, $fold);
		$unnamed->runFor('2026-05');
		$this->assertEquals($plain, $this->savedFor($unnamedFake, 'Payslip'));

		$rows['EmploymentContract'] = [$this->contract(['cao' => 'cao-voorbeeld', 'caoComponents' => ['ploegentoeslag']])];
		[$service, $fake] = $this->service($rows, null, null, null, null, $fold);
		$service->runFor('2026-05');
		$payslip = $this->savedFor($fake, 'Payslip')[0];

		$this->assertEqualsWithDelta(($plain[0]['grossPay'] + 380.00), $payslip['grossPay'], 0.001);
		$this->assertGreaterThan($plain[0]['loonheffing'], $payslip['loonheffing']);
		$this->assertSame(380.0, $payslip['caoComponentsTotal']);
		$this->assertSame('ploegentoeslag', $payslip['caoComponentLines'][0]['key']);
		$this->assertSame([], $payslip['caoComponentsUnresolved']);
	}//end testCaoComponentsArePaidAsWage()

	/**
	 * The claims-and-allowances fold over the given rows, recording its writes.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows Rows keyed by schema.
	 * @param array<int, array{payload: array<string, mixed>, schema: string, uuid: ?string}> $writes Receives the writes.
	 *
	 * @return PayrollExpenseFoldService
	 */
	private function expenseFold(array $rows, array &$writes): PayrollExpenseFoldService {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('loadAll')->willReturnCallback(static fn (string $schema): array => ($rows[$schema] ?? []));
		$gateway->method('save')->willReturnCallback(function (array $payload, string $schema, ?string $uuid = null) use (&$writes): object {
			$writes[] = ['payload' => $payload, 'schema' => $schema, 'uuid' => $uuid];
			return new \stdClass();
		});

		return new PayrollExpenseFoldService($gateway, new InternalWriteMarker());
	}//end expenseFold()

	/**
	 * An approved payroll-route claim is paid on net, untaxed, named on the
	 * payslip and stamped with the run; a taxed telephone allowance raises the
	 * gross the wage tax is computed over; a home-working allowance at the norm
	 * raises net by exactly its amount and writes one WKR row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-002
	 */
	public function testClaimsAndAllowancesArePaidThroughThePayslip(): void {
		$base = ['Employee' => [$this->employee()], 'EmploymentContract' => [$this->contract()], 'PayrollRun' => [], 'Payslip' => []];
		[$plainService, $plainFake] = $this->service($base);
		$plainService->runFor('2026-05');
		$plain = $this->savedFor($plainFake, 'Payslip')[0];

		$foldRows = [
			'Expense' => [['id' => 'exp-1', 'employeeId' => 'emp-1', 'title' => 'Treinkaartje', 'amount' => 27.40, 'status' => 'approved', 'approvedAt' => '2026-05-12T10:00:00Z', 'reimbursementRoute' => 'payroll']],
			'RecurringAllowance' => [
				['id' => 'alw-home', 'employeeId' => 'emp-1', 'kind' => 'thuiswerk', 'amountPerDay' => 2.45, 'daysPerMonth' => 8, 'taxTreatment' => 'gericht-vrijgesteld', 'startDate' => '2026-01-01', 'status' => 'active'],
				['id' => 'alw-phone', 'employeeId' => 'emp-1', 'kind' => 'telefoon', 'amountPerMonth' => 20.00, 'taxTreatment' => 'belast', 'startDate' => '2026-01-01', 'status' => 'active'],
			],
		];
		$writes = [];
		[$service, $fake] = $this->service($base, null, null, $this->expenseFold($foldRows, $writes));
		$result = $service->runFor('2026-05');

		$this->assertSame('calculated', $result['status']);
		$payslip = $this->savedFor($fake, 'Payslip')[0];
		$this->assertEqualsWithDelta(($plain['grossPay'] + 20.00), $payslip['grossPay'], 0.001, 'The taxed allowance is wage.');
		$this->assertGreaterThan($plain['loonheffing'], $payslip['loonheffing']);
		$this->assertSame(27.40, $payslip['reimbursements']);
		$this->assertSame(['exp-1'], $payslip['reimbursedExpenseIds']);
		$this->assertSame(19.60, $payslip['allowancesUntaxed']);
		$this->assertSame(20.00, $payslip['allowancesTaxed']);

		// The same run with only the taxed allowance is the reference for the
		// untaxed parts: they add exactly 27.40 + 19.60 to net.
		$writesTaxedOnly = [];
		[$taxedOnly, $taxedFake] = $this->service($base, null, null, $this->expenseFold(['RecurringAllowance' => [$foldRows['RecurringAllowance'][1]]], $writesTaxedOnly));
		$taxedOnly->runFor('2026-05');
		$reference = $this->savedFor($taxedFake, 'Payslip')[0];
		$this->assertEqualsWithDelta(($reference['nettoPay'] + 47.00), $payslip['nettoPay'], 0.001);

		$run = $fake->rowsBySchema['PayrollRun'][0];
		$this->assertSame(47.00, $run['totalReimbursements']);
		$stamps = array_values(array_filter($writes, static fn (array $w): bool => $w['schema'] === 'Expense'));
		$this->assertSame('exp-1', $stamps[0]['uuid']);
		$this->assertSame((string)$result['runId'], $stamps[0]['payload']['payrollRunId']);
		$wkr = array_values(array_filter($writes, static fn (array $w): bool => $w['schema'] === 'WkrDeclaration'));
		$this->assertCount(1, $wkr);
		$this->assertSame('allowance:alw-home:2026-05', $wkr[0]['payload']['sourceReference']);
	}//end testClaimsAndAllowancesArePaidThroughThePayslip()

	/**
	 * Without claims or allowances the payslip is byte-identical to a run
	 * without the fold, and nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
	 */
	public function testWithoutClaimsOrAllowancesThePayslipIsIdentical(): void {
		$rows = ['Employee' => [$this->employee()], 'EmploymentContract' => [$this->contract()], 'PayrollRun' => [], 'Payslip' => []];
		[$without, $fakeWithout] = $this->service($rows);
		$without->runFor('2026-05');
		$writes = [];
		[$with, $fakeWith] = $this->service($rows, null, null, $this->expenseFold([], $writes));
		$with->runFor('2026-05');

		$this->assertEquals($this->savedFor($fakeWithout, 'Payslip'), $this->savedFor($fakeWith, 'Payslip'));
		$this->assertSame([], $writes);
		$this->assertSame(0.0, $fakeWith->rowsBySchema['PayrollRun'][0]['totalReimbursements']);
	}//end testWithoutClaimsOrAllowancesThePayslipIsIdentical()

	/**
	 * A run with reimbursements posts balanced with a debit line on the
	 * reimbursement account; a run without keeps its four lines.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-004
	 */
	public function testReimbursementsReachTheJournalBalanced(): void {
		[, $plainJournal, $plainBuilt] = $this->runAndJournal([]);
		$this->assertCount(4, $plainBuilt['lines']);
		$this->assertArrayNotHasKey('4010', $plainJournal);

		$run = $this->runAndJournal([])[0];
		$run['totalReimbursements'] = 27.40;
		$run['totalNet'] = ($run['totalNet'] + 27.40);
		$settings = $this->createMock(SettingsService::class);
		$built = (new PayrollGLPostService($this->createMock(ContainerInterface::class), $this->createMock(IAppManager::class), $settings, new PayrollBookkeepingSettings($this->createMock(IAppConfig::class)), $this->createMock(LoggerInterface::class)))->buildLines($run);

		$this->assertNull($built['error']);
		$byAccount = array_column($built['lines'], 'amount', 'accountNumber');
		$this->assertSame(27.40, $byAccount['4010']);
		$this->assertEqualsWithDelta(($byAccount['4001'] + $byAccount['4002'] + $byAccount['4010']), ($byAccount['1701'] + $byAccount['1702']), 0.001);
		$this->assertEqualsWithDelta($plainJournal['1702'] + 27.40, $byAccount['1702'], 0.001);
	}//end testReimbursementsReachTheJournalBalanced()

	/**
	 * payroll-run-checks D2: a calculation runs the check with the skipped
	 * list and returns its summary; a failing check does not fail the run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-001
	 */
	public function testACalculationRunsTheCheckWithTheSkippedList(): void {
		$rows = ['Employee' => [$this->employee(), ['id' => 'emp-nocontract', 'firstName' => 'Kees', 'lastName' => 'Zonder', 'startDate' => '2020-01-01']], 'EmploymentContract' => [$this->contract()], 'PayrollRun' => [], 'Payslip' => []];
		$check = $this->createMock(PayrollRunCheckService::class);
		$check->expects($this->once())->method('check')->with(
			$this->callback(callback: 'is_string'),
			$this->callback(static fn (array $skipped): bool => $skipped !== [] && ($skipped[0]['employeeId'] ?? '') === 'emp-nocontract')
		)->willReturn(['blocking' => 1, 'warning' => 0, 'info' => 0]);
		[$service] = $this->service($rows, null, null, null, $check);

		$result = $service->runFor('2026-05');

		$this->assertSame('calculated', $result['status']);
		$this->assertSame(1, $result['check']['blocking']);

		$failing = $this->createMock(PayrollRunCheckService::class);
		$failing->method('check')->willThrowException(new \RuntimeException('down'));
		[$service] = $this->service($rows, null, null, null, $failing);
		$this->assertSame('calculated', $service->runFor('2026-05')['status']);
	}//end testACalculationRunsTheCheckWithTheSkippedList()

	/**
	 * payroll-cost-allocation D3: a calculation hands every saved payslip's
	 * gross and employer charges to the allocation once, with the run; a
	 * failing allocation is logged and does not fail the run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-001
	 */
	public function testACalculationAllocatesEveryPayslip(): void {
		$rows = ['Employee' => [$this->employee()], 'EmploymentContract' => [$this->contract()], 'PayrollRun' => [], 'Payslip' => []];
		$allocation = $this->createMock(CostAllocationService::class);
		$allocation->expects($this->once())->method('allocateRun')->with(
			$this->callback(callback: 'is_string'),
			'2026-05',
			$this->callback(callback: 'is_string'),
			$this->callback(static fn (array $payslips): bool => count($payslips) === 1 && $payslips[0]['grossCents'] > 0 && $payslips[0]['chargesCents'] > 0 && ($payslips[0]['payslipId'] ?? '') !== '' && ($payslips[0]['employeeId'] ?? '') !== '')
		)->willReturn(1);
		[$service] = $this->service($rows, null, null, null, null, null, $allocation);

		$result = $service->runFor('2026-05');
		self::assertSame('calculated', $result['status']);
		self::assertSame(1, $result['allocationLines']);

		$failing = $this->createMock(CostAllocationService::class);
		$failing->method('allocateRun')->willThrowException(new \RuntimeException('down'));
		[$service] = $this->service($rows, null, null, null, null, null, $failing);
		self::assertSame('calculated', $service->runFor('2026-05')['status']);
	}//end testACalculationAllocatesEveryPayslip()

	/**
	 * payroll-external-bureau-handoff D1: the engine refuses an
	 * administration whose payroll an outside bureau processes, both when a
	 * run is created and when an existing one is recalculated, and says why.
	 * Another administration still calculates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-external-bureau-handoff/spec.md#REQ-PXB-001
	 */
	public function testTheEngineStaysOutOfAnOutsourcedAdministration(): void {
		$rows = [
			'Employee' => [$this->employee()],
			'EmploymentContract' => [$this->contract()],
			'PayrollRun' => [['id' => 'run-adm6', 'period' => '2026-04', 'administrationId' => 'ADM-006', 'status' => 'draft']],
			'Payslip' => [],
			'hrAdministration' => [['id' => 'adm-6', 'administrationId' => 'ADM-006', 'name' => 'Stichting Buitenbureau', 'payrollProcessing' => 'external-bureau', 'payrollBureauName' => 'Loonbureau Noord']],
		];
		[$service, $fake] = $this->service($rows);

		$refused = $service->runFor('2026-05', 'ADM-006');
		self::assertSame('refused-external-bureau', $refused['status']);
		self::assertStringContainsString('Loonbureau Noord', $refused['message']);
		self::assertSame('refused-external-bureau', $service->recalculateRun('run-adm6')['status']);
		self::assertSame([], array_filter($fake->saved, static fn (array $s): bool => $s['schema'] === 'Payslip'));

		self::assertSame('calculated', $service->runFor('2026-05', 'ADM-001')['status']);
	}//end testTheEngineStaysOutOfAnOutsourcedAdministration()

	/**
	 * payroll-period-edge-cases REQ-PPE-001: a monthly administration
	 * refuses a four-weekly period and writes nothing; a four-weekly one
	 * gets past the period check with it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-001
	 */
	public function testARunTakesOnlyPeriodsOfTheAdministrationsFrequency(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [],
				'EmploymentContract' => [],
				'PayrollRun' => [],
				'Payslip' => [],
				'hrAdministration' => [
					['id' => 'adm-1', 'administrationId' => 'ADM-001', 'name' => 'Monthly'],
					['id' => 'adm-5', 'administrationId' => 'ADM-005', 'name' => 'Four-weekly', 'payFrequency' => 'four-weekly'],
				],
			]
		);

		$refused = $service->runFor('2026-P05', 'ADM-001');
		self::assertSame('failed', $refused['status']);
		self::assertSame('Ongeldige periode "2026-P05": "2026-P05" is not a monthly period: this administration pays monthly.', $refused['message']);
		self::assertSame([], $fake->saved);

		$accepted = $service->runFor('2026-P05', 'ADM-005');
		self::assertStringNotContainsString('Ongeldige periode', (string)$accepted['message']);

		self::assertSame('failed', $service->runFor('2026-05', 'ADM-005')['status']);
	}//end testARunTakesOnlyPeriodsOfTheAdministrationsFrequency()

	/**
	 * payroll-period-edge-cases 2.3: a monthly payslip with a company car,
	 * a wage garnishment and contracted hours is byte-identical to the one
	 * the run wrote before the conversions moved to the period's share of
	 * the year (the golden was written by the code before the change).
	 *
	 * @return void
	 */
	public function testAMonthlyPayslipIsUnchangedByThePeriodShare(): void {
		$payslip = $this->periodPayslip(period: '2026-02', administrations: []);

		self::assertArrayNotHasKey('tijdvakFactor', $payslip);
		self::assertSame(
			(string)file_get_contents(__DIR__ . '/../../fixtures/golden/payroll-period-monthly-payslip.json'),
			json_encode($payslip, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . "\n"
		);
	}//end testAMonthlyPayslipIsUnchangedByThePeriodShare()

	/**
	 * payroll-period-edge-cases D4: on a four-weekly payslip the monthly
	 * salary, the car's bijtelling, the garnishment's protected amount and
	 * the contracted hours are scaled by 12 / 13, and the payslip says 13.
	 *
	 * @return void
	 */
	public function testAFourWeeklyPayslipScalesTheMonthlyFigures(): void {
		$payslip = $this->periodPayslip(
			period: '2026-P05',
			administrations: [['id' => 'adm-1', 'administrationId' => 'ADM-001', 'name' => 'Four-weekly', 'payFrequency' => 'four-weekly']]
		);

		self::assertSame(13, $payslip['tijdvakFactor']);
		// 36 hours a week x 4 weeks.
		self::assertSame(144.0, $payslip['hoursWorked']);
		// The bijtelling: 45000 x 22% / 13 = 761.54, less the 325.00 contribution.
		self::assertSame(436.54, $payslip['bijtelling']);
		// The salary 3800 x 12 / 13 = 3507.69 plus that bijtelling.
		self::assertSame(3944.23, $payslip['grossPay']);
		// The garnishment takes all above the protected 2950 x 12 / 13 = 2723.08.
		self::assertSame(2723.08, $payslip['nettoPay']);
		self::assertSame(337.53, $payslip['loonbeslag']);
	}//end testAFourWeeklyPayslipScalesTheMonthlyFigures()

	/**
	 * payroll-period-edge-cases D3, separate-period-14: the run for
	 * `2026-P14` covers week 53 alone and taxes it with the weekly tijdvak:
	 * a week's salary (3800 x 12 / 52) and the weekly loonheffing of the
	 * pack's W20 vector for that same wage.
	 *
	 * @return void
	 */
	public function testASeparatePeriod14IsWeek53TaxedAsOneWeek(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'hrAdministration' => [['id' => 'adm-1', 'administrationId' => 'ADM-001', 'name' => 'Four-weekly', 'payFrequency' => 'four-weekly', 'week53Handling' => 'separate-period-14']],
			]
		);

		self::assertSame('calculated', $service->runFor('2026-P14')['status']);
		$payslip = $this->savedFor($fake, 'Payslip')[0];

		self::assertSame(52, $payslip['tijdvakFactor']);
		self::assertSame(876.92, $payslip['grossPay']);
		self::assertSame(165.88, $payslip['loonheffing']);
		self::assertArrayNotHasKey('week53', $payslip);
		self::assertSame('failed', $service->runFor('2025-P14')['status'], '2025 has no week 53');
	}//end testASeparatePeriod14IsWeek53TaxedAsOneWeek()

	/**
	 * payroll-period-edge-cases D3, extend-period-13 (the default): the
	 * payslip of `2026-P13` carries one calculation for weeks 49 to 52 with
	 * the four-weekly tijdvak and one for week 53 with the weekly tijdvak, on
	 * a quarter of the four weeks' salary and car benefit, and its amounts
	 * are their sum. Paying week 53 as period 14 leaves period 13 four weeks.
	 *
	 * @return void
	 */
	public function testAnExtendedPeriod13AddsWeek53AsAOneWeekCalculation(): void {
		$four = [['id' => 'adm-1', 'administrationId' => 'ADM-001', 'name' => 'Four-weekly', 'payFrequency' => 'four-weekly']];
		$payslip = $this->periodPayslip(period: '2026-P13', administrations: $four);

		self::assertSame(['weeks' => '49-52', 'tijdvak' => 'vierweken', 'grossPay' => 3944.23], array_slice($payslip['week53']['fourWeeks'], 0, 3));
		// (3507.69 + 436.54) / 4.
		self::assertSame(['weeks' => '53', 'tijdvak' => 'week', 'grossPay' => 986.06], array_slice($payslip['week53']['week'], 0, 3));
		foreach (['grossPay', 'loonheffing', 'volksverzekeringen', 'zvw', 'werknemersverzekeringen'] as $field) {
			self::assertEqualsWithDelta($payslip['week53']['fourWeeks'][$field] + $payslip['week53']['week'][$field], $payslip[$field], 0.001, $field);
		}

		// The week is taxed as a week: the four weeks' loonheffing over 13 periods would differ.
		self::assertGreaterThan(0.0, $payslip['week53']['week']['loonheffing']);
		self::assertNotEqualsWithDelta(round($payslip['week53']['fourWeeks']['loonheffing'] / 4, 2), $payslip['week53']['week']['loonheffing'], 0.001);

		$separate = [array_merge($four[0], ['week53Handling' => 'separate-period-14'])];
		self::assertArrayNotHasKey('week53', $this->periodPayslip(period: '2026-P13', administrations: $separate), 'with a separate period 14, period 13 is four weeks');
	}//end testAnExtendedPeriod13AddsWeek53AsAOneWeekCalculation()

	/**
	 * The payslip of a run for the period, for the anchor employee with a
	 * company car and a wage garnishment.
	 *
	 * @param string                           $period          The period id.
	 * @param list<array<string, mixed>>       $administrations The hrAdministration rows.
	 *
	 * @return array<string, mixed>
	 */
	private function periodPayslip(string $period, array $administrations): array {
		$rows = [
			'Employee' => [$this->employee(['startDate' => '2022-01-01'])],
			'EmploymentContract' => [$this->contract()],
			'PayrollRun' => [],
			'Payslip' => [],
			'Asset' => [$this->vehicleAsset()],
			'AssetAssignment' => [$this->vehicleAssignment()],
			'Loonbeslag' => [$this->loonbeslag()],
		];
		if ($administrations !== []) {
			$rows['hrAdministration'] = $administrations;
		}

		[$service, $fake] = $this->service($rows);

		self::assertSame('calculated', $service->runFor($period)['status']);

		return $this->savedFor($fake, 'Payslip')[0];
	}//end periodPayslip()

	/**
	 * filings-premium-differentiation REQ-AWF-101: a signed BBL
	 * praktijkovereenkomst is charged the low Awf rate, and the payslip says
	 * so and why.
	 *
	 * @return void
	 */
	public function testABblApprenticeIsChargedTheLowPremium(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['dateOfBirth' => '2004-09-01'])],
				'EmploymentContract' => [$this->contract(['type' => 'bbl', 'writtenContract' => true, 'bpvOvereenkomstOndertekend' => true, 'awfTariff' => null, 'hoursPerWeek' => 32.0])],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$this->assertSame('calculated', $service->runFor('2026-06')['status']);

		$payslip = $this->savedFor($fake, 'Payslip')[0];
		$this->assertSame(['low', 'bbl'], [$payslip['awfTariff'], $payslip['awfTariffBasis']]);
		$this->assertSame('low', $payslip['engineInputSnapshot']['awfTariff']);

	}//end testABblApprenticeIsChargedTheLowPremium()

	/**
	 * REQ-AWF-101: a 19-year-old on a temporary 10-hour contract, salaried,
	 * is paid the contract's 43,33 hours a month (10 x 13/3), within the
	 * 52-hour norm: low. On 16 hours (69,33) the rate stays high.
	 *
	 * @return void
	 */
	public function testAYoungPartTimerIsChargedTheLowPremiumWithinTheHoursNorm(): void {
		foreach ([[10.0, 'low', 'young-part-time'], [16.0, 'high', 'flex']] as [$hours, $tariff, $basis]) {
			[$service, $fake] = $this->service(
				[
					'Employee' => [$this->employee(['dateOfBirth' => '2007-02-10', 'grossMonthlySalary' => 600.00])],
					'EmploymentContract' => [$this->contract(['type' => 'temporary', 'awfTariff' => null, 'hoursPerWeek' => $hours])],
					'PayrollRun' => [],
					'Payslip' => [],
				]
			);

			$service->runFor('2026-06');

			$payslip = $this->savedFor($fake, 'Payslip')[0];
			$this->assertSame([$tariff, $basis], [$payslip['awfTariff'], $payslip['awfTariffBasis']], $hours . ' hours a week');
			$this->assertSame($tariff, $payslip['engineInputSnapshot']['awfTariff']);
		}

	}//end testAYoungPartTimerIsChargedTheLowPremiumWithinTheHoursNorm()

	/**
	 * REQ-AWF-102: a low contract that ends within two months is charged the
	 * high rate in its last period already.
	 *
	 * @return void
	 */
	public function testAContractEndingWithinTwoMonthsIsChargedHighInTheRun(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['startDate' => '2026-01-01'])],
				'EmploymentContract' => [$this->contract(['startDate' => '2026-01-01', 'endDate' => '2026-02-11', 'awfTariff' => 'low'])],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$service->runFor('2026-02');

		$payslip = $this->savedFor($fake, 'Payslip')[0];
		$this->assertSame(['high', 'early-end'], [$payslip['awfTariff'], $payslip['awfTariffBasis']]);

	}//end testAContractEndingWithinTwoMonthsIsChargedHighInTheRun()

	/**
	 * REQ-AWF-102: the review runs before the run reads its adjustments, so
	 * an awf-herziening it writes is settled in this run's employer charges
	 * (net pay untouched), and the payslip carries the year-to-date figures
	 * the signal rule reads.
	 *
	 * @return void
	 */
	public function testTheReviewSettlesInTheRunAndThePayslipCarriesTheYearToDateHours(): void {
		$review = $this->createMock(AwfReviewService::class);
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract(['hoursPerWeek' => 24.0])],
				'PayrollRun' => [],
				'Payslip' => [],
			],
			awfReview: $review
		);
		$review->expects($this->once())->method('review')->with('2026-06', $this->anything())->willReturnCallback(
			static function () use ($fake): array {
				$fake->rowsBySchema['PayrollAdjustment'][] = ['id' => 'adj-awf', 'employeeId' => 'emp-1', 'originalPeriod' => '2026-01', 'correctionType' => 'awf-herziening', 'correctionRef' => 'awf-herziening-early-end-x', 'status' => 'applied', 'settlementPeriod' => '2026-06', 'deltaNet' => 0.0, 'deltaGross' => 0.0, 'deltaLoonheffing' => 0.0, 'deltaWerknemersverzekeringen' => 150.00];
				return ['earlyEnd' => 1, 'extraHours' => 0, 'skipped' => []];
			}
		);
		$review->method('yearToDate')->willReturn(['paid' => 883.98, 'contract' => 624.0, 'averageHoursPerWeek' => 25, 'overrunPercent' => 41]);

		$plain = $this->service(['Employee' => [$this->employee()], 'EmploymentContract' => [$this->contract(['hoursPerWeek' => 24.0])], 'PayrollRun' => [], 'Payslip' => []])[0]->runFor('2026-06');
		$result = $service->runFor('2026-06');

		$this->assertSame(round($plain['totals']['totalEmployerCharges'] + 150.00, 2), $result['totals']['totalEmployerCharges']);
		$this->assertSame($plain['totals']['totalNet'], $result['totals']['totalNet']);
		$payslip = $this->savedFor($fake, 'Payslip')[0];
		$this->assertSame([883.98, 624.0, 25, 41], [$payslip['awfPaidHoursYearToDate'], $payslip['awfContractHoursYearToDate'], $payslip['awfAverageContractHoursPerWeek'], $payslip['awfOverrunPercentYearToDate']]);

	}//end testTheReviewSettlesInTheRunAndThePayslipCarriesTheYearToDateHours()

	/**
	 * Invoke one of the service's private helpers.
	 *
	 * @param PayrollRunService $service The service.
	 * @param string            $method  The private method.
	 * @param array<int|string, mixed> $args The arguments.
	 *
	 * @return mixed
	 */
	private function invokePrivate(PayrollRunService $service, string $method, array $args): mixed {
		$reflection = new \ReflectionMethod(PayrollRunService::class, $method);

		return $reflection->invokeArgs($service, $args);
	}//end invokePrivate()

	/**
	 * A run that cannot be created fails with the register's reason and writes no payslip.
	 *
	 * @return void
	 */
	public function testARunThatCannotBeCreatedFails(): void {
		[$service, $fake] = $this->service(['Employee' => [$this->employee()], 'EmploymentContract' => [$this->contract()], 'PayrollRun' => [], 'Payslip' => []]);
		$fake->failOn = ['PayrollRun'];

		$result = $service->runFor('2026-02');

		$this->assertSame('failed', $result['status']);
		$this->assertNull($result['runId']);
		$this->assertSame('Aanmaken van de loonrun is mislukt: register unavailable', $result['message']);
		$this->assertSame([], $fake->saved);
	}//end testARunThatCannotBeCreatedFails()

	/**
	 * Recalculating an unknown run fails without writing anything.
	 *
	 * @return void
	 */
	public function testRecalculatingAnUnknownRunFails(): void {
		[$service, $fake] = $this->service(['PayrollRun' => [['id' => 'run-1', 'period' => '2026-02', 'status' => 'draft']]]);

		$result = $service->recalculateRun('run-nope');

		$this->assertSame('failed', $result['status']);
		$this->assertSame('run-nope', $result['runId']);
		$this->assertSame('Loonrun niet gevonden.', $result['message']);
		$this->assertSame([], $fake->saved);
	}//end testRecalculatingAnUnknownRunFails()

	/**
	 * A payslip that cannot be saved fails the run, naming the employee.
	 *
	 * @return void
	 */
	public function testAPayslipThatCannotBeSavedFailsTheRun(): void {
		[$service, $fake] = $this->service(['Employee' => [$this->employee()], 'EmploymentContract' => [$this->contract()], 'PayrollRun' => [], 'Payslip' => []]);
		$fake->failOn = ['Payslip'];

		$result = $service->runFor('2026-02');

		$this->assertSame('failed', $result['status']);
		$this->assertStringStartsWith('Opslaan van de loonstrook voor', $result['message']);
		$this->assertCount(1, $this->savedFor($fake, 'PayrollRun'), 'no totals are written after the failure');
	}//end testAPayslipThatCannotBeSavedFailsTheRun()

	/**
	 * Special-rate money the reservation fold holds is listed on the outcome
	 * with the employee's name, and an end-of-year rate reserves the
	 * thirteenth month on the payslip.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-engine-shall-tax-a-special-payment-at-the-special-rate-req-rsp-001
	 */
	public function testHeldPayoutsAreListedAndTheEndOfYearReserveIsStamped(): void {
		$reservations = $this->createMock(ReservationPayoutRunService::class);
		$reservations->method('inputs')->willReturn(['period' => '2026-02']);
		$reservations->expects($this->once())->method('foldFor')->willReturn(
			[
				'specialCents' => 0,
				'annualWageReferenceCents' => 0,
				'endOfYearRate' => 0.08,
				'ikbAccruedCents' => 0,
				'untaxedCents' => 0,
				'lines' => [],
				'wkr' => [],
				'held' => [['employeeId' => 'emp-1', 'reason' => 'special-rate-unverified', 'amountCents' => 30400]],
			]
		);
		$reservations->expects($this->once())->method('write')->with(
			['period' => '2026-02'],
			$this->callback(static fn (array $paid): bool => count($paid) === 1 && $paid[0]['employeeId'] === 'emp-1')
		);
		[$service, $fake] = $this->service(
			['Employee' => [$this->employee()], 'EmploymentContract' => [$this->contract()], 'PayrollRun' => [], 'Payslip' => []],
			reservations: $reservations
		);

		$result = $service->runFor('2026-02');

		$this->assertSame('calculated', $result['status']);
		$this->assertSame([['employeeId' => 'emp-1', 'reason' => 'special-rate-unverified', 'amountCents' => 30400, 'employee' => 'Sanne de Vries']], $result['heldPayouts']);
		$payslip = $this->savedFor($fake, 'Payslip')[0];
		$this->assertArrayNotHasKey('specialPayment', $payslip);
		$this->assertGreaterThan(0.0, $payslip['eindejaarsuitkeringReserved']);
	}//end testHeldPayoutsAreListedAndTheEndOfYearReserveIsStamped()

	/**
	 * The period helpers fall back when a period is no pay period id.
	 *
	 * @return void
	 */
	public function testThePeriodHelpersFallBackOnAnUnparseablePeriod(): void {
		[$service] = $this->service();

		$this->assertFalse($this->invokePrivate($service, 'extendsWithWeek53', ['2026-2', 'ADM-001']));
		$this->assertSame(12, $this->invokePrivate($service, 'periodsPerYearOf', ['2026-2']));
		$this->assertSame('2026-02-28', $this->invokePrivate($service, 'lastDayOf', ['2026-2'])->format('Y-m-d'));
		$factor = $this->invokePrivate($service, 'periodFactorFor', [$this->employee(['startDate' => '2026-02-15']), '2026-2']);
		$this->assertSame(14, $factor->daysEmployed);
		$this->assertSame(28, $factor->daysInPeriod);
		$this->assertFalse($this->invokePrivate($service, 'isYearOne', ['not a date', '2026-02']));
		$this->assertFalse($this->invokePrivate($service, 'isYearOne', ['2026-01-01', 'garbage']));
		$this->assertTrue($this->invokePrivate($service, 'isYearOne', ['2026-01-01', '2026-02']));
	}//end testThePeriodHelpersFallBackOnAnUnparseablePeriod()

	/**
	 * Small private lookups: the time credit of one timesheet, no payslips for
	 * a run without id, no pension premium without pension inputs, and no
	 * bijtelling for a dangling asset.
	 *
	 * @return void
	 */
	public function testThePrivateLookupsAnswerTheirEmptyCases(): void {
		[$service] = $this->service(['Payslip' => [['id' => 'ps-1', 'payrollRunId' => '', 'employeeId' => 'emp-1', 'benefitEntitlementId' => 'ben-1']]]);

		$hoursPay = ['timeCredits' => [['timesheetId' => 'ts-1', 'hours' => 2.0], ['timesheetId' => 'ts-2', 'hours' => 3.5]]];
		$this->assertSame(3.5, $this->invokePrivate($service, 'creditFor', [$hoursPay, 'ts-2']));
		$this->assertSame(0.0, $this->invokePrivate($service, 'creditFor', [$hoursPay, 'ts-9']));
		$this->assertSame([], $this->invokePrivate($service, 'enginePayslipsByEmployeeId', ['']));
		$this->assertSame([], $this->invokePrivate($service, 'benefitPayslipsByEntitlementId', ['']));
		$this->assertNull($this->invokePrivate($service, 'pensionPremiumOf', [['period' => '2026-02'], ['employeeId' => 'emp-1', 'grossCents' => 100]]));
		$tables = \OCA\Humaniq\Payroll\TaxTables::load('nl-2026');
		$this->assertSame(0, $this->invokePrivate($service, 'bijtellingCentsFor', [null, $this->vehicleAssignment(), $tables, '2026-02']));
	}//end testThePrivateLookupsAnswerTheirEmptyCases()

	/**
	 * A vehicle Asset without a numeric list price adds no bijtelling, but the
	 * covering assignment is still recorded on the payslip.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/fleet-bijtelling/spec.md#REQ-FLEET-003
	 */
	public function testAVehicleWithoutAListPriceAddsNoBijtelling(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'Asset' => [$this->vehicleAsset(['listPrice' => 'onbekend'])],
				'AssetAssignment' => [$this->vehicleAssignment()],
			]
		);

		$service->runFor('2026-02');

		$payslip = $this->savedFor($fake, 'Payslip')[0];
		$this->assertSame(0.0, $payslip['bijtelling']);
		$this->assertSame('ca-1', $payslip['assetAssignmentId']);
		$this->assertSame(3800.00, $payslip['grossPay']);
	}//end testAVehicleWithoutAListPriceAddsNoBijtelling()

	/**
	 * A granted ruling with a rate that is not a positive number gives no exemption.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-003
	 */
	public function testAGrantedRulingWithoutAUsableRateGivesNoExemption(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee(['thirtyPercentRulingGranted' => true, 'thirtyPercentRulingRate' => 'n.v.t.'])],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$service->runFor('2026-02');

		$payslip = $this->savedFor($fake, 'Payslip')[0];
		$this->assertNull($payslip['thirtyPercentRulingExemption']);
		$this->assertSame(3081.17, $payslip['nettoPay']);
	}//end testAGrantedRulingWithoutAUsableRateGivesNoExemption()

	/**
	 * Applied adjustments and settled leave transactions of another period,
	 * or naming no employee, do not fold into the payslip.
	 *
	 * @return void
	 */
	public function testFoldsIgnoreOtherPeriodsAndRowsWithoutAnEmployee(): void {
		[$service, $fake] = $this->service(
			[
				'Employee' => [$this->employee()],
				'EmploymentContract' => [$this->contract()],
				'PayrollRun' => [],
				'Payslip' => [],
				'PayrollAdjustment' => [
					['id' => 'adj-1', 'employeeId' => 'emp-1', 'status' => 'applied', 'settlementPeriod' => '2026-03', 'deltaNet' => 100.00],
					['id' => 'adj-2', 'employeeId' => '  ', 'status' => 'applied', 'settlementPeriod' => '2026-02', 'deltaNet' => 100.00],
				],
				'LeaveTransaction' => [
					['id' => 'txn-1', 'employeeId' => '', 'transactionType' => 'sell', 'status' => 'settled', 'settlementPeriod' => '2026-02', 'settledAmount' => 200.00],
				],
			]
		);

		$service->runFor('2026-02');

		$payslip = $this->savedFor($fake, 'Payslip')[0];
		$this->assertNull($payslip['retroAdjustment']);
		$this->assertNull($payslip['leaveBuySell']);
		$this->assertSame(3081.17, $payslip['nettoPay']);
	}//end testFoldsIgnoreOtherPeriodsAndRowsWithoutAnEmployee()

	/**
	 * The same Loonbeslag reached through two keys counts once, and of two
	 * covering orders the one with the earliest effectiveFrom wins.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-005
	 */
	public function testTheEarliestCoveringLoonbeslagWinsAndDuplicatesCountOnce(): void {
		[$service] = $this->service();
		$later = $this->loonbeslag(['id' => 'lb-later', 'effectiveFrom' => '2026-02-01']);
		$earlier = $this->loonbeslag(['id' => 'lb-early', 'effectiveFrom' => '2025-06-01']);
		$index = [
			'emp-1' => [$later],
			'EMP-NL-0001' => [$later, $earlier],
		];

		$match = $this->invokePrivate($service, 'activeLoonbeslagFor', [$this->employee(), $index, '2026-02']);

		$this->assertSame('lb-early', $match['id']);
		$this->assertNull($this->invokePrivate($service, 'activeLoonbeslagFor', [$this->employee(), $index, '2025-01']));
	}//end testTheEarliestCoveringLoonbeslagWinsAndDuplicatesCountOnce()

}//end class
