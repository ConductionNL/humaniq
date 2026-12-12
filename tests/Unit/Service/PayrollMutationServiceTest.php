<?php

/**
 * Unit tests for PayrollMutationService.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pins the payroll-mutation-reports service contract (design.md D1-D7): the
 * design.md worked example (A changed / B left / C entered -> the exact
 * run-level deltas), the per-component integer-cents exactness of the
 * subtraction, the first-run-all-entered path, the idempotent
 * (fromRunId, toRunId) upsert, prior-run auto-resolution, and the
 * same-administration guard. Drives the service through a fake ObjectService
 * double (a fake collaborator, not a fake of the service logic under test)
 * since the real OpenRegister ObjectService is a sibling-app dependency not
 * available in this standalone suite — the `PayrollRunServiceTest` fake
 * shape.
 *
 * Verified against HEAD 2026-07-14 (PayrollMutationService class docblock):
 * Payslip's money fields are euro-denominated `number`s (2 decimals) —
 * `PayrollRunService` writes them via `euros()` (cents -> euros), NOT
 * literal integer-cents integers. So this suite's fixtures use
 * euro-denominated Payslip values (the design.md worked example's cents
 * figures, divided by 100 — same relative proportions, same worked-example
 * shape) and assert the resulting deltas in euros; the service itself still
 * does every classification/delta computation in integer cents internally
 * (converted at read time), so the assertions below also pin exactness for
 * amounts a naive float subtraction would corrupt.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-009
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayrollMutationService;
use OCA\Humaniq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Tests\Support\LegacyObjectArgs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for PayrollMutationService.
 *
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-001
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-002
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-003
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-005
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-006
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-007
 */
class PayrollMutationServiceTest extends TestCase {

	/**
	 * Build a fake ObjectService double: `findAll()` returns the seeded rows
	 * for the current schema, `saveObject()` records every write (assigning
	 * a generated id when no uuid is given) and reflects it back into the
	 * seeded rows.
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
			 * Every find() call: the one ObjectService read that leaves a `read` audit entry.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $found = [];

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

		};

	}//end fakeObjectService()

	/**
	 * Build a fully-wired PayrollMutationService plus its fake ObjectService
	 * double (for assertions on what was saved).
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
	 *
	 * @return array{0: PayrollMutationService, 1: object}
	 */
	private function service(array $rowsBySchema = []): array {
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

		return [new PayrollMutationService($container, $settings, $logger), $fake];
	}//end service()

	/**
	 * A Payslip fixture row for one employee of one run.
	 *
	 * @param string $runId The PayrollRun id.
	 * @param string $employeeId The employee id.
	 * @param float $grossPay Gross pay (euros).
	 * @param float $nettoPay Net pay (euros).
	 * @param float $loonheffing Loonheffing (euros).
	 * @param float $wnv Werknemersverzekeringen (euros).
	 * @param float $zvw Zvw (euros).
	 *
	 * @return array<string, mixed>
	 */
	private function payslip(string $runId, string $employeeId, float $grossPay, float $nettoPay, float $loonheffing, float $wnv, float $zvw): array {
		return [
			'id' => 'ps-' . $runId . '-' . $employeeId,
			'payrollRunId' => $runId,
			'employeeId' => $employeeId,
			'grossPay' => $grossPay,
			'nettoPay' => $nettoPay,
			'loonheffing' => $loonheffing,
			'werknemersverzekeringen' => $wnv,
			'zvw' => $zvw,
		];

	}//end payslip()

