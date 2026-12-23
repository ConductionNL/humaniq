<?php

/**
 * Unit tests for PayrollReproduceService (audit-trail-payroll REQ-AUDP-002,
 * fixing hrmq#98).
 *
 * Pins the actual reproducibility guarantee: a sealed Payslip is recomputed
 * from its OWN stored `engineInputSnapshot` — never from live Employee/
 * EmploymentContract state — through the real `PayrollCalculator` and
 * `PackRepository` (the anchor-case golden fixture, design.md D2: €3.800,
 * wit, korting, below AOW, `nl-2026@1.1.0`), and compared cents-exact
 * against the payslip's stored figures. A clean payslip reproduces; a
 * tampered stored figure is caught and named; a payslip with no snapshot (or
 * whose run's engine artefact has drifted) is refused, never silently
 * skipped. Drives the service through a fake ObjectService double (a fake
 * collaborator, not a fake of the logic under test) — the PayrollRunServiceTest
 * precedent — but the calculator/pack-repository/tax-tables are the REAL
 * production objects, since the whole point of this test is proving the
 * recomputation actually reproduces the golden anchor figures.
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
 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Payroll\SickPayCalculator;
use OCA\Humaniq\Service\EmployerPremiumSettings;
use OCA\Humaniq\Service\PayrollReproduceService;
use OCA\Humaniq\Service\PayrollRetentionGuardService;
use OCA\Humaniq\Service\PayrollRunService;
use OCA\Humaniq\Service\SettingsService;
use OCP\AppFramework\Services\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for PayrollReproduceService.
 *
 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
 */
class PayrollReproduceServiceTest extends TestCase {

	/**
	 * A fake ObjectService: `findAll()` returns the seeded rows for the
	 * current schema; `saveObject()` upserts and reflects the write back
	 * (the PayrollRunServiceTest precedent, trimmed to what generation +
	 * reproduction both need).
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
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
			 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
			 */
			public function __construct(
				public array $rowsBySchema,
			) {
			}

			/**
			 * @param string $register Unused by the fake.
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
			 * @param array<string, mixed> $options Unused by the fake.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $options = []): array {
				return $this->rowsBySchema[$this->schema] ?? [];
			}//end findAll()

			/**
			 * @param array<string, mixed> $object The object to save.
			 * @param string|null $register Unused by the fake.
			 * @param string|null $schema Schema name.
			 * @param string|null $uuid Existing id when updating.
			 * @param bool $_rbac Unused by the fake.
			 * @param bool $_multitenancy Unused by the fake.
			 *
			 * @return array<string, mixed>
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
			 * @param string $uuid Unused by the fake.
			 * @param string|null $register Unused by the fake.
			 * @param string|null $schema Unused by the fake.
			 * @param bool $_rbac Unused by the fake.
			 * @param bool $_multitenancy Unused by the fake.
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
				return true;
			}//end deleteObject()
		};

	}//end fakeObjectService()

	/**
	 * Generate the anchor-case draft run + payslip via the REAL
	 * PayrollRunService (so the returned Payslip's `engineInputSnapshot` and
	 * figures are the genuine engine output, not hand-typed golden values),
	 * seeded into a fresh ObjectService fake.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $extraRows Extra seed rows keyed by schema (for example a settled LeaveTransaction).
	 *
	 * @return array{0: object, 1: array<string, mixed>, 2: array<string, mixed>} `[fake ObjectService, saved PayrollRun, saved Payslip]`.
	 */
	private function generateAnchorRunAndPayslip(array $extraRows = []): array {
		$fake = $this->fakeObjectService(
			$extraRows + [
				'Employee' => [
					[
						'id' => 'emp-1',
						'employeeNumber' => 'EMP-NL-0001',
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
				],
				'EmploymentContract' => [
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
				],
				'PayrollRun' => [],
				'Payslip' => [],
			]
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($fake);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		// objectService() now establishes availability first (ADR-083). A bare
		// createMock() answers a bool method with false, so without this the
		// guard trips and the test fails on a missing app, not on its subject.
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		$logger = $this->createMock(LoggerInterface::class);

		$retentionGuard = $this->createMock(PayrollRetentionGuardService::class);

		$runService = new PayrollRunService($container, $settings, new EmployerPremiumSettings($this->createMock(IAppConfig::class)), new PayrollCalculator(), new SickPayCalculator(), $retentionGuard, $logger);
		$runService->runFor('2026-02');

		$run = $fake->rowsBySchema['PayrollRun'][0];
		$payslip = $fake->rowsBySchema['Payslip'][0];

		return [$fake, $run, $payslip];
	}//end generateAnchorRunAndPayslip()

	/**
	 * Build a fully-wired PayrollReproduceService against a given
	 * ObjectService fake.
	 *
	 * @param object $fake The seeded ObjectService fake.
	 * @param \OCA\Humaniq\Payroll\PackRepository|null $packs The pack repository, or null for the bundled packs.
	 *
	 * @return PayrollReproduceService
	 */
	private function reproduceService(object $fake, ?\OCA\Humaniq\Payroll\PackRepository $packs = null): PayrollReproduceService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($fake);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		// objectService() now establishes availability first (ADR-083). A bare
		// createMock() answers a bool method with false, so without this the
		// guard trips and the test fails on a missing app, not on its subject.
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		$logger = $this->createMock(LoggerInterface::class);

		if ($packs === null) {
			return new PayrollReproduceService($container, $settings, new PayrollCalculator(), $logger);
		}

		return new PayrollReproduceService($container, $settings, new PayrollCalculator(), $logger, $packs);
	}//end reproduceService()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public function testACleanPayslipReproducesExactlyFromItsStoredSnapshot(): void {
		[$fake, , $payslip] = $this->generateAnchorRunAndPayslip();

		$service = $this->reproduceService($fake);
		$result = $service->reproduce((string)$payslip['id']);

		$this->assertSame('reproduced', $result['status']);
		$this->assertSame([], $result['mismatches']);

	}//end testACleanPayslipReproducesExactlyFromItsStoredSnapshot()

