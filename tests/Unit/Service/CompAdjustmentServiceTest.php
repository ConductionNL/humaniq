<?php

/**
 * Unit tests for CompAdjustmentService.
 *
 * Pins the comp-cycles effective-dating write contract (design.md D5): an
 * approved, due, within-band adjustment writes the converted
 * Employee.grossMonthlySalary (cents -> euros) and drives the adjustment to
 * effective; non-approved, not-yet-due, and out-of-band adjustments are
 * refused and write nothing; an already-effective adjustment is an
 * idempotent no-op; dry-run evaluates without writing. Drives the service
 * through a fake ObjectService double (a fake collaborator, not a fake of
 * the service logic under test) since the real OpenRegister ObjectService is
 * a sibling-app dependency not available in this standalone suite.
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
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CompAdjustmentService;
use OCA\Humaniq\Service\CompBandValidator;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for CompAdjustmentService.
 *
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
 */
class CompAdjustmentServiceTest extends TestCase {

	/**
	 * Build a fake ObjectService double supporting the subset
	 * CompAdjustmentService uses: `find()` by id/schema, `setSchema()` +
	 * `findAll()`, and `saveObject()` (recording every write and reflecting
	 * it back into the seeded rows).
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
			 * The marker the service writes under, to record whether a save
			 * ran as humaniq's own apply step.
			 *
			 * @var InternalWriteMarker|null
			 */
			public ?InternalWriteMarker $marker = null;

			/**
			 * Schemas whose saveObject() throws, keyed to the message.
			 *
			 * @var array<string, string>
			 */
			public array $failSave = [];

			/**
			 * Schemas whose find() throws, keyed to the message.
			 *
			 * @var array<string, string>
			 */
			public array $failFind = [];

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
			 * @param string $id Object id.
			 * @param string $register Register slug (unused by the fake).
			 * @param string $schema Schema name.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				if (isset($this->failFind[$schema]) === true) {
					throw new \RuntimeException($this->failFind[$schema]);
				}

				foreach (($this->rowsBySchema[$schema] ?? []) as $row) {
					if ((string)($row['id'] ?? '') === $id) {
						return $row;
					}
				}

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
				if (isset($this->failSave[$targetSchema]) === true) {
					throw new \RuntimeException($this->failSave[$targetSchema]);
				}

				$id = ($uuid ?? (string)($object['id'] ?? ''));
				$saved = array_merge($object, ['id' => $id]);

				$this->saved[] = ['schema' => $targetSchema, 'object' => $saved, 'internal' => $this->marker?->isInternal() === true];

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
	 * Build a fully-wired CompAdjustmentService plus its fake ObjectService
	 * double (for assertions on what was saved).
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
	 *
	 * @return array{0: CompAdjustmentService, 1: object}
	 */
	private function service(array $rowsBySchema = [], ?LoggerInterface $logger = null): array {
		$fake = $this->fakeObjectService($rowsBySchema);

		$container = $this->createMock(ContainerInterface::class);
		$fake->marker = new InternalWriteMarker();
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => $id === InternalWriteMarker::class ? $fake->marker : $fake
		);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		// objectService() now establishes availability first (ADR-083). A bare
		// createMock() answers a bool method with false, so without this the
		// guard trips and the test fails on a missing app, not on its subject.
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		$logger = ($logger ?? $this->createMock(LoggerInterface::class));