	/**
	 * A mutation report reads both runs' payslips as lists, never one object at a
	 * time, so it leaves no `read` audit entry for the employees it compares
	 * (record-history-on-every-detail-page REQ-RAH-001, design D5).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/record-audit-history/spec.md#requirement-every-read-and-every-change-of-a-humaniq-record-shall-be-recorded-in-openregisters-audit-trail-req-rah-001
	 */
	public function testADiffMakesNoSingleObjectReadsThatWouldBeAudited(): void {
		[$service, $fake] = $this->service(
			[
				'PayrollRun' => [
					['id' => 'run-feb', 'period' => '2026-02', 'administrationId' => 'ADM-001'],
					['id' => 'run-mar', 'period' => '2026-03', 'administrationId' => 'ADM-001'],
				],
				'Payslip' => [
					$this->payslip('run-feb', 'emp-a', 3800.00, 3081.17, 718.83, 419.14, 231.80),
					$this->payslip('run-mar', 'emp-a', 4000.00, 3220.00, 780.00, 440.00, 240.00),
				],
			]
		);

		$outcome = $service->diff('run-mar', 'run-feb');

		$this->assertSame('ok', $outcome['status']);
		$this->assertSame([], $fake->found);
	}//end testADiffMakesNoSingleObjectReadsThatWouldBeAudited()

	/**
	 * payroll-mutation-lineage REQ-PML-003 "The mutation report names the
	 * cause": an employee whose only difference is an applied raise lists the
	 * salary line with the raise as its cause; an employee whose payslips
	 * have no lines gets `causes: null`; an unchanged employee gets none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-payroll-mutation-lineage/tasks.md#task-2.5
	 */
	public function testAChangedEmployeeListsTheRaiseAsItsCause(): void {
		[$service] = $this->service(
			[
				'PayrollRun' => [
					['id' => 'run-jun', 'period' => '2026-06', 'administrationId' => 'ADM-001'],
					['id' => 'run-jul', 'period' => '2026-07', 'administrationId' => 'ADM-001'],
				],
				'Payslip' => [
					$this->payslip('run-jun', 'emp-a', 3800.00, 3081.17, 718.83, 419.14, 231.80),
					$this->payslip('run-jul', 'emp-a', 3876.00, 3132.40, 743.60, 427.53, 236.44),
					$this->payslip('run-jun', 'emp-b', 2500.00, 2100.00, 300.00, 250.00, 150.00),
					$this->payslip('run-jul', 'emp-b', 2600.00, 2180.00, 320.00, 260.00, 156.00),
				],
				'PayslipLine' => [
					['id' => 'l1', 'payslipId' => 'ps-run-jun-emp-a', 'component' => 'salary', 'amount' => 3800.00, 'sourceSchema' => 'Employee', 'sourceId' => 'emp-a', 'sourceKind' => 'record-edit'],
					['id' => 'l2', 'payslipId' => 'ps-run-jul-emp-a', 'component' => 'salary', 'amount' => 3876.00, 'sourceSchema' => 'CompAdjustment', 'sourceId' => 'raise-1', 'sourceKind' => 'raise'],
				],
			]
		);

		$lines = $service->diff('run-jul', 'run-jun')['report']['lines'];
		$byEmployee = array_column($lines, null, 'employeeId');

		$this->assertSame(
			[
				['change' => 'new', 'component' => 'salary', 'sourceSchema' => 'CompAdjustment', 'sourceId' => 'raise-1', 'sourceKind' => 'raise', 'amountBefore' => null, 'amountAfter' => 3876.0],
				['change' => 'gone', 'component' => 'salary', 'sourceSchema' => 'Employee', 'sourceId' => 'emp-a', 'sourceKind' => 'record-edit', 'amountBefore' => 3800.0, 'amountAfter' => null],
			],
			$byEmployee['emp-a']['causes']
		);
		$this->assertArrayHasKey('causes', $byEmployee['emp-b']);
		$this->assertNull($byEmployee['emp-b']['causes'], 'Payslips without lines: the causes are unknown, not empty.');

	}//end testAChangedEmployeeListsTheRaiseAsItsCause()