	/**
	 * humaniq#513: a settled leave sale is part of the engine input, so the
	 * stored snapshot already carries it. Reproduction must not add
	 * `leaveBuySell` onto the recomputed net a second time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-005
	 */
	public function testAPayslipWithASettledLeaveSaleReproducesExactly(): void {
		[$fake, , $payslip] = $this->generateAnchorRunAndPayslip(
			[
				'LeaveTransaction' => [
					['id' => 'txn-1', 'employeeId' => 'emp-1', 'transactionType' => 'sell', 'status' => 'settled', 'settlementPeriod' => '2026-02', 'settledAmount' => 200.00],
				],
			]
		);

		$this->assertSame(200.00, $payslip['leaveBuySell']);

		$service = $this->reproduceService($fake);
		$result = $service->reproduce((string)$payslip['id']);

		$this->assertSame([], $result['mismatches']);
		$this->assertSame('reproduced', $result['status']);

	}//end testAPayslipWithASettledLeaveSaleReproducesExactly()

	/**
	 * fixing hrmq#98: reproduction reads ONLY the stored snapshot — editing
	 * the source Employee afterwards must not change the outcome, because
	 * the reproduce path never re-reads Employee/EmploymentContract at all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public function testReproductionIsUnaffectedByALaterEmployeeEdit(): void {
		[$fake, , $payslip] = $this->generateAnchorRunAndPayslip();
		$snapshotAtGeneration = $payslip['engineInputSnapshot'];
		$this->assertTrue($snapshotAtGeneration['loonheffingskortingToegepast']);

		// Edit the source Employee AFTER generation -- taxTableColor flip,
		// exactly the hrmq#98 scenario. The fake's Employee rows are never
		// consulted by PayrollReproduceService (it only reads Payslip/
		// PayrollRun), so this mutation is here only to document intent.
		$fake->rowsBySchema['Employee'][0]['taxTableColor'] = 'groen';
		$fake->rowsBySchema['Employee'][0]['loonheffingskortingToegepast'] = false;

		$service = $this->reproduceService($fake);
		$result = $service->reproduce((string)$payslip['id']);

		$this->assertSame('reproduced', $result['status']);

		// The stored snapshot is unchanged and still carries the value used at generation.
		$stored = array_values(array_filter($fake->rowsBySchema['Payslip'], static fn (array $row): bool => (string)$row['id'] === (string)$payslip['id']));
		$this->assertSame($snapshotAtGeneration, $stored[0]['engineInputSnapshot']);
		$this->assertTrue($stored[0]['engineInputSnapshot']['loonheffingskortingToegepast']);

	}//end testReproductionIsUnaffectedByALaterEmployeeEdit()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public function testATamperedNettoPayIsCaughtAndNamed(): void {
		[$fake, , $payslip] = $this->generateAnchorRunAndPayslip();

		// Simulate a direct-in-register tamper of the sealed figure.
		foreach ($fake->rowsBySchema['Payslip'] as $i => $row) {
			if ((string)($row['id'] ?? '') === (string)$payslip['id']) {
				$fake->rowsBySchema['Payslip'][$i]['nettoPay'] = ((float)$row['nettoPay']) + 0.01;
			}
		}

		$service = $this->reproduceService($fake);
		$result = $service->reproduce((string)$payslip['id']);

		$this->assertSame('mismatch', $result['status']);
		$components = array_column($result['mismatches'], 'component');
		$this->assertContains('nettoPay', $components);

	}//end testATamperedNettoPayIsCaughtAndNamed()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public function testAHandEnteredPayslipWithNoSnapshotIsRefused(): void {
		$fake = $this->fakeObjectService(
			[
				'PayrollRun' => [],
				'Payslip' => [
					[
						'id' => 'hand-entered-1',
						'payrollRunId' => null,
						'engineInputSnapshot' => null,
						'nettoPay' => 2500.00,
					],
				],
			]
		);

		$service = $this->reproduceService($fake);
		$result = $service->reproduce('hand-entered-1');

		$this->assertSame('refused', $result['status']);
		$this->assertStringContainsString('engineInputSnapshot', $result['message']);
		$this->assertStringContainsString('(payrollRunId: null)', $result['message'], 'a payslip without a run says so');

	}//end testAHandEnteredPayslipWithNoSnapshotIsRefused()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public function testAnUnknownPayslipIsRefused(): void {
		$fake = $this->fakeObjectService(['PayrollRun' => [], 'Payslip' => []]);
		$service = $this->reproduceService($fake);

		$result = $service->reproduce('does-not-exist');

		$this->assertSame('refused', $result['status']);

	}//end testAnUnknownPayslipIsRefused()

	/**
	 * Overwrite one field of the generated run or payslip in the fake.
	 *
	 * @param object $fake   The fake ObjectService.
	 * @param string $schema The schema.
	 * @param string $field  The field.
	 * @param mixed  $value  The new value.
	 *
	 * @return void
	 */
	private function tamper(object $fake, string $schema, string $field, mixed $value): void {
		$fake->rowsBySchema[$schema][0][$field] = $value;
	}//end tamper()