		return [new CompAdjustmentService($container, $settings, $logger, new CompBandValidator()), $fake];
	}//end service()

	/**
	 * The standard fixture: one employee at 3300.00 euro, one band
	 * [300000, 420000] cents, one approved+due adjustment proposing 360000
	 * cents.
	 *
	 * @param array<string, mixed> $adjustmentOverrides Fields to override on the CompAdjustment.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function fixture(array $adjustmentOverrides = []): array {
		$adjustment = array_merge(
			[
				'id' => 'adj-1',
				'cycleId' => 'cycle-1',
				'employeeId' => 'emp-1',
				'contractId' => 'contract-1',
				'currentSalary' => 330000,
				'proposedSalary' => 360000,
				'targetBandId' => 'band-a',
				'effectiveDate' => gmdate('Y-m-d'),
				'status' => 'approved',
				'proposedBy' => 'alice',
				'approvedBy' => 'bob',
				'rationale' => 'Jaarlijkse aanpassing',
				'appliedAt' => null,
			],
			$adjustmentOverrides
		);

		return [
			'Employee' => [
				['id' => 'emp-1', 'grossMonthlySalary' => 3300.00],
			],
			'SalaryBand' => [
				['id' => 'band-a', 'minSalary' => 300000, 'maxSalary' => 420000],
			],
			'CompAdjustment' => [$adjustment],
		];

	}//end fixture()

	/**
	 * An approved, due, within-band adjustment writes the converted
	 * grossMonthlySalary (cents -> euros) onto the Employee, stamps
	 * appliedAt, and becomes effective.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
	 */
	public function testApprovedDueWithinBandWritesSalaryAndBecomesEffective(): void {
		[$service, $fake] = $this->service($this->fixture());

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('applied', $result['status']);
		$this->assertSame('emp-1', $result['employeeId']);
		$this->assertSame(3600.00, $result['newGrossMonthlySalary']);

		$employeeSaves = array_values(array_filter($fake->saved, static fn (array $s): bool => $s['schema'] === 'Employee'));
		$this->assertCount(1, $employeeSaves);
		$this->assertSame(3600.00, $employeeSaves[0]['object']['grossMonthlySalary']);

		$adjustmentSaves = array_values(array_filter($fake->saved, static fn (array $s): bool => $s['schema'] === 'CompAdjustment'));
		$this->assertCount(1, $adjustmentSaves);
		$this->assertSame('effective', $adjustmentSaves[0]['object']['status']);
		$this->assertNotNull($adjustmentSaves[0]['object']['appliedAt']);

	}//end testApprovedDueWithinBandWritesSalaryAndBecomesEffective()

	/**
	 * The salary write runs as humaniq's own apply step, so the guarded-field
	 * listener lets it through: the approved adjustment is the salary
	 * approval. The adjustment's own save is an ordinary write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-004
	 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-002
	 */
	public function testTheSalaryWriteRunsAsTheInternalApplyStep(): void {
		[$service, $fake] = $this->service($this->fixture());

		$this->assertSame('applied', $service->effectuateOne('adj-1')['status']);

		$bySchema = [];
		foreach ($fake->saved as $save) {
			$bySchema[$save['schema']] = $save['internal'];
		}

		$this->assertTrue($bySchema['Employee']);
		$this->assertFalse($bySchema['CompAdjustment']);
		$this->assertFalse($fake->marker->isInternal());

	}//end testTheSalaryWriteRunsAsTheInternalApplyStep()

	/**
	 * A step effectuation sets the contract's salaryStep to toStep and moves
	 * its stepDate one year on, next to the salary write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-004
	 */
	public function testAStepEffectuationMovesTheStepAndTheStepDate(): void {
		$rows = $this->fixture(['adjustmentKind' => 'step-increase', 'fromStep' => 2, 'toStep' => 3]);
		$rows['EmploymentContract'] = [
			['id' => 'contract-1', 'employeeId' => 'emp-1', 'hourlyWage' => 21.15, 'salaryBandId' => 'band-a', 'salaryStep' => 2, 'stepDate' => '2026-03-01'],
		];
		[$service, $fake] = $this->service($rows);

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('applied', $result['status']);
		$contractSaves = array_values(array_filter($fake->saved, static fn (array $s): bool => $s['schema'] === 'EmploymentContract'));
		$this->assertCount(1, $contractSaves);
		$this->assertSame(3, $contractSaves[0]['object']['salaryStep']);
		$this->assertSame('2027-03-01', $contractSaves[0]['object']['stepDate']);
		$this->assertSame(21.15, $contractSaves[0]['object']['hourlyWage'], 'A step change leaves the hourly wage alone when none is proposed.');
		$this->assertSame(3, $result['newSalaryStep']);

	}//end testAStepEffectuationMovesTheStepAndTheStepDate()

	/**
	 * A collective percentage raise also writes the contract's hourly wage.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-003
	 */
	public function testAnHourlyRaiseIsWrittenOntoTheContract(): void {
		$rows = $this->fixture(['adjustmentKind' => 'collective', 'proposedHourlyWage' => 24.85, 'targetBandId' => null]);
		$rows['EmploymentContract'] = [
			['id' => 'contract-1', 'employeeId' => 'emp-1', 'hourlyWage' => 24.36],
		];
		[$service, $fake] = $this->service($rows);

		$preview = $service->effectuateCycle('cycle-1', null, true);
		$this->assertSame(24.85, $preview[0]['newHourlyWage'], 'The preview names the hourly wage it will write.');
		$this->assertSame([], $fake->saved);

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('applied', $result['status']);
		$contractSaves = array_values(array_filter($fake->saved, static fn (array $s): bool => $s['schema'] === 'EmploymentContract'));
		$this->assertCount(1, $contractSaves);
		$this->assertSame(24.85, $contractSaves[0]['object']['hourlyWage']);
		$this->assertArrayNotHasKey('salaryStep', $contractSaves[0]['object']);

	}//end testAnHourlyRaiseIsWrittenOntoTheContract()

	/**
	 * An adjustment that is neither a step nor an hourly change leaves the
	 * contract alone, as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-003
	 */
	public function testAPlainRaiseDoesNotTouchTheContract(): void {
		[$service, $fake] = $this->service($this->fixture());

		$service->effectuateOne('adj-1');

		$this->assertSame([], array_values(array_filter($fake->saved, static fn (array $s): bool => $s['schema'] === 'EmploymentContract')));

	}//end testAPlainRaiseDoesNotTouchTheContract()

	/**
	 * A non-approved adjustment (e.g. still `proposed`) is refused and
	 * writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
	 */
	public function testNonApprovedAdjustmentRefusedWritesNothing(): void {
		[$service, $fake] = $this->service($this->fixture(['status' => 'proposed']));

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('refused-not-approved', $result['status']);
		$this->assertSame([], $fake->saved);

	}//end testNonApprovedAdjustmentRefusedWritesNothing()

	/**
	 * A future-dated (not-yet-due) approved adjustment is refused and writes
	 * nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
	 */
	public function testNotYetDueAdjustmentRefusedWritesNothing(): void {
		$tomorrow = gmdate('Y-m-d', (strtotime('today') + 86400));
		[$service, $fake] = $this->service($this->fixture(['effectiveDate' => $tomorrow]));

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('refused-not-due', $result['status']);
		$this->assertSame([], $fake->saved);

	}//end testNotYetDueAdjustmentRefusedWritesNothing()

	/**
	 * A proposedSalary outside the target band's range is refused and writes
	 * nothing (REQ-COMP-007, enforced belt-and-braces inside the service
	 * itself, not only the corpus CheckProvider).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-007
	 */
	public function testOutOfBandAdjustmentRefusedWritesNothing(): void {
		[$service, $fake] = $this->service($this->fixture(['proposedSalary' => 900000]));

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('refused-out-of-band', $result['status']);
		$this->assertSame([], $fake->saved);

	}//end testOutOfBandAdjustmentRefusedWritesNothing()

	/**
	 * A band-less adjustment (targetBandId null) is not checked against any
	 * band and still applies (the vacuous precedent).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-007
	 */
	public function testBandLessAdjustmentApplies(): void {
		[$service] = $this->service($this->fixture(['targetBandId' => null, 'proposedSalary' => 999999]));

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('applied', $result['status']);

	}//end testBandLessAdjustmentApplies()

	/**
	 * Re-running effectuation on an already-effective adjustment is an
	 * idempotent no-op: the outcome reports a skip and nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
	 */
	public function testAlreadyEffectiveAdjustmentIsIdempotentNoOp(): void {
		[$service, $fake] = $this->service($this->fixture(['status' => 'effective']));

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('already-effective', $result['status']);
		$this->assertSame([], $fake->saved);

	}//end testAlreadyEffectiveAdjustmentIsIdempotentNoOp()

	/**
	 * Dry-run evaluates the same predicate but writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
	 */
	public function testDryRunEvaluatesWithoutWriting(): void {
		[$service, $fake] = $this->service($this->fixture());

		$outcomes = $service->effectuateCycle('cycle-1', null, true);

		$this->assertCount(1, $outcomes);
		$this->assertSame('would-apply', $outcomes[0]['status']);
		$this->assertSame([], $fake->saved);

	}//end testDryRunEvaluatesWithoutWriting()

	/**
	 * effectuateCycle() batches every adjustment in the cycle, applying the
	 * due one and refusing the not-yet-due one, one outcome per adjustment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
	 */
	public function testEffectuateCycleBatchesEveryAdjustmentInTheCycle(): void {
		$tomorrow = gmdate('Y-m-d', (strtotime('today') + 86400));

		$rows = $this->fixture();
		$rows['CompAdjustment'][] = [
			'id' => 'adj-2',
			'cycleId' => 'cycle-1',
			'employeeId' => 'emp-1',
			'contractId' => 'contract-1',
			'proposedSalary' => 400000,
			'targetBandId' => 'band-a',
			'effectiveDate' => $tomorrow,
			'status' => 'approved',
			'proposedBy' => 'alice',
		];

		[$service] = $this->service($rows);

		$outcomes = $service->effectuateCycle('cycle-1');

		$this->assertCount(2, $outcomes);
		$byId = [];
		foreach ($outcomes as $outcome) {
			$byId[$outcome['adjustmentId']] = $outcome['status'];
		}

		$this->assertSame('applied', $byId['adj-1']);
		$this->assertSame('refused-not-due', $byId['adj-2']);

	}//end testEffectuateCycleBatchesEveryAdjustmentInTheCycle()

	/**
	 * An approved adjustment dated next month: the preview lists it as not
	 * due, and effectuating the cycle today leaves it approved, unwritten.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md
	 */
	public function testAnAdjustmentDueNextMonthStaysApprovedAndPreviewsAsNotDue(): void {
		$nextMonth = gmdate('Y-m-d', strtotime('first day of next month'));
		[$service, $fake] = $this->service($this->fixture(['effectiveDate' => $nextMonth]));

		$preview = $service->effectuateCycle('cycle-1', null, true);
		$this->assertCount(1, $preview);
		$this->assertSame('adj-1', $preview[0]['adjustmentId']);
		$this->assertSame('refused-not-due', $preview[0]['status']);

		$outcomes = $service->effectuateCycle('cycle-1');
		$this->assertSame('refused-not-due', $outcomes[0]['status']);
		$this->assertSame([], $fake->saved, 'Nothing is written, so the adjustment stays approved.');
		$this->assertSame('approved', $fake->rowsBySchema['CompAdjustment'][0]['status']);

	}//end testAnAdjustmentDueNextMonthStaysApprovedAndPreviewsAsNotDue()

	/**
	 * A blank id and an id that does not resolve both fail without a write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
	 */
	public function testABlankOrUnknownIdFails(): void {
		[$service, $fake] = $this->service($this->fixture());

		$this->assertSame(
			['adjustmentId' => null, 'status' => 'failed', 'message' => 'Geen adjustmentId opgegeven.'],
			$service->effectuateOne('  ')
		);
		$this->assertSame(
			['adjustmentId' => 'adj-missing', 'status' => 'failed', 'message' => 'Aanpassing niet gevonden.'],
			$service->effectuateOne(' adj-missing ')
		);
		$this->assertSame([], $fake->saved);

	}//end testABlankOrUnknownIdFails()

	/**
	 * A find that throws is logged at info and treated as not found.
	 *
	 * @return void
	 */
	public function testAFailingFindIsLoggedAndReadsAsNotFound(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')
			->with('CompAdjustmentService: kon CompAdjustment adj-1 niet laden: store down');
		[$service, $fake] = $this->service($this->fixture(), $logger);
		$fake->failFind = ['CompAdjustment' => 'store down'];

		$this->assertSame('Aanpassing niet gevonden.', $service->effectuateOne('adj-1')['message']);

	}//end testAFailingFindIsLoggedAndReadsAsNotFound()

	/**
	 * A blank cycle id yields no outcomes, and adjustments of another cycle
	 * are skipped.
	 *
	 * @return void
	 */
	public function testEffectuateCycleSkipsOtherCyclesAndABlankId(): void {
		[$service, $fake] = $this->service($this->fixture(['cycleId' => 'cycle-2']));

		$this->assertSame([], $service->effectuateCycle(' '));
		$this->assertSame([], $service->effectuateCycle('cycle-1'));
		$this->assertSame([], $fake->saved);

	}//end testEffectuateCycleSkipsOtherCyclesAndABlankId()

	/**
	 * A missing or unparsable effective date is refused as not due.
	 *
	 * @return void
	 */
	public function testAnInvalidEffectiveDateIsRefused(): void {
		foreach (['', 'not a date'] as $date) {
			[$service, $fake] = $this->service($this->fixture(['effectiveDate' => $date]));

			$result = $service->effectuateOne('adj-1');

			$this->assertSame('refused-not-due', $result['status']);
			$this->assertSame('Aanpassing heeft geen (geldige) ingangsdatum; effectueren is geweigerd.', $result['message']);
			$this->assertSame([], $fake->saved);
		}

	}//end testAnInvalidEffectiveDateIsRefused()

	/**
	 * An unparsable asOf falls back to today: a past-dated adjustment still
	 * applies, a future-dated one is still refused.
	 *
	 * @return void
	 */
	public function testAnUnparsableAsOfFallsBackToToday(): void {
		[$service] = $this->service($this->fixture(['effectiveDate' => '2020-01-01']));
		$this->assertSame('would-apply', $service->effectuateCycle('cycle-1', 'garbage', true)[0]['status']);

		[$future] = $this->service($this->fixture(['effectiveDate' => '2999-01-01']));
		$this->assertSame('refused-not-due', $future->effectuateCycle('cycle-1', 'garbage', true)[0]['status']);

	}//end testAnUnparsableAsOfFallsBackToToday()

	/**
	 * A non-numeric proposed salary is refused.
	 *
	 * @return void
	 */
	public function testANonNumericProposedSalaryIsRefused(): void {
		[$service, $fake] = $this->service($this->fixture(['proposedSalary' => 'veel']));

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('refused-not-due', $result['status']);
		$this->assertSame('Aanpassing heeft geen geldig voorgesteld salaris.', $result['message']);
		$this->assertSame([], $fake->saved);

	}//end testANonNumericProposedSalaryIsRefused()

	/**
	 * Without an employee reference, or with one that does not load, the
	 * adjustment is refused as employee-unresolvable.
	 *
	 * @return void
	 */
	public function testAnUnresolvableEmployeeIsRefused(): void {
		[$service, $fake] = $this->service($this->fixture(['employeeId' => ' ']));
		$result = $service->effectuateOne('adj-1');
		$this->assertSame('refused-employee-unresolvable', $result['status']);
		$this->assertSame('Aanpassing verwijst niet naar een medewerker.', $result['message']);

		[$missing, $fake2] = $this->service($this->fixture(['employeeId' => 'emp-gone']));
		$result = $missing->effectuateOne('adj-1');
		$this->assertSame('refused-employee-unresolvable', $result['status']);
		$this->assertSame('De gekoppelde medewerker kon niet worden geladen.', $result['message']);
		$this->assertSame([], $fake->saved);
		$this->assertSame([], $fake2->saved);

	}//end testAnUnresolvableEmployeeIsRefused()

	/**
	 * A step change whose contract cannot be loaded is refused before any write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-003
	 */
	public function testAStepChangeWithoutItsContractIsRefused(): void {
		[$service, $fake] = $this->service($this->fixture(['toStep' => 3]));

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('refused-contract-unresolvable', $result['status']);
		$this->assertSame([], $fake->saved);

	}//end testAStepChangeWithoutItsContractIsRefused()

	/**
	 * A failing salary write fails the adjustment with the cause and logs it.
	 *
	 * @return void
	 */
	public function testAFailingSalaryWriteFailsAndIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('CompAdjustmentService: kon grossMonthlySalary niet bijwerken voor emp-1: locked');
		[$service, $fake] = $this->service($this->fixture(), $logger);
		$fake->failSave = ['Employee' => 'locked'];

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('failed', $result['status']);
		$this->assertSame('Bijwerken van het brutomaandsalaris is mislukt: locked', $result['message']);
		$this->assertSame([], $fake->saved);

	}//end testAFailingSalaryWriteFailsAndIsLogged()

	/**
	 * A failing contract write after the salary write fails the adjustment
	 * and leaves it un-effective.
	 *
	 * @return void
	 */
	public function testAFailingContractWriteFailsAfterTheSalary(): void {
		$rows = $this->fixture(['toStep' => 3]);
		$rows['EmploymentContract'] = [['id' => 'contract-1', 'salaryStep' => 2, 'stepDate' => '2026-03-01']];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('CompAdjustmentService: kon contract contract-1 niet bijwerken: contract locked');
		[$service, $fake] = $this->service($rows, $logger);
		$fake->failSave = ['EmploymentContract' => 'contract locked'];

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('failed', $result['status']);
		$this->assertSame('Salaris is bijgewerkt, maar het uurloon of de trede op het contract niet: contract locked', $result['message']);
		$this->assertSame(['Employee'], array_column($fake->saved, 'schema'));

	}//end testAFailingContractWriteFailsAfterTheSalary()

	/**
	 * A failing effectuate save after the salary write fails with the cause.
	 *
	 * @return void
	 */
	public function testAFailingAdjustmentSaveFailsAfterTheSalary(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('CompAdjustmentService: kon aanpassing adj-1 niet effectief maken na het bijwerken van het salaris: adj locked');
		[$service, $fake] = $this->service($this->fixture(), $logger);
		$fake->failSave = ['CompAdjustment' => 'adj locked'];

		$result = $service->effectuateOne('adj-1');

		$this->assertSame('failed', $result['status']);
		$this->assertSame('Salaris is bijgewerkt, maar de aanpassing kon niet effectief worden gemaakt: adj locked', $result['message']);
		$this->assertSame(['Employee'], array_column($fake->saved, 'schema'));

	}//end testAFailingAdjustmentSaveFailsAfterTheSalary()

}//end class
