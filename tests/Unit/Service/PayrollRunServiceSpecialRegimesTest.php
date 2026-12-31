<?php

/**
 * PayrollRunService benefit and special-regime tests.
 *
 * The benefit pass of payroll-special-regimes: an active benefit entitlement
 * gets its own payslip whether or not the person is still employed, next to
 * a salary payslip of the same person; a political-office contract is paid
 * under its regime without employee insurance premiums; and an unverified
 * regime pays nothing and lists the person as regime-unverified. Drives the
 * service through a fake ObjectService double; the verified regime comes
 * from an uploaded tables document so the bundled, unverified figures stay
 * as they are.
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
 * @spec openspec/specs/payroll-special-regimes/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Payroll\JurisdictionPack;
use OCA\Humaniq\Payroll\PackRepository;
use OCA\Humaniq\Payroll\PackSourceInterface;
use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Payroll\SickPayCalculator;
use OCA\Humaniq\Payroll\TaxTables;
use OCA\Humaniq\Payroll\TaxTableSourceInterface;
use OCA\Humaniq\Service\EmployerPremiumSettings;
use OCA\Humaniq\Service\PayrollRetentionGuardService;
use OCA\Humaniq\Service\PayrollRunService;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Tests\Unit\Support\PackFixtures;
use OCP\AppFramework\Services\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Tests\Support\LegacyObjectArgs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Benefit payslips and the office-holder regime in the payroll run.
 */
#[CoversClass(\OCA\Humaniq\Service\PayrollRunService::class)]
#[UsesClass(\OCA\Humaniq\Payroll\BenefitEntitlementPay::class)]
#[UsesClass(\OCA\Humaniq\Payroll\AwfDayRange::class)]
#[UsesClass(\OCA\Humaniq\Payroll\AwfHoursReview::class)]
#[UsesClass(\OCA\Humaniq\Payroll\AwfTariffResolver::class)]
#[UsesClass(\OCA\Humaniq\Payroll\CalculationInput::class)]
#[UsesClass(\OCA\Humaniq\Payroll\CalculationInputMapper::class)]
#[UsesClass(\OCA\Humaniq\Payroll\CalculationLevies::class)]
#[UsesClass(\OCA\Humaniq\Payroll\CalculationResult::class)]
#[UsesClass(\OCA\Humaniq\Payroll\CalculationWage::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\ExprEvaluator::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\AbstractOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\BandOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\BracketOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\CappedRateOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\ClampOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\ExprOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\MatchOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\OpRegistry::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\PhpStepOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\PiecewiseAccrueOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\QuantizeOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\RateOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\TaperOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\PackInterpreter::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\PackRunResult::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\PredicateEvaluator::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\RefResolver::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Rounder::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\StepContext::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Vocabulary::class)]
#[UsesClass(\OCA\Humaniq\Payroll\InsuranceTariffs::class)]
#[UsesClass(\OCA\Humaniq\Payroll\JurisdictionPack::class)]
#[UsesClass(\OCA\Humaniq\Payroll\PackRepository::class)]
#[UsesClass(\OCA\Humaniq\Payroll\PayPeriod::class)]
#[UsesClass(\OCA\Humaniq\Payroll\PayrollCalculator::class)]
#[UsesClass(\OCA\Humaniq\Payroll\PayrollDate::class)]
#[UsesClass(\OCA\Humaniq\Payroll\PensionPremium::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Pension\PensionPremiumLookup::class)]
#[UsesClass(\OCA\Humaniq\Payroll\PeriodFactor::class)]
#[UsesClass(\OCA\Humaniq\Payroll\SpecialPayment::class)]
#[UsesClass(\OCA\Humaniq\Payroll\StepHandlerRegistry::class)]
#[UsesClass(\OCA\Humaniq\Payroll\TaxTables::class)]
#[UsesClass(\OCA\Humaniq\Payroll\WageTaxElection::class)]
#[UsesClass(\OCA\Humaniq\Service\EmployerPremiumSettings::class)]
#[UsesClass(\OCA\Humaniq\Service\ReservationPayoutService::class)]
#[UsesClass(\OCA\Humaniq\Service\StatutoryFloorHold::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\ExprTokenizer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\NumericOps::class)]
class PayrollRunServiceSpecialRegimesTest extends TestCase {

	/**
	 * The tables id of the verified test document.
	 *
	 * @var string
	 */
	private const VERIFIED = 'nl-2026-regimes';