	/**
	 * The design.md worked example, scaled to euros (each cents figure / 100
	 * — same worked-example shape, real Payslip storage unit).
	 *
	 * @return void
	 */
	public function testWorkedExampleRollsUpToExpectedRunLevelDeltas(): void {
		[$service] = $this->service(
			[
				'PayrollRun' => [
					['id' => 'run-feb', 'period' => '2026-02', 'administrationId' => 'ADM-001'],
					['id' => 'run-mar', 'period' => '2026-03', 'administrationId' => 'ADM-001'],
				],
				'Payslip' => [
					// From (2026-02): A + B.
					$this->payslip('run-feb', 'emp-a', 3800.00, 3081.17, 718.83, 419.14, 231.80),
					$this->payslip('run-feb', 'emp-b', 2500.00, 2100.00, 300.00, 250.00, 150.00),
					// To (2026-03): A (raise) + C (B left, C joined).
					$this->payslip('run-mar', 'emp-a', 4000.00, 3220.00, 780.00, 440.00, 240.00),
					$this->payslip('run-mar', 'emp-c', 3000.00, 2400.00, 420.00, 300.00, 180.00),
				],
			]
		);

		$outcome = $service->diff('run-mar', 'run-feb');
		$this->assertSame('ok', $outcome['status']);
		$report = $outcome['report'];

		$this->assertSame('run-feb', $report['fromRunId']);
		$this->assertSame('run-mar', $report['toRunId']);
		$this->assertSame('2026-02', $report['fromPeriod']);
		$this->assertSame('2026-03', $report['toPeriod']);
		$this->assertSame('ADM-001', $report['administrationId']);

		$this->assertSame(1, $report['enteredCount']);
		$this->assertSame(1, $report['leftCount']);
		$this->assertSame(1, $report['changedCount']);
		$this->assertSame(0, $report['unchangedCount']);

		$this->assertSame(700.00, $report['grossDelta']);
		$this->assertSame(438.83, $report['netDelta']);
		$this->assertSame(181.17, $report['loonheffingDelta']);
		$this->assertSame(109.06, $report['employerCostDelta']);
		$this->assertSame(809.06, $report['totalWageCostDelta']);

		$byEmployee = [];
		foreach ($report['lines'] as $line) {
			$byEmployee[$line['employeeId']] = $line;
		}

		$this->assertSame('changed', $byEmployee['emp-a']['classification']);
		$this->assertSame(200.00, $byEmployee['emp-a']['grossPayDelta']);
		$this->assertSame(138.83, $byEmployee['emp-a']['nettoPayDelta']);
		$this->assertSame(61.17, $byEmployee['emp-a']['loonheffingDelta']);
		$this->assertSame(29.06, $byEmployee['emp-a']['employerCostDelta']);

		$this->assertSame('left', $byEmployee['emp-b']['classification']);
		$this->assertSame(-2500.00, $byEmployee['emp-b']['grossPayDelta']);
		$this->assertSame(-2100.00, $byEmployee['emp-b']['nettoPayDelta']);
		$this->assertSame(-300.00, $byEmployee['emp-b']['loonheffingDelta']);
		$this->assertSame(-400.00, $byEmployee['emp-b']['employerCostDelta']);

		$this->assertSame('entered', $byEmployee['emp-c']['classification']);
		$this->assertSame(0.0, $byEmployee['emp-c']['grossPayBefore']);
		$this->assertSame(3000.00, $byEmployee['emp-c']['grossPayDelta']);
		$this->assertSame(2400.00, $byEmployee['emp-c']['nettoPayDelta']);
		$this->assertSame(420.00, $byEmployee['emp-c']['loonheffingDelta']);
		$this->assertSame(480.00, $byEmployee['emp-c']['employerCostDelta']);

	}//end testWorkedExampleRollsUpToExpectedRunLevelDeltas()

	/**
	 * @return void
	 */
	public function testPerComponentDeltaIsExactCentsNotFloatDrift(): void {
		[$service] = $this->service(
			[
				'PayrollRun' => [
					['id' => 'run-1', 'period' => '2026-01', 'administrationId' => 'ADM-001'],
					['id' => 'run-2', 'period' => '2026-02', 'administrationId' => 'ADM-001'],
				],
				'Payslip' => [
					// 10.10 -> 10.20 is exactly +0.10 in cents; a naive float
					// subtraction of these exact literals is also fine in
					// isolation, but chained through many employees and
					// components float error compounds — the service must
					// still land on the exact cents figure.
					$this->payslip('run-1', 'emp-x', 10.10, 10.10, 10.10, 5.05, 5.05),
					$this->payslip('run-2', 'emp-x', 10.20, 10.20, 10.20, 5.10, 5.10),
				],
			]
		);

		$outcome = $service->diff('run-2', 'run-1');
		$report = $outcome['report'];

		$this->assertSame(0.10, $report['grossDelta']);
		$this->assertSame(0.10, $report['netDelta']);
		$this->assertSame(0.10, $report['loonheffingDelta']);
		$this->assertSame(0.10, $report['employerCostDelta']);
		$this->assertSame('changed', $report['lines'][0]['classification']);
		$this->assertSame(0.10, $report['lines'][0]['grossPayDelta']);

	}//end testPerComponentDeltaIsExactCentsNotFloatDrift()

