<?php

/**
 * Unit tests for the leave terms of LeaveAccrualJob.
 *
 * Pins that the yearly balance follows the leave days of the covering
 * contract (its own override or its collective agreement), scaled to the
 * contract hours, and that a contract without terms keeps the statutory
 * minimum and the app setting.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\BackgroundJob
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
 * @spec openspec/specs/leave-accrual-job/spec.md#REQ-ACCR-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\BackgroundJob;

use InvalidArgumentException;
use OCA\Humaniq\BackgroundJob\LeaveAccrualJob;
use OCA\Humaniq\Kernel\Contracts\EmploymentTermsResolverInterface;
use OCA\Humaniq\Service\EmploymentTermsResolver;
use OCA\Humaniq\Service\LeaveBalanceProjectionService;
use OCA\Humaniq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for the leave terms of LeaveAccrualJob.
 *
 * @spec openspec/specs/leave-accrual-job/spec.md#REQ-ACCR-007
 */
class LeaveAccrualContractTermsTest extends TestCase {

	/**
	 * A fake ObjectService: seeded rows out, every write recorded and reflected.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows Seed rows per schema.
	 *
	 * @return object
	 */
	private function fakeObjectService(array $rows): object {
		return new class($rows) {
			/**
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows.
			 */
			public function __construct(private array $rowsBySchema) {
			}//end __construct()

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
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * @param array<string, mixed> $options Unused.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $options = []): array {
				return ($this->rowsBySchema[$this->schema] ?? []);
			}//end findAll()

			/**
			 * @param array<string, mixed> $object The object to save.
			 * @param ObjectSaveOptions $options Save options.
			 * @param bool $_rbac Unused.
			 * @param bool $_multitenancy Unused.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$saved = array_merge($object, ['id' => ($options->uuid ?? 'generated-1')]);
				$this->saved[] = $saved;
				$schema = $options->target->schema;
				$rows = array_values(array_filter(($this->rowsBySchema[$schema] ?? []), static fn (array $row): bool => (string)($row['id'] ?? '') !== $saved['id']));
				$rows[] = $saved;
				$this->rowsBySchema[$schema] = $rows;
				return $saved;
			}//end saveObject()

		};

	}//end fakeObjectService()

	/**
	 * Build the job for one contract and one moment.
	 *
	 * @param array<string, mixed> $contract Contract fields on top of the 40 hour default.
	 * @param string $now The moment the job believes it is.
	 * @param EmploymentTermsResolverInterface|null $terms The leave terms source.
	 * @param float $settingHours The `leave_bovenwettelijk_annual_hours` setting.
	 * @param array<int, array<string, mixed>> $balances Balances already on file.
	 *
	 * @return array{0: LeaveAccrualJob, 1: object}
	 */
	private function job(array $contract, string $now, ?EmploymentTermsResolverInterface $terms, float $settingHours = 0.0, array $balances = []): array {
		$fake = $this->fakeObjectService(
			[
				'Employee' => [['id' => 'emp-1', 'startDate' => '2020-01-01', 'endDate' => null]],
				'EmploymentContract' => [array_merge(['employeeId' => 'emp-1', 'startDate' => '2020-01-01', 'endDate' => null, 'hoursPerWeek' => 40], $contract)],
				'LeaveBalance' => $balances,
			]
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn($terms !== null);
		$container->method('get')->willReturnCallback(static fn (string $id): ?object => ($id === 'OCA\OpenRegister\Service\ObjectService' ? $fake : $terms));

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('isLeaveAccrualEnabled')->willReturn(true);
		$settings->method('getLeaveBovenwettelijkAnnualHours')->willReturn($settingHours);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn((new \DateTimeImmutable($now))->getTimestamp());

		$job = new LeaveAccrualJob($time, $container, $settings, $this->createMock(LoggerInterface::class), $this->createMock(LeaveBalanceProjectionService::class));

		return [$job, $fake];
	}//end job()

	/**
	 * The resolver fed with one contract's override.
	 *
	 * @return array<string, mixed>
	 */
	private function overrideContract(): array {
		return [
			'leaveEntitlementOverrideDays' => ['vakantiedagenWettelijk' => 20, 'vakantiedagenBovenwettelijk' => 5],
			'leaveTermsOverrideReason' => 'Agreed in the employment contract',
		];
	}//end overrideContract()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/leave-accrual-job/spec.md#REQ-ACCR-007
	 */
	public function testContractOverrideSetsTheYearlyBalance(): void {
		[$job, $fake] = $this->job($this->overrideContract(), '2026-01-15', new EmploymentTermsResolver());

		$job->runAccrual();

		$this->assertSame(160.0, $fake->saved[0]['entitledHours']);
		$this->assertSame(3.3, $fake->saved[0]['bovenwettelijkHours']);
	}//end testContractOverrideSetsTheYearlyBalance()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/leave-accrual-job/spec.md#REQ-ACCR-007
	 */
	public function testMonthlySlicesAddUpToTheYearByDecember(): void {
		$total = 0.0;
		$terms = new EmploymentTermsResolver();
		for ($month = 1; $month <= 12; $month++) {
			$now = sprintf('2026-%02d-15', $month);
			$balances = ($month === 1 ? [] : [['id' => 'bal-1', 'employeeId' => 'emp-1', 'year' => 2026, 'leaveType' => 'holiday', 'entitledHours' => 160.0, 'bovenwettelijkHours' => $total, 'contractHoursPerWeek' => 40.0, 'lastAccruedPeriod' => sprintf('2026-%02d', ($month - 1))]]);
			[$job, $fake] = $this->job($this->overrideContract(), $now, $terms, 0.0, $balances);
			$job->runAccrual();
			$total = $fake->saved[0]['bovenwettelijkHours'];
		}

		$this->assertEqualsWithDelta(40.0, $total, 0.0001);
	}//end testMonthlySlicesAddUpToTheYearByDecember()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/leave-accrual-job/spec.md#REQ-ACCR-007
	 */
	public function testContractFollowingItsAgreementTakesTheAgreementDaysScaledToTheHours(): void {
		$terms = $this->createMock(EmploymentTermsResolverInterface::class);
		$terms->method('resolveLeaveEntitlementDays')->willReturn(
			['days' => ['vakantiedagenWettelijk' => 20.0, 'vakantiedagenBovenwettelijk' => 3.0], 'source' => 'cao', 'basis' => 'cao-x', 'caoId' => 'cao-x']
		);
		[$job, $fake] = $this->job(['hoursPerWeek' => 20], '2026-01-15', $terms);

		$job->runAccrual();

		$this->assertSame(80.0, $fake->saved[0]['entitledHours']);
		$this->assertSame(1.0, $fake->saved[0]['bovenwettelijkHours']);
	}//end testContractFollowingItsAgreementTakesTheAgreementDaysScaledToTheHours()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/leave-accrual-job/spec.md#REQ-ACCR-007
	 */
	public function testContractWithoutTermsKeepsTheMinimumAndTheAppSetting(): void {
		[$job, $fake] = $this->job([], '2026-01-15', new EmploymentTermsResolver(), 120.0);

		$job->runAccrual();

		$this->assertSame(160.0, $fake->saved[0]['entitledHours']);
		$this->assertSame(10.0, $fake->saved[0]['bovenwettelijkHours']);
	}//end testContractWithoutTermsKeepsTheMinimumAndTheAppSetting()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/leave-accrual-job/spec.md#REQ-ACCR-007
	 */
	public function testPartTimeContractGetsAboveStatutoryHoursInProportion(): void {
		$contract = ['hoursPerWeek' => 32, 'leaveEntitlementOverrideDays' => ['vakantiedagenWettelijk' => 20, 'vakantiedagenBovenwettelijk' => 5], 'leaveTermsOverrideReason' => 'Agreed'];
		[$job, $fake] = $this->job($contract, '2026-12-15', new EmploymentTermsResolver(), 0.0, [['id' => 'bal-1', 'employeeId' => 'emp-1', 'year' => 2026, 'leaveType' => 'holiday', 'entitledHours' => 128.0, 'bovenwettelijkHours' => 29.3, 'contractHoursPerWeek' => 32.0, 'lastAccruedPeriod' => '2026-11']]);

		$job->runAccrual();

		$this->assertEqualsWithDelta(32.0, $fake->saved[0]['bovenwettelijkHours'], 0.0001);
		$this->assertSame(128.0, $fake->saved[0]['entitledHours']);
	}//end testPartTimeContractGetsAboveStatutoryHoursInProportion()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/leave-accrual-job/spec.md#REQ-ACCR-007
	 */
	public function testRefusedTermsFallBackToTheMinimumInsteadOfSkippingTheEmployee(): void {
		$terms = $this->createMock(EmploymentTermsResolverInterface::class);
		$terms->method('resolveLeaveEntitlementDays')->willThrowException(new InvalidArgumentException('no reason'));
		[$job, $fake] = $this->job([], '2026-01-15', $terms, 24.0);

		$summary = $job->runAccrual();

		$this->assertCount(1, $summary['provisioned']);
		$this->assertSame(160.0, $fake->saved[0]['entitledHours']);
		$this->assertSame(2.0, $fake->saved[0]['bovenwettelijkHours']);
	}//end testRefusedTermsFallBackToTheMinimumInsteadOfSkippingTheEmployee()

}//end class