	/**
	 * Tear down the uploaded-tables source.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		TaxTables::useSource(null);
		TaxTables::resetAvailableIdsCache();
	}//end tearDown()

	/**
	 * A fake ObjectService.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Rows per schema.
	 *
	 * @return object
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

			/**
			 * Delete a row.
			 *
			 * @param string $uuid The id.
			 * @param string|null $register The register.
			 * @param string|null $schema The schema.
			 * @param bool $_rbac Unused.
			 * @param bool $_multitenancy Unused.
			 *
			 * @return bool
			 */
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
	 * Every value leaf under a table node marked verified, wage-kind sets included.
	 *
	 * @param array<string, mixed> $node The table node.
	 *
	 * @return array<string, mixed>
	 */
	private static function allVerified(array $node): array {
		foreach ($node as $key => $child) {
			if (is_array($child) === false) {
				continue;
			}

			if (array_key_exists('value', $child) === true) {
				$node[$key]['verified'] = true;
				continue;
			}

			$node[$key] = self::allVerified($child);
		}

		return $node;
	}//end allVerified()

	/**
	 * The service, with the bundled pack pointed at verified regime tables
	 * unless the bundled ones are asked for.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Rows per schema.
	 * @param bool                                            $verified     Whether the regimes are verified.
	 * @param \Closure|null                                   $tweak        Changes the verified tables document before use.
	 *
	 * @return array{0: PayrollRunService, 1: object}
	 */
	private function service(array $rowsBySchema, bool $verified = true, ?\Closure $tweak = null): array {
		$fake = $this->fakeObjectService(array_merge(['PayrollRun' => [], 'Payslip' => [], 'EmploymentContract' => [], 'BenefitEntitlement' => []], $rowsBySchema));

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($fake);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		$packs = new PackRepository();
		if ($verified === true) {
			$tables = PackFixtures::tables(self::VERIFIED);
			$tables['year'] = 2026;
			$tables['parameters']['specialRegimes'] = self::allVerified($tables['parameters']['specialRegimes']);
			if ($tweak !== null) {
				$tables = $tweak($tables);
			}

			TaxTables::useSource(
				static fn (): TaxTableSourceInterface => new class($tables) implements TaxTableSourceInterface {
					/**
					 * The source.
					 *
					 * @param array<string, mixed> $tables The tables document.
					 */
					public function __construct(
						private readonly array $tables,
					) {
					}//end __construct()

					/**
					 * The tables for an id.
					 *
					 * @param string $id The tables id.
					 *
					 * @return array<string, mixed>|null
					 */
					public function activeTables(string $id): ?array {
						return ($id === PayrollRunServiceSpecialRegimesTest::tablesId() ? $this->tables : null);
					}//end activeTables()
				}
			);

			$pack = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Standards/packs/nl-2026.pack.json'), true);
			$pack['tables'] = self::VERIFIED;
			$packs = new PackRepository(
				new class(new JurisdictionPack($pack)) implements PackSourceInterface {
					/**
					 * The source.
					 *
					 * @param JurisdictionPack $pack The pack.
					 */
					public function __construct(
						private readonly JurisdictionPack $pack,
					) {
					}//end __construct()

					/**
					 * The active pack.
					 *
					 * @param string $jurisdiction The jurisdiction.
					 * @param int $taxYear The tax year.
					 *
					 * @return JurisdictionPack|null
					 */
					public function activePack(string $jurisdiction, int $taxYear): ?JurisdictionPack {
						return $this->pack;
					}//end activePack()
				}
			);
		}//end if

		$service = new PayrollRunService($container, $settings, new EmployerPremiumSettings($this->createMock(IAppConfig::class)), new PayrollCalculator(), new SickPayCalculator(), $this->createMock(PayrollRetentionGuardService::class), $this->createMock(LoggerInterface::class), packs: $packs);

		return [$service, $fake];
	}//end service()

	/**
	 * The verified tables id, for the anonymous source.
	 *
	 * @return string
	 */
	public static function tablesId(): string {
		return self::VERIFIED;
	}//end tablesId()