	/**
	 * design.md D5: a first run (no prior period) classifies every employee
	 * `entered` with `before = 0`, and the run-level deltas equal the `to`
	 * run's own totals.
	 *
	 * @return void
	 */
	public function testFirstRunHasEveryEmployeeEnteredWithZeroBaseline(): void {
		[$service] = $this->service(
			[
				'PayrollRun' => [
					['id' => 'run-first', 'period' => '2026-01', 'administrationId' => 'ADM-050'],
				],
				'Payslip' => [
					$this->payslip('run-first', 'emp-a', 3000.00, 2500.00, 400.00, 300.00, 100.00),
					$this->payslip('run-first', 'emp-b', 2000.00, 1700.00, 250.00, 200.00, 80.00),
				],
			]
		);

		// No --from given, and no earlier period for ADM-050 exists -> auto-resolution finds none.
		$outcome = $service->diff('run-first');
		$this->assertSame('ok', $outcome['status']);
		$report = $outcome['report'];

		$this->assertNull($report['fromRunId']);
		$this->assertNull($report['fromPeriod']);
		$this->assertSame(2, $report['enteredCount']);
		$this->assertSame(0, $report['leftCount']);
		$this->assertSame(0, $report['changedCount']);
		$this->assertSame(0, $report['unchangedCount']);

		foreach ($report['lines'] as $line) {
			$this->assertSame('entered', $line['classification']);
			$this->assertSame(0.0, $line['grossPayBefore']);
			$this->assertSame(0.0, $line['nettoPayBefore']);
			$this->assertSame(0.0, $line['loonheffingBefore']);
			$this->assertSame(0.0, $line['employerCostBefore']);
		}

		// Run-level deltas equal the to-run's own totals (5000 gross, 4200 net, 650 loonheffing, 680 employer cost).
		$this->assertSame(5000.00, $report['grossDelta']);
		$this->assertSame(4200.00, $report['netDelta']);
		$this->assertSame(650.00, $report['loonheffingDelta']);
		$this->assertSame(680.00, $report['employerCostDelta']);
		$this->assertSame(5680.00, $report['totalWageCostDelta']);

	}//end testFirstRunHasEveryEmployeeEnteredWithZeroBaseline()

	/**
	 * design.md D6: `--to` alone resolves the closest earlier period of the
	 * SAME administration, skipping a closer period belonging to a different
	 * administration.
	 *
	 * @return void
	 */
	public function testAutoResolvesClosestPriorPeriodOfSameAdministration(): void {
		[$service] = $this->service(
			[
				'PayrollRun' => [
					['id' => 'run-jan', 'period' => '2026-01', 'administrationId' => 'ADM-001'],
					['id' => 'run-feb-other', 'period' => '2026-02', 'administrationId' => 'ADM-099'],
					['id' => 'run-mar', 'period' => '2026-03', 'administrationId' => 'ADM-001'],
				],
				'Payslip' => [
					$this->payslip('run-jan', 'emp-a', 3000.00, 2500.00, 400.00, 300.00, 100.00),
					$this->payslip('run-mar', 'emp-a', 3000.00, 2500.00, 400.00, 300.00, 100.00),
				],
			]
		);

		$outcome = $service->diff('run-mar');
		$this->assertSame('ok', $outcome['status']);
		$this->assertSame('run-jan', $outcome['report']['fromRunId'], 'The closer 2026-02 run of a DIFFERENT administration must be skipped.');
		$this->assertSame('unchanged', $outcome['report']['lines'][0]['classification']);

	}//end testAutoResolvesClosestPriorPeriodOfSameAdministration()

