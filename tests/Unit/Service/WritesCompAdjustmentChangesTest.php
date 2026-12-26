<?php

/**
 * WritesCompAdjustmentChanges: the contract, salary and status writes of an effectuated adjustment.
 *
 * @category Tests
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

use OCA\Humaniq\Service\CompContractChange;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\WritesCompAdjustmentChanges;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A host for the trait that records what it saves and what it logs.
 */
final class CompAdjustmentWriteHost {
	use WritesCompAdjustmentChanges {
		writeContractChange as public;
		markEffective as public;
		writeSalary as public;
		contractChange as public;
	}

	/**
	 * The saves made, each as object and where.
	 *
	 * @var array<int, array{object: array<string, mixed>, where: array<string, string>}>
	 */
	public array $saves = [];

	/**
	 * The error the next save returns, or null.
	 *
	 * @var string|null
	 */
	public ?string $saveError = null;

	/**
	 * The objects findById answers, keyed by schema and id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $objects = [];

	/**
	 * Build the host.
	 *
	 * @param LoggerInterface $logger The logger.
	 * @param ContainerInterface $container The container.
	 * @param object $objectService The object service double.
	 * @param CompContractChange $contractChange The contract change rules.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
		private readonly object $objectService,
		private readonly CompContractChange $contractChange = new CompContractChange(),
	) {
	}//end __construct()

	/**
	 * Record a save.
	 *
	 * @param array<string, mixed> $object The object.
	 * @param array<string, string> $where The schema and uuid.
	 *
	 * @return string|null The configured error.
	 */
	private function save(array $object, array $where): ?string {
		$this->saves[] = ['object' => $object, 'where' => $where];
		return $this->saveError;
	}//end save()

	/**
	 * Answer a stored object.
	 *
	 * @param string $schema The schema.
	 * @param string $id The id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findById(string $schema, string $id): ?array {
		return $this->objects[$schema . '/' . $id] ?? null;
	}//end findById()

	/**
	 * The adjustment id.
	 *
	 * @param array<string, mixed> $adjustment The adjustment.
	 *
	 * @return string
	 */
	private static function adjustmentId(array $adjustment): string {
		return (string)($adjustment['id'] ?? $adjustment['@self']['id'] ?? '');
	}//end adjustmentId()

	/**
	 * The object service double.
	 *
	 * @return object
	 */
	private function objectService(): object {
		return $this->objectService;
	}//end objectService()

	/**
	 * The register.
	 *
	 * @return string
	 */
	private function register(): string {
		return 'hrmq';
	}//end register()
}//end class

/**
 * The writes an effectuated compensation adjustment makes.
 */
class WritesCompAdjustmentChangesTest extends TestCase {

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The shared write marker.
	 *
	 * @var InternalWriteMarker
	 */
	private InternalWriteMarker $marker;