	/**
	 * A run with a legacy engineVersion without a pack version is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public function testALegacyEngineVersionIsRefused(): void {
		[$fake, , $payslip] = $this->generateAnchorRunAndPayslip();
		$this->tamper($fake, 'PayrollRun', 'engineVersion', 'nl-2026');

		$result = $this->reproduceService($fake)->reproduce((string)$payslip['id']);

		$this->assertSame('refused', $result['status']);
		$this->assertStringContainsString('legacy, pre-jurisdiction-packs) engineVersion "nl-2026"', $result['message']);
	}//end testALegacyEngineVersionIsRefused()

	/**
	 * A run computed with another pack version than the one available now is refused as drifted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public function testADriftedArtefactIsRefused(): void {
		[$fake, , $payslip] = $this->generateAnchorRunAndPayslip();
		$this->tamper($fake, 'PayrollRun', 'engineVersion', 'nl-2026@0.0.1');

		$result = $this->reproduceService($fake)->reproduce((string)$payslip['id']);

		$this->assertSame('refused', $result['status']);
		$this->assertStringStartsWith('Het artefact is gedreven: de run is berekend met "nl-2026@0.0.1"', $result['message']);
	}//end testADriftedArtefactIsRefused()

	/**
	 * A snapshot that does not decode is refused with the reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public function testAnUndecodableSnapshotIsRefused(): void {
		[$fake, , $payslip] = $this->generateAnchorRunAndPayslip();
		$this->tamper($fake, 'Payslip', 'engineInputSnapshot', '{not json');

		$result = $this->reproduceService($fake)->reproduce((string)$payslip['id']);

		$this->assertSame('refused', $result['status']);
		$this->assertStringStartsWith('engineInputSnapshot kon niet gedecodeerd worden: ', $result['message']);
	}//end testAnUndecodableSnapshotIsRefused()

	/**
	 * A snapshot naming a jurisdiction without a pack is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public function testASnapshotWithoutAPackIsRefused(): void {
		[$fake, , $payslip] = $this->generateAnchorRunAndPayslip();
		$snapshot = $payslip['engineInputSnapshot'];
		$snapshot['jurisdiction'] = 'XX';
		$this->tamper($fake, 'Payslip', 'engineInputSnapshot', $snapshot);

		$result = $this->reproduceService($fake)->reproduce((string)$payslip['id']);

		$this->assertSame('refused', $result['status']);
		$this->assertStringStartsWith('Geen jurisdictiepack beschikbaar voor XX 2026-02', $result['message']);
	}//end testASnapshotWithoutAPackIsRefused()

	/**
	 * A pack whose tax tables cannot be loaded is refused, naming the tables.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public function testAPackWithoutItsTablesIsRefused(): void {
		[$fake, , $payslip] = $this->generateAnchorRunAndPayslip();
		$pack = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Standards/packs/nl-2026.pack.json'), true);
		$pack['tables'] = 'nl-2026-missing';
		$packs = new \OCA\Humaniq\Payroll\PackRepository(
			new class(new \OCA\Humaniq\Payroll\JurisdictionPack($pack)) implements \OCA\Humaniq\Payroll\PackSourceInterface {
				/**
				 * The source.
				 *
				 * @param \OCA\Humaniq\Payroll\JurisdictionPack $pack The pack.
				 */
				public function __construct(
					private readonly \OCA\Humaniq\Payroll\JurisdictionPack $pack,
				) {
				}//end __construct()