	/**
	 * design.md D4: a cross-administration pair is refused, not silently
	 * diffed.
	 *
	 * @return void
	 */
	public function testCrossAdministrationPairIsRefused(): void {
		[$service] = $this->service(
			[
				'PayrollRun' => [
					['id' => 'run-1', 'period' => '2026-01', 'administrationId' => 'ADM-001'],
					['id' => 'run-2', 'period' => '2026-01', 'administrationId' => 'ADM-099'],
				],
				'Payslip' => [],
			]
		);

		$outcome = $service->diff('run-2', 'run-1');
		$this->assertSame('failed', $outcome['status']);
		$this->assertNull($outcome['report']);
		$this->assertNotSame('', $outcome['message']);

	}//end testCrossAdministrationPairIsRefused()

	/**
	 * design.md D7: regenerating the same (fromRunId, toRunId) pair upserts
	 * the existing PayrollMutationReport in place — never a duplicate.
	 *
	 * @return void
	 */
	public function testPersistIsIdempotentPerRunPair(): void {
		[$service, $fake] = $this->service(
			[
				'PayrollRun' => [
					['id' => 'run-1', 'period' => '2026-01', 'administrationId' => 'ADM-001'],
					['id' => 'run-2', 'period' => '2026-02', 'administrationId' => 'ADM-001'],
				],
				'Payslip' => [
					$this->payslip('run-1', 'emp-a', 3000.00, 2500.00, 400.00, 300.00, 100.00),
					$this->payslip('run-2', 'emp-a', 3100.00, 2600.00, 420.00, 310.00, 110.00),
				],
				'PayrollMutationReport' => [],
			]
		);

		$outcome1 = $service->diff('run-2', 'run-1');
		$persist1 = $service->persist($outcome1['report']);
		$this->assertSame('ok', $persist1['status']);
		$firstId = $persist1['reportId'];

		$outcome2 = $service->diff('run-2', 'run-1');
		$persist2 = $service->persist($outcome2['report']);
		$this->assertSame('ok', $persist2['status']);

		$this->assertSame($firstId, $persist2['reportId'], 'Regenerating the same pair must update the SAME report id.');

		$reports = ($fake->rowsBySchema['PayrollMutationReport'] ?? []);
		$this->assertCount(1, $reports, 'Regenerating the same pair must never create a second PayrollMutationReport.');
		$this->assertSame('run-1', $reports[0]['fromRunId']);
		$this->assertSame('run-2', $reports[0]['toRunId']);

	}//end testPersistIsIdempotentPerRunPair()