	/**
	 * A person.
	 *
	 * @param array<string, mixed> $overrides Field overrides.
	 *
	 * @return array<string, mixed>
	 */
	private function person(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'emp-1',
				'employeeNumber' => 'EMP-NL-0001',
				'firstName' => 'Jan',
				'lastName' => 'de Groot',
				'dateOfBirth' => '1961-03-15',
				'startDate' => '2001-01-01',
				'endDate' => '2026-06-30',
				'grossMonthlySalary' => 3800.00,
				'taxTableColor' => 'wit',
				'loonheffingskortingToegepast' => true,
				'bsn' => '123456782',
				'identityDocumentVerified' => true,
				'nextcloudUserId' => 'jan',
			],
			$overrides
		);
	}//end person()

	/**
	 * A benefit entitlement.
	 *
	 * @param array<string, mixed> $overrides Field overrides.
	 *
	 * @return array<string, mixed>
	 */
	private function entitlement(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'ben-1',
				'employeeId' => 'emp-1',
				'kind' => 'rvu',
				'startDate' => '2026-07-01',
				'paymentMode' => 'periodic',
				'monthlyAmount' => 2000.00,
				'status' => 'active',
			],
			$overrides
		);
	}//end entitlement()

	/**
	 * The saved rows of one schema.
	 *
	 * @param object $fake   The fake ObjectService.
	 * @param string $schema The schema.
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
	 * A former employee receives the monthly RVU as its own payslip, with withheld Zvw and no insurance premiums.
	 *
	 * @return void
	 */
	public function testAFormerEmployeeReceivesTheMonthlyBenefit(): void {
		[$service, $fake] = $this->service(['Employee' => [$this->person()], 'BenefitEntitlement' => [$this->entitlement()]]);

		$result = $service->runFor('2026-07');

		self::assertSame('calculated', $result['status']);
		self::assertSame([], $result['skipped']);
		$payslips = $this->savedFor($fake, 'Payslip');
		self::assertCount(1, $payslips);
		$slip = $payslips[0];
		self::assertSame('ben-1', $slip['benefitEntitlementId']);
		self::assertSame('emp-1', $slip['employeeId']);
		self::assertSame('rvu', $slip['specialRegime']);
		self::assertSame(2000.00, $slip['grossPay']);
		self::assertSame('inhouding', $slip['zvwMode']);
		self::assertSame(97.00, $slip['zvw']);
		self::assertSame(0.0, $slip['werknemersverzekeringen']);
		self::assertSame(0.0, $slip['rvuEindheffing']);
		self::assertSame(round((2000.00 - $slip['loonheffing'] - 97.00), 2), $slip['nettoPay']);
		self::assertSame('inhouding', $slip['engineInputSnapshot']['zvwMode']);
		self::assertSame('groen', $slip['engineInputSnapshot']['taxTableColor']);
		self::assertSame(2000.00, $result['totals']['totalGross']);
	}//end testAFormerEmployeeReceivesTheMonthlyBenefit()

	/**
	 * A person with a covering contract and an active wachtgeld entitlement has a salary and a benefit payslip.
	 *
	 * @return void
	 */
	public function testSalaryAndBenefitInOneMonth(): void {
		$rows = [
			'Employee' => [$this->person(['endDate' => null])],
			'EmploymentContract' => [['id' => 'ct-1', 'employeeId' => 'emp-1', 'type' => 'permanent', 'writtenContract' => true, 'startDate' => '2022-01-01', 'endDate' => null, 'hoursPerWeek' => 36.0, 'awfTariff' => 'low']],
			'BenefitEntitlement' => [$this->entitlement(['kind' => 'wachtgeld', 'monthlyAmount' => 1500.00, 'offsetIncomeMonthly' => 250.00])],
		];
		[$service, $fake] = $this->service($rows);

		$result = $service->runFor('2026-07');

		self::assertCount(2, $result['computed']);
		$payslips = $this->savedFor($fake, 'Payslip');
		self::assertCount(2, $payslips);
		self::assertArrayNotHasKey('benefitEntitlementId', $payslips[0]);
		self::assertArrayNotHasKey('specialRegime', $payslips[0]);
		self::assertSame(3800.00, $payslips[0]['grossPay']);
		self::assertSame('ben-1', $payslips[1]['benefitEntitlementId']);
		self::assertSame('wachtgeld', $payslips[1]['specialRegime']);
		self::assertSame(1250.00, $payslips[1]['grossPay']);

		// Recalculating upserts both by their own key: no new payslip.
		$service->runFor('2026-07', recalculate: true);
		self::assertCount(2, $fake->rowsBySchema['Payslip']);
		self::assertSame([], $fake->deleted);
	}//end testSalaryAndBenefitInOneMonth()

	/**
	 * An unverified regime pays nothing and lists the person as regime-unverified.
	 *
	 * @return void
	 */
	public function testAnUnverifiedRegimePaysNothing(): void {
		[$service, $fake] = $this->service(['Employee' => [$this->person()], 'BenefitEntitlement' => [$this->entitlement(['kind' => 'wachtgeld'])]], verified: false);

		$result = $service->runFor('2026-07');

		self::assertSame([], $this->savedFor($fake, 'Payslip'));
		self::assertCount(1, $result['skipped']);
		self::assertSame('emp-1', $result['skipped'][0]['employeeId']);
		self::assertStringStartsWith('regime-unverified', $result['skipped'][0]['reason']);
		self::assertStringContainsString('specialRegimes.wachtgeld.zvwMode', $result['skipped'][0]['reason']);
	}//end testAnUnverifiedRegimePaysNothing()

	/**
	 * On the bundled tables the RVU of a former employment is paid on the green
	 * table with the withheld Zvw contribution, and one of a current employment
	 * stops on the leaf a maintainer has not confirmed yet.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	public function testTheWageKindPicksTheEarlyRetirementTreatment(): void {
		[$service, $fake] = $this->service(['Employee' => [$this->person()], 'BenefitEntitlement' => [$this->entitlement(['wageKind' => 'former-employment'])]], verified: false);

		$result = $service->runFor('2026-07');

		self::assertSame([], $result['skipped']);
		$payslips = $this->savedFor($fake, 'Payslip');
		self::assertCount(1, $payslips);
		self::assertSame('groen', $payslips[0]['engineInputSnapshot']['taxTableColor']);
		self::assertSame('inhouding', $payslips[0]['zvwMode']);
		self::assertSame(0.0, $payslips[0]['werknemersverzekeringen']);

		[$service, $fake] = $this->service(['Employee' => [$this->person()], 'BenefitEntitlement' => [$this->entitlement(['wageKind' => 'current-employment'])]], verified: false);

		$result = $service->runFor('2026-07');

		self::assertSame([], $this->savedFor($fake, 'Payslip'));
		self::assertCount(1, $result['skipped']);
		self::assertStringContainsString('specialRegimes.rvu.wageKinds.current-employment.werknemersverzekeringen', $result['skipped'][0]['reason']);
	}//end testTheWageKindPicksTheEarlyRetirementTreatment()

	/**
	 * An alderman is paid under the political-office regime without employee insurance premiums.
	 *
	 * @return void
	 */
	public function testAnAldermansPayslip(): void {
		$rows = [
			'Employee' => [$this->person(['id' => 'emp-w', 'employeeNumber' => 'EMP-NL-0099', 'dateOfBirth' => '1975-05-01', 'endDate' => null, 'grossMonthlySalary' => 7000.00])],
			'EmploymentContract' => [['id' => 'ct-w', 'employeeId' => 'emp-w', 'type' => 'political-office', 'officeRole' => 'wethouder', 'writtenContract' => true, 'startDate' => '2026-01-01', 'endDate' => null, 'hoursPerWeek' => 36.0, 'awfTariff' => 'low']],
		];
		[$service, $fake] = $this->service($rows);

		$result = $service->runFor('2026-05');

		self::assertSame([], $result['skipped']);
		$slip = $this->savedFor($fake, 'Payslip')[0];
		self::assertSame('politiek-ambt', $slip['specialRegime']);
		self::assertSame(0.0, $slip['werknemersverzekeringen']);
		self::assertSame('werkgeversheffing', $slip['zvwMode']);
		self::assertFalse($slip['engineInputSnapshot']['verzekeringsplichtig']);
		self::assertArrayNotHasKey('benefitEntitlementId', $slip);

		// The bundled political-office leaves are verified (Handboek Loonheffingen
		// 2026 par. 1.2.5, 8.2.1 and 9.3.2), so the bundled tables pay the alderman too.
		[$bundled] = $this->service($rows, verified: false);
		$paid = $bundled->runFor('2026-05');
		self::assertSame([], $paid['skipped']);
		self::assertCount(1, $paid['computed']);
	}//end testAnAldermansPayslip()

	/**
	 * An RVU above the threshold carries the final levy on the excess; a lump sum without its term and a draft entitlement are not paid.
	 *
	 * @return void
	 */
	public function testTheFinalLevyAndWhatIsNotPaid(): void {
		$rows = [
			'Employee' => [$this->person()],
			'BenefitEntitlement' => [
				$this->entitlement(['monthlyAmount' => 3000.00]),
				$this->entitlement(['id' => 'ben-2', 'paymentMode' => 'lump-sum', 'lumpSumAmount' => 40000.00, 'lumpSumPeriod' => '2026-07']),
				$this->entitlement(['id' => 'ben-3', 'status' => 'draft']),
			],
		];
		[$service, $fake] = $this->service($rows);

		$result = $service->runFor('2026-07');

		$payslips = $this->savedFor($fake, 'Payslip');
		self::assertCount(1, $payslips);
		self::assertSame(round((3000.00 - 2657.00) * 0.577, 2), $payslips[0]['rvuEindheffing']);
		self::assertCount(1, $result['skipped']);
		self::assertStringStartsWith('lump-sum-no-term', $result['skipped'][0]['reason']);
	}//end testTheFinalLevyAndWhatIsNotPaid()

	/**
	 * A lump sum covering 24 months is taxed at the special rate, and the final
	 * levy uses 24 times the monthly threshold.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md#scenario-a-lump-sum-at-the-special-rate
	 */
	public function testALumpSumAtTheSpecialRate(): void {
		$rows = [
			'Employee' => [$this->person()],
			'BenefitEntitlement' => [
				$this->entitlement(['paymentMode' => 'lump-sum', 'startDate' => '2024-10-01', 'endDate' => '2026-09-30', 'lumpSumAmount' => 80000.00, 'lumpSumPeriod' => '2026-09']),
			],
		];
		[$service, $fake] = $this->service($rows);

		$result = $service->runFor('2026-09');

		self::assertSame([], $result['skipped']);
		$payslips = $this->savedFor($fake, 'Payslip');
		self::assertCount(1, $payslips);
		self::assertSame(80000.00, $payslips[0]['specialPayment']);
		self::assertSame(round((80000.00 - (2657.00 * 24)) * 0.577, 2), $payslips[0]['rvuEindheffing'], 'the threshold counts once per month covered');
		self::assertGreaterThan(0.0, (float)$payslips[0]['annualWageReference']);
		self::assertLessThan(80000.00, (float)$payslips[0]['nettoPay'], 'the special rate withholds wage tax on the sum');

		$snapshot = $payslips[0]['engineInputSnapshot'];
		self::assertSame(0, $snapshot['grossMonthlySalaryCents'], 'never paid as a monthly wage');
		self::assertSame(8000000, $snapshot['specialPaymentCents']);
		self::assertSame(265700 * 24, $snapshot['rvuThresholdCents']);
	}//end testALumpSumAtTheSpecialRate()

	/**
	 * A lump sum without an annual wage to choose its special rate with is not paid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md#scenario-a-lump-sum-at-the-special-rate
	 */
	public function testALumpSumWithoutAnAnnualWageIsNotPaid(): void {
		$rows = [
			'Employee' => [$this->person(['grossMonthlySalary' => 0])],
			'BenefitEntitlement' => [
				$this->entitlement(['paymentMode' => 'lump-sum', 'startDate' => '2024-10-01', 'endDate' => '2026-09-30', 'lumpSumAmount' => 80000.00, 'lumpSumPeriod' => '2026-09']),
			],
		];
		[$service, $fake] = $this->service($rows);

		$result = $service->runFor('2026-09');

		self::assertSame([], $this->savedFor($fake, 'Payslip'));
		self::assertStringStartsWith('lump-sum-no-annual-wage', $result['skipped'][0]['reason']);
	}//end testALumpSumWithoutAnAnnualWageIsNotPaid()

	/**
	 * A benefit payslip whose entitlement ended is removed on recalculation, leaving the salary payslip alone.
	 *
	 * @return void
	 */
	public function testAnEndedEntitlementsPayslipIsRemoved(): void {
		$rows = ['Employee' => [$this->person()], 'BenefitEntitlement' => [$this->entitlement()]];
		[$service, $fake] = $this->service($rows);
		$service->runFor('2026-07');
		$payslipId = (string)$this->savedFor($fake, 'Payslip')[0]['id'];

		$fake->rowsBySchema['BenefitEntitlement'][0]['status'] = 'ended';
		$service->runFor('2026-07', recalculate: true);

		self::assertSame([$payslipId], $fake->deleted);
	}//end testAnEndedEntitlementsPayslipIsRemoved()

	/**
	 * A political-office contract whose regime the tables do not carry is not
	 * paid: the person is skipped as regime-unverified and no payslip is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	public function testAnOfficeHolderWithoutARegimeInTheTablesIsNotPaid(): void {
		$rows = [
			'Employee' => [$this->person(['id' => 'emp-w', 'endDate' => null])],
			'EmploymentContract' => [['id' => 'ct-w', 'employeeId' => 'emp-w', 'type' => 'political-office', 'officeRole' => 'wethouder', 'writtenContract' => true, 'startDate' => '2026-01-01', 'endDate' => null, 'hoursPerWeek' => 36.0, 'awfTariff' => 'low']],
		];
		$withoutRegime = static function (array $tables): array {
			unset($tables['parameters']['specialRegimes']['politiek-ambt']);
			return $tables;
		};
		[$service, $fake] = $this->service($rows, tweak: $withoutRegime);

		$result = $service->runFor('2026-05');

		self::assertSame('calculated', $result['status']);
		self::assertSame([], $this->savedFor($fake, 'Payslip'));
		self::assertCount(1, $result['skipped']);
		self::assertSame('emp-w', $result['skipped'][0]['employeeId']);
		self::assertStringStartsWith('regime-unverified', $result['skipped'][0]['reason']);
		self::assertStringContainsString('politiek-ambt', $result['skipped'][0]['reason']);
	}//end testAnOfficeHolderWithoutARegimeInTheTablesIsNotPaid()

	/**
	 * Each reason a benefit is not paid is reported per entitlement: no known
	 * person, an unknown kind, no amount, and a person without verified identity.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	public function testEveryBenefitSkipReasonIsReported(): void {
		$rows = [
			'Employee' => [
				$this->person(),
				$this->person(['id' => 'emp-2', 'employeeNumber' => 'EMP-NL-0002', 'bsn' => '', 'nextcloudUserId' => 'piet']),
			],
			'BenefitEntitlement' => [
				$this->entitlement(['id' => 'ben-ghost', 'employeeId' => 'nobody']),
				$this->entitlement(['id' => 'ben-kind', 'kind' => 'lottery']),
				$this->entitlement(['id' => 'ben-none', 'monthlyAmount' => null]),
				$this->entitlement(['id' => 'ben-anon', 'employeeId' => 'emp-2']),
			],
		];
		[$service, $fake] = $this->service($rows);

		$result = $service->runFor('2026-07');

		self::assertSame('calculated', $result['status']);
		self::assertSame([], $this->savedFor($fake, 'Payslip'));
		$reasons = array_column($result['skipped'], 'reason');
		self::assertCount(4, $reasons);
		self::assertStringStartsWith('no-person', $reasons[0]);
		self::assertSame('uitkering ben-ghost', $result['skipped'][0]['employee']);
		self::assertSame('nobody', $result['skipped'][0]['employeeId']);
		self::assertStringStartsWith('unknown-benefit', $reasons[1]);
		self::assertStringStartsWith('no-amount', $reasons[2]);
		self::assertStringStartsWith('anoniementarief-precondition', $reasons[3]);
		self::assertSame('emp-2', $result['skipped'][3]['employeeId']);
	}//end testEveryBenefitSkipReasonIsReported()

	/**
	 * A benefit payslip that cannot be saved fails the run with the person
	 * named, and the run totals are never written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	public function testABenefitPayslipThatCannotBeSavedFailsTheRun(): void {
		[$service, $fake] = $this->service(['Employee' => [$this->person()], 'BenefitEntitlement' => [$this->entitlement()]]);
		$fake->failOn = ['Payslip'];

		$result = $service->runFor('2026-07');

		self::assertSame('failed', $result['status']);
		self::assertStringContainsString('Opslaan van de uitkeringsstrook voor', $result['message']);
		self::assertStringContainsString('register unavailable', $result['message']);
		self::assertSame('2026-07', $result['period']);
		// Only the draft run itself was created; no totals update followed.
		self::assertCount(1, $this->savedFor($fake, 'PayrollRun'));
	}//end testABenefitPayslipThatCannotBeSavedFailsTheRun()

}//end class