	/**
	 * The calls the object service double received.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $objectCalls = [];

	/**
	 * Whether the marker was active during the salary write.
	 *
	 * @var boolean
	 */
	private bool $internalDuringWrite = false;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->marker = new InternalWriteMarker();
	}//end setUp()

	/**
	 * A host whose object service records its saves, or throws.
	 *
	 * @param \Throwable|null $failure What saveObject throws, or null.
	 *
	 * @return CompAdjustmentWriteHost
	 */
	private function host(?\Throwable $failure = null): CompAdjustmentWriteHost {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(InternalWriteMarker::class)->willReturn($this->marker);

		$test = $this;
		$objectService = new class($test, $failure) {

			/**
			 * Build the double.
			 *
			 * @param WritesCompAdjustmentChangesTest $test The test, which records the calls.
			 * @param \Throwable|null $failure What to throw.
			 */
			public function __construct(
				private WritesCompAdjustmentChangesTest $test,
				private ?\Throwable $failure,
			) {
			}//end __construct()

			/**
			 * Record a save.
			 *
			 * @param array<string, mixed> $object The object.
			 * @param ObjectSaveOptions $options The options.
			 * @param bool $_rbac RBAC.
			 * @param bool $_multitenancy Multitenancy.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true): array {
				if ($this->failure !== null) {
					throw $this->failure;
				}

				$this->test->recordObjectCall(['object' => $object, 'options' => $options, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy]);
				return $object;
			}//end saveObject()
		};

		return new CompAdjustmentWriteHost(logger: $this->logger, container: $container, objectService: $objectService);
	}//end host()

	/**
	 * Record a call the object service double received.
	 *
	 * @param array<string, mixed> $call The call.
	 *
	 * @return void
	 */
	public function recordObjectCall(array $call): void {
		$this->objectCalls[] = $call;
		$this->internalDuringWrite = $this->marker->isInternal();
	}//end recordObjectCall()

	/**
	 * No contract change writes nothing.
	 *
	 * @return void
	 */
	public function testNoContractChangeWritesNothing(): void {
		$host = $this->host();

		self::assertNull($host->writeContractChange(null));
		self::assertSame([], $host->saves);
	}//end testNoContractChangeWritesNothing()

	/**
	 * A contract change saves the changed contract under its id.
	 *
	 * @return void
	 */
	public function testContractChangeSavesTheContract(): void {
		$host = $this->host();
		$this->logger->expects(self::never())->method('error');

		$result = $host->writeContractChange(['contractId' => 'c-1', 'contract' => ['hourlyWage' => 21.5]]);

		self::assertNull($result);
		self::assertSame([['object' => ['hourlyWage' => 21.5], 'where' => ['schema' => 'EmploymentContract', 'uuid' => 'c-1']]], $host->saves);
	}//end testContractChangeSavesTheContract()

	/**
	 * A failed contract save is returned and logged.
	 *
	 * @return void
	 */
	public function testFailedContractSaveIsReturnedAndLogged(): void {
		$host = $this->host();
		$host->saveError = 'locked';
		$this->logger->expects(self::once())->method('error')->with(self::stringContains('c-1'));

		self::assertSame('locked', $host->writeContractChange(['contractId' => 'c-1', 'contract' => []]));
	}//end testFailedContractSaveIsReturnedAndLogged()

	/**
	 * Marking effective stamps appliedAt, sets the status and drops @self.
	 *
	 * @return void
	 */
	public function testMarkEffectiveStampsAndMovesTheStatus(): void {
		$host = $this->host();

		self::assertNull($host->markEffective(['@self' => ['id' => 'a-9'], 'status' => 'approved', 'amount' => 100]));

		self::assertCount(1, $host->saves);
		$saved = $host->saves[0];
		self::assertSame(['schema' => 'CompAdjustment', 'uuid' => 'a-9'], $saved['where']);
		self::assertSame('effective', $saved['object']['status']);
		self::assertSame(100, $saved['object']['amount']);
		self::assertArrayNotHasKey('@self', $saved['object']);
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $saved['object']['appliedAt']);
	}//end testMarkEffectiveStampsAndMovesTheStatus()

	/**
	 * A failed status save is returned and logged.
	 *
	 * @return void
	 */
	public function testFailedMarkEffectiveIsReturnedAndLogged(): void {
		$host = $this->host();
		$host->saveError = 'conflict';
		$this->logger->expects(self::once())->method('error')->with(self::stringContains('a-9'));

		self::assertSame('conflict', $host->markEffective(['id' => 'a-9']));
	}//end testFailedMarkEffectiveIsReturnedAndLogged()

	/**
	 * The salary is written as an internal write, without RBAC, onto the employee.
	 *
	 * @return void
	 */
	public function testSalaryIsWrittenAsAnInternalWrite(): void {
		$host = $this->host();

		self::assertNull($host->writeSalary(['@self' => ['id' => 'e-1'], 'grossMonthlySalary' => 4200], 'e-1'));

		self::assertCount(1, $this->objectCalls);
		$call = $this->objectCalls[0];
		self::assertSame(['grossMonthlySalary' => 4200], $call['object']);
		self::assertSame('e-1', $call['options']->uuid);
		self::assertSame('hrmq', $call['options']->target->register);
		self::assertSame('Employee', $call['options']->target->schema);
		self::assertFalse($call['rbac']);
		self::assertFalse($call['multitenancy']);
		self::assertTrue($this->internalDuringWrite);
		self::assertFalse($this->marker->isInternal());
	}//end testSalaryIsWrittenAsAnInternalWrite()

	/**
	 * A failing salary write returns the message and logs it.
	 *
	 * @return void
	 */
	public function testFailedSalaryWriteReturnsTheMessage(): void {
		$host = $this->host(new \RuntimeException('salary refused'));
		$this->logger->expects(self::once())->method('error')->with(self::stringContains('e-1'));

		self::assertSame('salary refused', $host->writeSalary([], 'e-1'));
		self::assertFalse($this->marker->isInternal());
	}//end testFailedSalaryWriteReturnsTheMessage()

	/**
	 * An adjustment without an hourly wage or step changes no contract.
	 *
	 * @return void
	 */
	public function testAdjustmentWithoutWageOrStepChangesNoContract(): void {
		self::assertNull($this->host()->contractChange(['proposedSalary' => 4000]));
	}//end testAdjustmentWithoutWageOrStepChangesNoContract()

	/**
	 * A contract that cannot be loaded is reported as false.
	 *
	 * @return void
	 */
	public function testMissingContractIsFalse(): void {
		self::assertFalse($this->host()->contractChange(['contractId' => 'c-x', 'toStep' => 3]));
	}//end testMissingContractIsFalse()

	/**
	 * A step and wage adjustment yields the changed contract and both values.
	 *
	 * @return void
	 */
	public function testStepAndWageChangeTheContract(): void {
		$host = $this->host();
		$host->objects['EmploymentContract/c-1'] = ['@self' => ['id' => 'c-1'], 'salaryStep' => 2, 'stepDate' => '2026-01-01'];

		$change = $host->contractChange(['contractId' => ' c-1 ', 'toStep' => '3', 'proposedHourlyWage' => '22.456']);

		self::assertSame('c-1', $change['contractId']);
		self::assertSame(22.46, $change['hourlyWage']);
		self::assertSame(3, $change['salaryStep']);
		self::assertSame(['salaryStep' => 3, 'stepDate' => '2027-01-01', 'hourlyWage' => 22.46], $change['contract']);
	}//end testStepAndWageChangeTheContract()
}//end class