	/**
	 * Characterisation of the whole report: key order, lines sorted by
	 * employeeId with every component's before/after/delta, all four
	 * classifications and the run-level roll-up.
	 *
	 * @return void
	 */
	public function testReportShapeCoversEveryClassification(): void {
		[$service] = $this->service(
			[
				'PayrollRun' => [
					['id' => 'run-feb', 'period' => '2026-02', 'administrationId' => 'ADM-001'],
					['id' => 'run-mar', 'period' => '2026-03', 'administrationId' => 'ADM-001'],
				],
				'Payslip' => [
					$this->payslip('run-feb', 'emp-d', 100.00, 80.00, 20.00, 5.00, 5.00),
					$this->payslip('run-feb', 'emp-b', 200.00, 150.00, 50.00, 10.00, 10.00),
					$this->payslip('run-feb', 'emp-a', 300.00, 250.00, 50.00, 20.00, 10.00),
					$this->payslip('run-mar', 'emp-a', 310.00, 255.00, 55.00, 20.00, 11.00),
					$this->payslip('run-mar', 'emp-d', 100.00, 80.00, 20.00, 5.00, 5.00),
					$this->payslip('run-mar', 'emp-c', 50.00, 40.00, 10.00, 2.50, 2.50),
				],
			]
		);

		$report = $service->diff('run-mar', 'run-feb')['report'];

		self::assertSame(
			[
				'fromRunId' => 'run-feb',
				'toRunId' => 'run-mar',
				'fromPeriod' => '2026-02',
				'toPeriod' => '2026-03',
				'administrationId' => 'ADM-001',
				'enteredCount' => 1,
				'leftCount' => 1,
				'changedCount' => 1,
				'unchangedCount' => 1,
				'grossDelta' => -140.0,
				'netDelta' => -105.0,
				'loonheffingDelta' => -35.0,
				'employerCostDelta' => -14.0,
				'totalWageCostDelta' => -154.0,
				'lines' => [
					[
						'employeeId' => 'emp-a',
						'classification' => 'changed',
						'grossPayBefore' => 300.0, 'grossPayAfter' => 310.0, 'grossPayDelta' => 10.0,
						'nettoPayBefore' => 250.0, 'nettoPayAfter' => 255.0, 'nettoPayDelta' => 5.0,
						'loonheffingBefore' => 50.0, 'loonheffingAfter' => 55.0, 'loonheffingDelta' => 5.0,
						'employerCostBefore' => 30.0, 'employerCostAfter' => 31.0, 'employerCostDelta' => 1.0,
						// payroll-mutation-lineage D5: payslips without lines leave the causes unknown.
						'causes' => null,
					],
					[
						'employeeId' => 'emp-b',
						'classification' => 'left',
						'grossPayBefore' => 200.0, 'grossPayAfter' => 0.0, 'grossPayDelta' => -200.0,
						'nettoPayBefore' => 150.0, 'nettoPayAfter' => 0.0, 'nettoPayDelta' => -150.0,
						'loonheffingBefore' => 50.0, 'loonheffingAfter' => 0.0, 'loonheffingDelta' => -50.0,
						'employerCostBefore' => 20.0, 'employerCostAfter' => 0.0, 'employerCostDelta' => -20.0,
					],
					[
						'employeeId' => 'emp-c',
						'classification' => 'entered',
						'grossPayBefore' => 0.0, 'grossPayAfter' => 50.0, 'grossPayDelta' => 50.0,
						'nettoPayBefore' => 0.0, 'nettoPayAfter' => 40.0, 'nettoPayDelta' => 40.0,
						'loonheffingBefore' => 0.0, 'loonheffingAfter' => 10.0, 'loonheffingDelta' => 10.0,
						'employerCostBefore' => 0.0, 'employerCostAfter' => 5.0, 'employerCostDelta' => 5.0,
					],
					[
						'employeeId' => 'emp-d',
						'classification' => 'unchanged',
						'grossPayBefore' => 100.0, 'grossPayAfter' => 100.0, 'grossPayDelta' => 0.0,
						'nettoPayBefore' => 80.0, 'nettoPayAfter' => 80.0, 'nettoPayDelta' => 0.0,
						'loonheffingBefore' => 20.0, 'loonheffingAfter' => 20.0, 'loonheffingDelta' => 0.0,
						'employerCostBefore' => 10.0, 'employerCostAfter' => 10.0, 'employerCostDelta' => 0.0,
					],
				],
			],
			$report
		);

	}//end testReportShapeCoversEveryClassification()

	/**
	 * Characterisation of the prior-run resolution: the latest strictly
	 * earlier period of the same administration wins, the first such run on
	 * a tie; other administrations, blank periods and later periods never.
	 *
	 * @return void
	 */
	public function testPriorRunIsTheFirstLatestEarlierRunOfTheAdministration(): void {
		[$service] = $this->service(
			[
				'PayrollRun' => [
					['id' => 'run-1', 'period' => '2026-01', 'administrationId' => 'ADM-001'],
					['id' => 'run-2', 'period' => '2026-02', 'administrationId' => 'ADM-002'],
					['id' => 'run-3', 'period' => '', 'administrationId' => 'ADM-001'],
					['id' => 'run-4', 'period' => '2026-02', 'administrationId' => 'ADM-001'],
					['id' => 'run-5', 'period' => '2026-02', 'administrationId' => 'ADM-001'],
					['id' => 'run-6', 'period' => '2026-04', 'administrationId' => 'ADM-001'],
					['id' => 'run-7', 'period' => '2026-03', 'administrationId' => 'ADM-001'],
				],
			]
		);

		self::assertSame('run-4', $service->diff('run-7')['report']['fromRunId']);
		self::assertSame('run-4', $service->diff('run-7', '  ')['report']['fromRunId']);
		self::assertNull($service->diff('run-1')['report']['fromRunId']);

	}//end testPriorRunIsTheFirstLatestEarlierRunOfTheAdministration()