				/**
				 * The active pack.
				 *
				 * @param string $jurisdiction The jurisdiction.
				 * @param int    $taxYear      The tax year.
				 *
				 * @return \OCA\Humaniq\Payroll\JurisdictionPack|null
				 */
				public function activePack(string $jurisdiction, int $taxYear): ?\OCA\Humaniq\Payroll\JurisdictionPack {
					return $this->pack;
				}//end activePack()
			}
		);

		$result = $this->reproduceService($fake, $packs)->reproduce((string)$payslip['id']);

		$this->assertSame('refused', $result['status']);
		$this->assertStringStartsWith('Belastingtabellen "nl-2026-missing" konden niet geladen worden: ', $result['message']);
	}//end testAPackWithoutItsTablesIsRefused()

	/**
	 * A settled retro adjustment is added to the recomputed net, so a payslip
	 * carrying one still reproduces exactly.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	public function testAPayslipWithARetroAdjustmentReproducesExactly(): void {
		[$fake, , $payslip] = $this->generateAnchorRunAndPayslip(
			[
				'PayrollAdjustment' => [
					['id' => 'adj-1', 'employeeId' => 'emp-1', 'originalPeriod' => '2026-01', 'status' => 'applied', 'settlementPeriod' => '2026-02', 'deltaNet' => 201.17],
				],
			]
		);
		$this->assertSame(201.17, $payslip['retroAdjustment']);

		$result = $this->reproduceService($fake)->reproduce((string)$payslip['id']);

		$this->assertSame('reproduced', $result['status']);

		$this->tamper($fake, 'Payslip', 'retroAdjustment', 1.00);
		$tampered = $this->reproduceService($fake)->reproduce((string)$payslip['id']);
		$this->assertSame('mismatch', $tampered['status']);
	}//end testAPayslipWithARetroAdjustmentReproducesExactly()

}//end class