	/**
	 * A blank toRunId, or a toRunId or fromRunId the register does not hold, fails with a message.
	 *
	 * @return void
	 */
	public function testMissingOrUnknownRunIdsFail(): void {
		[$service] = $this->service(
			[
				'PayrollRun' => [['id' => 'run-1', 'period' => '2026-01', 'administrationId' => 'ADM-001']],
				'Payslip' => [],
			]
		);

		$this->assertSame(['status' => 'failed', 'message' => 'toRunId is verplicht.', 'report' => null], $service->diff('  '));
		$this->assertSame(['status' => 'failed', 'message' => 'Loonrun "run-9" niet gevonden.', 'report' => null], $service->diff(' run-9 '));
		$this->assertSame(['status' => 'failed', 'message' => 'Loonrun "run-0" niet gevonden.', 'report' => null], $service->diff('run-1', ' run-0 '));

	}//end testMissingOrUnknownRunIdsFail()

	/**
	 * A failed save is logged and reported, without a report id.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsLoggedAndReportedWithoutAnId(): void {
		$objects = new class {
			/**
			 * @param string $register Register slug.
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
				return $this;
			}//end setSchema()

			/**
			 * @param array<string, mixed> $options Query options.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $options = []): array {
				return [];
			}//end findAll()

			/**
			 * @param mixed ...$args The call's arguments.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(mixed ...$args): array {
				throw new \RuntimeException('register read-only');
			}//end saveObject()
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with('PayrollMutationService: kon PayrollMutationReport niet opslaan: register read-only');

		$outcome = (new PayrollMutationService($container, $settings, $logger))->persist(['fromRunId' => null, 'toRunId' => 'run-1']);

		$this->assertSame(
			['status' => 'failed', 'message' => 'Opslaan van het mutatierapport is mislukt: register read-only', 'reportId' => null],
			$outcome
		);

	}//end testAFailedSaveIsLoggedAndReportedWithoutAnId()

	/**
	 * A payslip without an employee is left out of the diff.
	 *
	 * @return void
	 */
	public function testAPayslipWithoutAnEmployeeIsLeftOut(): void {
		$orphan = $this->payslip('run-1', 'emp-x', 999.0, 1.0, 1.0, 1.0, 1.0);
		$orphan['employeeId'] = '';
		[$service] = $this->service(
			[
				'PayrollRun' => [['id' => 'run-1', 'period' => '2026-01', 'administrationId' => 'ADM-001']],
				'Payslip' => [
					$this->payslip('run-1', 'emp-1', 3000.0, 2100.0, 600.0, 200.0, 100.0),
					$orphan,
				],
			]
		);

		$report = $service->diff('run-1')['report'];

		$this->assertSame(1, $report['enteredCount']);
		$this->assertSame(['emp-1'], array_column($report['lines'], 'employeeId'));

	}//end testAPayslipWithoutAnEmployeeIsLeftOut()

	/**
	 * The per-employee lookups answer nothing for a blank run id, without reading payslips.
	 *
	 * @return void
	 */
	public function testPerEmployeeLookupsAreEmptyForABlankRunId(): void {
		[$service] = $this->service(['Payslip' => [$this->payslip('', 'emp-1', 1.0, 1.0, 1.0, 1.0, 1.0)]]);

		$this->assertSame([], (new \ReflectionMethod($service, 'payslipIdsByEmployee'))->invoke($service, ''));
		$this->assertSame([], (new \ReflectionMethod($service, 'payslipCentsByEmployee'))->invoke($service, ''));

	}//end testPerEmployeeLookupsAreEmptyForABlankRunId()
}//end class
