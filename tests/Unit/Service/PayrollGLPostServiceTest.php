<?php

/**
 * Unit tests for PayrollGLPostService.
 *
 * Pins the payroll-glpost-shillinq contract: the D2 balanced-entry math
 * (including the remainder and zero-line-dropping edge cases), the D7
 * duck-typed skip path when shillinq is absent, the D6 idempotency pre-check
 * (double invocation, stale-pending recovery, journalNumber adoption), and
 * the failed-closed path on inconsistent run totals. Drives the service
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
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayrollBookkeepingSettings;
use OCA\Humaniq\Service\PayrollGLPostService;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Standards\RuleEngine;
use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use OCA\Humaniq\Service\Connection\ConnectionReporter;
use OCP\App\IAppManager;
use OCP\AppFramework\Services\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Tests\Unit\Service\Support\InMemoryLocks;
use OCP\Lock\ILockingProvider;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for PayrollGLPostService.
 *
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
 */
class PayrollGLPostServiceTest extends TestCase {

	/**
	 * Build a fake ObjectService double: `findAll()` returns the seeded rows
	 * for the current schema, `saveObject()` records every write (assignable
	 * to a generated id when no uuid is given) and reflects it back into the
	 * seeded rows so a subsequent idempotency probe within the same test sees
	 * it. Optionally throws on the `JournalEntry` schema to simulate shillinq
	 * being unavailable (design.md D7).
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
	 * @param bool $shillinqThrows Whether JournalEntry access throws.
	 *
	 * @return object The fake ObjectService.
	 */
	private function fakeObjectService(array $rowsBySchema = [], bool $shillinqThrows = false): object {
		return new class($rowsBySchema, $shillinqThrows) {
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
			 * Schemas whose filtered lookups fail; the availability probe is unfiltered.
			 *
			 * @var array<int, string>
			 */
			public array $lookupFails = [];

			/**
			 * Schemas whose save throws, as a store that refuses the write.
			 *
			 * @var array<int, string>
			 */
			public array $saveFails = [];

			/**
			 * Filter fields whose lookups fail, whatever the schema.
			 *
			 * @var array<int, string>
			 */
			public array $filterFails = [];

			/**
			 * Schemas whose every lookup fails, filtered or not.
			 *
			 * @var array<int, string>
			 */
			public array $findFails = [];

			/**
			 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
			 * @param bool $shillinqThrows Whether JournalEntry access throws.
			 */
			public function __construct(
				private array $rowsBySchema,
				private readonly bool $shillinqThrows,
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
			 *
			 * @throws \RuntimeException When simulating shillinq unavailability.
			 */
			public function findAll(array $options = []): array {
				if ($this->schema === 'JournalEntry' && $this->shillinqThrows === true) {
					throw new \RuntimeException('shillinq register unavailable');
				}

				if (in_array($this->schema, $this->findFails, true) === true || array_intersect(array_keys((array)($options['filters'] ?? [])), $this->filterFails) !== []) {
					throw new \RuntimeException('lookup failed');
				}

				if (isset($options['filters']) === true && in_array($this->schema, $this->lookupFails, true) === true) {
					throw new \RuntimeException('lookup failed');
				}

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
			 *
			 * @throws \RuntimeException When simulating shillinq unavailability.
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
				if ($targetSchema === 'JournalEntry' && $this->shillinqThrows === true) {
					throw new \RuntimeException('shillinq register unavailable');
				}

				if (in_array($targetSchema, $this->saveFails, true) === true) {
					throw new \RuntimeException('shillinq refused the write');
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

		};

	}//end fakeObjectService()

	/**
	 * Build a fully-wired PayrollGLPostService plus its fake ObjectService
	 * double (for assertions on what was saved).
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rowsBySchema Seed rows keyed by schema.
	 * @param bool $shillinqThrows Whether JournalEntry access throws.
	 * @param bool $shillinqInstalled Whether IAppManager::isInstalled('shillinq') returns true.
	 * @param ConnectionReporter|null $connections The connection reporter, if any.
	 * @param array<string, string> $appValues App config values by key (unset keys answer their default).
	 *
	 * @return array{0: PayrollGLPostService, 1: object}
	 */
	private function service(array $rowsBySchema = [], bool $shillinqThrows = false, bool $shillinqInstalled = true, ?ConnectionReporter $connections = null, array $appValues = []): array {
		$fake = $this->fakeObjectService($rowsBySchema, $shillinqThrows);

		$container = $this->createMock(ContainerInterface::class);
		$locks = new InMemoryLocks();
		$container->method('get')->willReturnCallback(static fn (string $id): object => match ($id) {
			'OCA\OpenRegister\Service\ObjectService' => $fake,
			ILockingProvider::class => $locks,
		});

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn($shillinqInstalled);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		// objectService() now establishes availability first (ADR-083). A bare
		// createMock() answers a bool method with false, so without this the
		// guard trips and the test fails on a missing app, not on its subject.
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		$logger = $this->createMock(LoggerInterface::class);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getAppValueString')->willReturnCallback(static fn (string $key, string $default = ''): string => ($appValues[$key] ?? $default));

		return [new PayrollGLPostService($container, $appManager, $settings, new PayrollBookkeepingSettings($appConfig), $logger, $connections), $fake];
	}//end service()

	/**
	 * The seeded 2026-05 approved-run fixture (design.md's worked example
	 * totals), overridable per test.
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function payrollRun(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'run-1',
				'period' => '2026-05',
				'administrationId' => 'ADM-001',
				'status' => 'approved',
				'totalGross' => 3800.00,
				'totalEmployerCharges' => 649.80,
				'totalLoonheffing' => 1102.00,
				'totalNet' => 2698.00,
			],
			$overrides
		);

	}//end payrollRun()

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
	 * @return void
	 */
	public function testBuildLinesProducesTheBalancedEntryFromDesignsWorkedExample(): void {
		[$service] = $this->service();
		$built = $service->buildLines($this->payrollRun());

		$this->assertNull($built['error']);
		$this->assertCount(4, $built['lines']);

		$bySide = [];
		$descriptions = [];
		foreach ($built['lines'] as $line) {
			$bySide[$line['accountNumber']] = $line['amount'];
			$descriptions[$line['accountNumber']] = $line['description'];
		}

		$this->assertSame('Loonkosten bruto', $descriptions['4001']);
		$this->assertSame('Werkgeverslasten sociale premies', $descriptions['4002']);
		$this->assertEqualsWithDelta(3800.00, $bySide['4001'], 0.001);
		$this->assertEqualsWithDelta(649.80, $bySide['4002'], 0.001);
		$this->assertEqualsWithDelta(1102.00, $bySide['1701'], 0.001);
		$this->assertEqualsWithDelta(3347.80, $bySide['1702'], 0.001);

		$debitTotal = array_sum(array_map(static fn (array $l): float => ($l['side'] === 'debit' ? $l['amount'] : 0.0), $built['lines']));
		$creditTotal = array_sum(array_map(static fn (array $l): float => ($l['side'] === 'credit' ? $l['amount'] : 0.0), $built['lines']));
		$this->assertEqualsWithDelta($debitTotal, $creditTotal, 0.001);
		$this->assertEqualsWithDelta(4449.80, $debitTotal, 0.001);

		$this->assertEqualsWithDelta(4449.80, $built['glExpensePosted'], 0.001);
		$this->assertEqualsWithDelta(1751.80, $built['glLiabilityPosted'], 0.001);

	}//end testBuildLinesProducesTheBalancedEntryFromDesignsWorkedExample()

	/**
	 * @return void
	 */
	public function testBuildLinesFailsClosedOnNegativeRemainder(): void {
		[$service] = $this->service();
		$built = $service->buildLines($this->payrollRun(['totalLoonheffing' => 5000.00]));

		$this->assertNotNull($built['error']);
		$this->assertSame([], $built['lines']);
		$this->assertNull($built['glExpensePosted']);

	}//end testBuildLinesFailsClosedOnNegativeRemainder()

	/**
	 * @return void
	 */
	public function testBuildLinesFailsClosedOnMissingTotal(): void {
		[$service] = $this->service();
		$run = $this->payrollRun();
		unset($run['totalNet']);

		$built = $service->buildLines($run);

		$this->assertNotNull($built['error']);
		$this->assertSame([], $built['lines']);

	}//end testBuildLinesFailsClosedOnMissingTotal()

	/**
	 * @return void
	 */
	public function testBuildLinesFailsClosedOnNonNumericTotal(): void {
		[$service] = $this->service();
		$built = $service->buildLines($this->payrollRun(['totalGross' => 'oops']));

		$this->assertNotNull($built['error']);

	}//end testBuildLinesFailsClosedOnNonNumericTotal()

	/**
	 * @return void
	 */
	public function testBuildLinesDropsZeroAmountLines(): void {
		[$service] = $this->service();
		$built = $service->buildLines($this->payrollRun(['totalEmployerCharges' => 0.0]));

		$this->assertNull($built['error']);
		$this->assertNotContains('4002', array_column($built['lines'], 'accountNumber'));
		$this->assertCount(3, $built['lines']);

	}//end testBuildLinesDropsZeroAmountLines()

	/**
	 * @return void
	 */
	public function testPostRunPostsSuccessfullyAndUpdatesTheRun(): void {
		[$service, $fake] = $this->service();

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('posted', $result['status']);
		$this->assertNotNull($result['journalEntryId']);

		$journalSaves = $this->savedFor($fake, 'JournalEntry');
		$this->assertCount(1, $journalSaves);
		$this->assertSame('HRMQ-LOON-2026-05-ADM-001', $journalSaves[0]['journalNumber']);
		$this->assertSame('draft', $journalSaves[0]['state']);
		$this->assertSame('manual', $journalSaves[0]['journalType']);
		$this->assertSame('ADM-001', $journalSaves[0]['administrationId']);

		$runSaves = $this->savedFor($fake, 'PayrollRun');
		$this->assertCount(1, $runSaves);
		$this->assertEqualsWithDelta(4449.80, $runSaves[0]['glExpensePosted'], 0.001);
		$this->assertEqualsWithDelta(1751.80, $runSaves[0]['glLiabilityPosted'], 0.001);
		$this->assertSame('posted', $runSaves[0]['status']);

		// The run is claimed with a pending GL post before shillinq is
		// written, and that same GL post is then settled as posted.
		$glPostSaves = $this->savedFor($fake, 'PayrollGLPost');
		$this->assertCount(2, $glPostSaves);
		$this->assertSame('pending', $glPostSaves[0]['status']);
		$this->assertSame('posted', $glPostSaves[1]['status']);
		$this->assertSame($glPostSaves[0]['id'], $glPostSaves[1]['id']);

	}//end testPostRunPostsSuccessfullyAndUpdatesTheRun()

	/**
	 * Once posted, the run as saved reconciles: the real rule engine raises
	 * no GL reconciliation finding for it, and would for a posting that does
	 * not match its totals.
	 *
	 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
	 *
	 * @return void
	 */
	public function testAPostedRunPassesTheReconciliationRule(): void {
		[$service, $fake] = $this->service();
		$this->assertSame('posted', $service->postRun($this->payrollRun())['status']);

		$posted = array_merge($this->payrollRun(), $this->savedFor($fake, 'PayrollRun')[0]);
		$this->assertSame('posted', $posted['status']);

		RuleEngine::reset();
		$ruleIds = static fn (array $run): array => array_map(static fn ($v): string => $v->ruleId, RuleEngine::evaluate('PayrollRun', $run, ['jurisdiction' => 'NL']));
		$this->assertNotContains('xc-payroll-gl-reconciliation', $ruleIds($posted));
		$this->assertContains('xc-payroll-gl-reconciliation', $ruleIds(array_merge($posted, ['glExpensePosted' => 4400.00])));
		RuleEngine::reset();

	}//end testAPostedRunPassesTheReconciliationRule()

	/**
	 * The journal names humaniq as its sub-ledger, so shillinq's payroll
	 * control-account role lets it post (humaniq#549, shillinq#1776), and the
	 * exact payload passes shillinq's real JournalEntry schema.
	 *
	 * @return void
	 */
	public function testThePayrollJournalNamesHumaniqAsItsSourceLedgerAndFitsShillinqsSchema(): void {
		[$service, $fake] = $this->service();

		$service->postRun($this->payrollRun());

		$journalSaves = $this->savedFor($fake, 'JournalEntry');
		$this->assertCount(1, $journalSaves);
		$this->assertSame('humaniq', ($journalSaves[0]['sourceApp'] ?? null));

		$fixture = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/shillinq/journal-entry-schema.json'), true);
		$schema = $fixture['JournalEntry'];
		$this->assertContains('humaniq', $schema['properties']['sourceApp']['enum']);
		$this->assertSame([], RegisterSchemaValidator::errorsAgainst($schema, $journalSaves[0]));

	}//end testThePayrollJournalNamesHumaniqAsItsSourceLedgerAndFitsShillinqsSchema()

	/**
	 * @return void
	 */
	public function testPostRunFailsClosedOnInconsistentTotalsWithoutTouchingShillinq(): void {
		[$service, $fake] = $this->service();

		$result = $service->postRun($this->payrollRun(['totalLoonheffing' => 5000.00]));

		$this->assertSame('failed', $result['status']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));

		$glPostSaves = $this->savedFor($fake, 'PayrollGLPost');
		$this->assertCount(1, $glPostSaves);
		$this->assertSame('failed', $glPostSaves[0]['status']);
		$this->assertStringStartsWith('Inconsistente runtotalen: loonheffing + netto', $glPostSaves[0]['errorMessage']);
		$this->assertSame($glPostSaves[0]['errorMessage'], $result['message']);

	}//end testPostRunFailsClosedOnInconsistentTotalsWithoutTouchingShillinq()

	/**
	 * Runs whose totals cannot make a journal: one negative total, or
	 * nothing on the debit side.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function unpostableTotals(): array {
		return [
			'negative gross and net' => [['totalGross' => -100.0, 'totalEmployerCharges' => 0.0, 'totalLoonheffing' => 0.0, 'totalNet' => -100.0], 'Negatief runtotaal: PayrollRun-veld "totalGross" is -100.00; een loonjournaalpost boekt geen negatieve bedragen.'],
			'negative employer charges' => [['totalEmployerCharges' => -0.01], 'Negatief runtotaal: PayrollRun-veld "totalEmployerCharges" is -0.01; een loonjournaalpost boekt geen negatieve bedragen.'],
			'negative wage tax' => [['totalLoonheffing' => -50.0], 'Negatief runtotaal: PayrollRun-veld "totalLoonheffing" is -50.00; een loonjournaalpost boekt geen negatieve bedragen.'],
			'negative net' => [['totalLoonheffing' => 1500.0, 'totalNet' => -50.0], 'Negatief runtotaal: PayrollRun-veld "totalNet" is -50.00; een loonjournaalpost boekt geen negatieve bedragen.'],
			'negative net as text' => [['totalNet' => '-12.5'], 'Negatief runtotaal: PayrollRun-veld "totalNet" is -12.50; een loonjournaalpost boekt geen negatieve bedragen.'],
			'negative reimbursements' => [['totalReimbursements' => -25.0], 'Negatief runtotaal: PayrollRun-veld "totalReimbursements" is -25.00; een loonjournaalpost boekt geen negatieve bedragen.'],
			'a missing total before a negative one' => [['totalGross' => -100.0, 'totalNet' => null], 'PayrollRun-veld "totalNet" ontbreekt of is niet numeriek.'],
			'all totals zero' => [['totalGross' => 0, 'totalEmployerCharges' => 0.0, 'totalLoonheffing' => '0', 'totalNet' => 0.0], 'Runtotalen zijn nul: bruto, werkgeverslasten en declaraties samen 0,00; er is geen loonjournaalpost te boeken.'],
			'totals that round to zero' => [['totalGross' => 0.004, 'totalEmployerCharges' => 0.0, 'totalLoonheffing' => 0.0, 'totalNet' => 0.0, 'totalReimbursements' => 0.0], 'Runtotalen zijn nul: bruto, werkgeverslasten en declaraties samen 0,00; er is geen loonjournaalpost te boeken.'],
		];

	}//end unpostableTotals()

	/**
	 * @param array<string, mixed> $totals  The run totals.
	 * @param string               $message The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('unpostableTotals')]
	public function testBuildLinesRefusesTotalsThatCannotMakeAJournal(array $totals, string $message): void {
		[$service] = $this->service();
		$built = $service->buildLines($this->payrollRun($totals));

		$this->assertSame(['lines' => [], 'error' => $message, 'glExpensePosted' => null, 'glLiabilityPosted' => null], $built);

	}//end testBuildLinesRefusesTotalsThatCannotMakeAJournal()

	/**
	 * @param array<string, mixed> $totals  The run totals.
	 * @param string               $message The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('unpostableTotals')]
	public function testPostRunRefusesTotalsThatCannotMakeAJournalAndLeavesTheRunApproved(array $totals, string $message): void {
		[$service, $fake] = $this->service(['PayrollRun' => [$this->payrollRun($totals)]]);

		$result = $service->postRun($this->payrollRun($totals));

		$this->assertSame('failed', $result['status']);
		$this->assertSame($message, $result['message']);
		$this->assertNull($result['journalEntryId']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));
		$this->assertCount(0, $this->savedFor($fake, 'PayrollRun'));
		$this->assertSame([['payrollRunId' => 'run-1', 'period' => '2026-05', 'status' => 'failed', 'errorMessage' => $message, 'id' => 'generated-PayrollGLPost-1']], $this->savedFor($fake, 'PayrollGLPost'));

	}//end testPostRunRefusesTotalsThatCannotMakeAJournalAndLeavesTheRunApproved()

	/**
	 * Zero is refused for the journal as a whole, not per total: a run with
	 * no wage tax, no employer charges, or only reimbursements still posts.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, float>}>
	 */
	public static function postableEdgeTotals(): array {
		return [
			'no wage tax' => [['totalLoonheffing' => 0.0, 'totalNet' => 3800.0], ['4001' => 3800.0, '4002' => 649.8, '1702' => 4449.8]],
			'no employer charges' => [['totalEmployerCharges' => 0.0], ['4001' => 3800.0, '1701' => 1102.0, '1702' => 2698.0]],
			'only reimbursements' => [['totalGross' => 0.0, 'totalEmployerCharges' => 0.0, 'totalLoonheffing' => 0.0, 'totalNet' => 50.0, 'totalReimbursements' => 50.0], ['4010' => 50.0, '1702' => 50.0]],
			'only employer charges' => [['totalGross' => 0.0, 'totalEmployerCharges' => 10.0, 'totalLoonheffing' => 0.0, 'totalNet' => 0.0], ['4002' => 10.0, '1702' => 10.0]],
			'one cent of gross' => [['totalGross' => 0.01, 'totalEmployerCharges' => 0.0, 'totalLoonheffing' => 0.0, 'totalNet' => 0.01], ['4001' => 0.01, '1702' => 0.01]],
			'negative zero' => [['totalEmployerCharges' => -0.0, 'totalReimbursements' => -0.004], ['4001' => 3800.0, '1701' => 1102.0, '1702' => 2698.0]],
		];

	}//end postableEdgeTotals()

	/**
	 * @param array<string, mixed> $totals   The run totals.
	 * @param array<string, float> $expected Amount per account.
	 *
	 * @return void
	 */
	#[DataProvider('postableEdgeTotals')]
	public function testBuildLinesStillPostsZeroTotalsInsideAJournalWithADebit(array $totals, array $expected): void {
		[$service] = $this->service();
		$built = $service->buildLines($this->payrollRun($totals));

		$this->assertNull($built['error']);
		$this->assertSame($expected, array_column($built['lines'], 'amount', 'accountNumber'));

	}//end testBuildLinesStillPostsZeroTotalsInsideAJournalWithADebit()

	/**
	 * REQ-RCPT-008 "The journal books the VAT apart": the hotel claim of
	 * 121.00 with 21.00 VAT books 100.00 on the reimbursements account and
	 * 21.00 on the VAT account; the debits still equal the credits, and the
	 * VAT never exceeds the reimbursements.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/receipt-ocr/spec.md#requirement-a-claim-shall-record-its-vat-and-finance-shall-see-the-vat-to-reclaim-per-period-req-rcpt-008
	 */
	public function testTheJournalBooksTheVatApart(): void {
		[$service] = $this->service();
		$totals = ['totalGross' => 0.0, 'totalEmployerCharges' => 0.0, 'totalLoonheffing' => 0.0, 'totalNet' => 121.0, 'totalReimbursements' => 121.0];

		$built = $service->buildLines($this->payrollRun($totals), [], 2100);
		$this->assertNull($built['error']);
		$this->assertSame(['4010' => 100.0, '1520' => 21.0, '1702' => 121.0], array_column($built['lines'], 'amount', 'accountNumber'));
		$this->assertSame(121.0, $built['glExpensePosted']);

		$capped = $service->buildLines($this->payrollRun($totals), [], 50000);
		$this->assertSame(['1520' => 121.0, '1702' => 121.0], array_column($capped['lines'], 'amount', 'accountNumber'));

	}//end testTheJournalBooksTheVatApart()

	/**
	 * postRun reads the VAT of the claims the run reimburses from the register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/receipt-ocr/spec.md#requirement-a-claim-shall-record-its-vat-and-finance-shall-see-the-vat-to-reclaim-per-period-req-rcpt-008
	 */
	public function testPostRunBooksTheVatOfTheRunsClaims(): void {
		[$service, $fake] = $this->service(
			[
				'Expense' => [
					['id' => 'exp-hotel', 'payrollRunId' => 'run-1', 'amount' => 121.0, 'vatAmount' => 21.0],
					['id' => 'exp-other-run', 'payrollRunId' => 'run-2', 'amount' => 50.0, 'vatAmount' => 9.0],
					['id' => 'exp-novat', 'payrollRunId' => 'run-1', 'amount' => 20.0, 'vatAmount' => null],
				],
			]
		);

		$result = $service->postRun($this->payrollRun(['totalNet' => 2839.0, 'totalReimbursements' => 141.0]));

		$this->assertSame('posted', $result['status']);
		$journal = $this->savedFor($fake, 'JournalEntry')[0];
		$amounts = array_column($journal['lines'], 'amount', 'accountNumber');
		$this->assertSame(120.0, $amounts['4010']);
		$this->assertSame(21.0, $amounts['1520']);

	}//end testPostRunBooksTheVatOfTheRunsClaims()

	/**
	 * @return void
	 */
	public function testPostRunRecordsSkippedNoShillinqWhenNotInstalled(): void {
		[$service, $fake] = $this->service(shillinqInstalled: false);

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('skipped-no-shillinq', $result['status']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));

		$glPostSaves = $this->savedFor($fake, 'PayrollGLPost');
		$this->assertCount(1, $glPostSaves);
		$this->assertSame('skipped-no-shillinq', $glPostSaves[0]['status']);

		// The run stays approved (retryable) -- no PayrollRun write on the skip path.
		$this->assertCount(0, $this->savedFor($fake, 'PayrollRun'));

	}//end testPostRunRecordsSkippedNoShillinqWhenNotInstalled()

	/**
	 * @return void
	 */
	public function testPostRunRecordsSkippedNoShillinqWhenRegisterUnresolvable(): void {
		[$service, $fake] = $this->service(shillinqThrows: true);

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('skipped-no-shillinq', $result['status']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));

	}//end testPostRunRecordsSkippedNoShillinqWhenRegisterUnresolvable()

	/**
	 * @return void
	 */
	public function testPostRunIsIdempotentOnDoubleInvocation(): void {
		[$service, $fake] = $this->service();
		$run = $this->payrollRun();

		$first = $service->postRun($run);
		$second = $service->postRun($run);

		$this->assertSame('posted', $first['status']);
		$this->assertSame('posted', $second['status']);
		$this->assertSame($first['journalEntryId'], $second['journalEntryId']);

		// Exactly one shillinq JournalEntry ever gets created, despite two invocations.
		$this->assertCount(1, $this->savedFor($fake, 'JournalEntry'));

	}//end testPostRunIsIdempotentOnDoubleInvocation()

	/**
	 * @return void
	 */
	public function testPostRunAdoptsExistingJournalEntryByNumberInsteadOfDuplicating(): void {
		[$builder] = $this->service();
		$rows = [
			'JournalEntry' => [
				['id' => 'je-existing', 'journalNumber' => 'HRMQ-LOON-2026-05-ADM-001', 'lines' => $builder->buildLines($this->payrollRun())['lines']],
			],
		];
		[$service, $fake] = $this->service($rows);

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('posted', $result['status']);
		$this->assertSame('je-existing', $result['journalEntryId']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));

	}//end testPostRunAdoptsExistingJournalEntryByNumberInsteadOfDuplicating()

	/**
	 * An existing JournalEntry with other totals is not adopted.
	 *
	 * @return void
	 */
	public function testAJournalEntryWithOtherTotalsIsNotAdopted(): void {
		[$builder] = $this->service();
		$lines = $builder->buildLines($this->payrollRun())['lines'];
		$lines[0]['amount'] = ((float)$lines[0]['amount'] + 1);
		[$service, $fake] = $this->service(['JournalEntry' => [['id' => 'je-other', 'journalNumber' => 'HRMQ-LOON-2026-05-ADM-001', 'lines' => $lines]]]);

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('failed', $result['status']);
		$this->assertStringContainsString('niet overgenomen', (string)$result['message']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));
	}//end testAJournalEntryWithOtherTotalsIsNotAdopted()

	/**
	 * @return void
	 */
	public function testAFailedJournalEntryLookupCreatesNoJournalEntry(): void {
		[$service, $fake] = $this->service();
		$fake->lookupFails = ['JournalEntry'];

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('failed', $result['status']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));
	}//end testAFailedJournalEntryLookupCreatesNoJournalEntry()

	/**
	 * @return void
	 */
	public function testAFailedJournalEntryLookupLeavesAStalePendingGlPostAlone(): void {
		[$service, $fake] = $this->service(['PayrollGLPost' => [['id' => 'gp-1', 'payrollRunId' => 'run-1', 'period' => '2026-05', 'status' => 'pending']]]);
		$fake->lookupFails = ['JournalEntry'];

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('pending', $result['status']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));
		$this->assertCount(0, $this->savedFor($fake, 'PayrollGLPost'));
	}//end testAFailedJournalEntryLookupLeavesAStalePendingGlPostAlone()

	/**
	 * @return void
	 */
	public function testAFailedGlPostLookupWritesNothing(): void {
		[$service, $fake] = $this->service();
		$fake->lookupFails = ['PayrollGLPost'];

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('pending', $result['status']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));
		$this->assertCount(0, $this->savedFor($fake, 'PayrollGLPost'));
	}//end testAFailedGlPostLookupWritesNothing()

	/**
	 * @return void
	 */
	public function testStalePendingGlPostIsSupersededThenAFreshAttemptSucceeds(): void {
		$rows = [
			'PayrollGLPost' => [
				['id' => 'gp-1', 'payrollRunId' => 'run-1', 'period' => '2026-05', 'status' => 'pending'],
			],
		];
		[$service, $fake] = $this->service($rows);

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('posted', $result['status']);

		$glPostSaves = $this->savedFor($fake, 'PayrollGLPost');
		$statuses = array_column($glPostSaves, 'status');
		$this->assertContains('failed', $statuses);
		$this->assertContains('posted', $statuses);

	}//end testStalePendingGlPostIsSupersededThenAFreshAttemptSucceeds()

	/**
	 * @return void
	 */
	public function testAlreadyPostedRunIsANoOp(): void {
		$rows = [
			'PayrollGLPost' => [
				['id' => 'gp-1', 'payrollRunId' => 'run-1', 'period' => '2026-05', 'status' => 'posted', 'journalEntryId' => 'je-1'],
			],
		];
		[$service, $fake] = $this->service($rows);

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('posted', $result['status']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));
		$this->assertCount(0, $this->savedFor($fake, 'PayrollGLPost'));
		$this->assertCount(0, $this->savedFor($fake, 'PayrollRun'));

	}//end testAlreadyPostedRunIsANoOp()

	/**
	 * @return void
	 */
	public function testSkippedNoShillinqIsSupersededByASuccessfulRetryOnceShillinqIsInstalled(): void {
		// First invocation: shillinq absent -> skipped-no-shillinq, run stays approved.
		$rowsBySchema = [];
		[$serviceWithoutShillinq, $fakeWithoutShillinq] = $this->service($rowsBySchema, false, false);
		$first = $serviceWithoutShillinq->postRun($this->payrollRun());

		$this->assertSame('skipped-no-shillinq', $first['status']);

		// Second invocation, same PayrollGLPost history carried over: shillinq is now
		// installed, so the retry supersedes the skip and posts successfully
		// (design.md D6/D7 -- a skip must not become permanent).
		$rowsBySchema = ['PayrollGLPost' => $this->savedFor($fakeWithoutShillinq, 'PayrollGLPost')];
		[$serviceWithShillinq, $fakeWithShillinq] = $this->service($rowsBySchema, false, true);
		$second = $serviceWithShillinq->postRun($this->payrollRun());

		$this->assertSame('posted', $second['status']);
		$this->assertCount(1, $this->savedFor($fakeWithShillinq, 'JournalEntry'));

	}//end testSkippedNoShillinqIsSupersededByASuccessfulRetryOnceShillinqIsInstalled()

	/**
	 * @return void
	 */
	public function testPostApprovedRunsSelectsOnlyApprovedRunsForTheGivenPeriod(): void {
		$rows = [
			'PayrollRun' => [
				$this->payrollRun(['id' => 'run-a', 'period' => '2026-04']),
				$this->payrollRun(['id' => 'run-b', 'period' => '2026-05']),
				$this->payrollRun(['id' => 'run-c', 'period' => '2026-05', 'status' => 'draft']),
			],
		];
		[$service] = $this->service($rows);

		$results = $service->postApprovedRuns('2026-05');

		$this->assertCount(1, $results);
		$this->assertSame('run-b', $results[0]['runId']);

	}//end testPostApprovedRunsSelectsOnlyApprovedRunsForTheGivenPeriod()

	/**
	 * The run's allocation lines, for the cost-allocation journal tests:
	 * 3800.00 gross and 649.80 charges over CC-100 and CC-200/PRJ-7.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function allocationRows(): array {
		return [
			['id' => 'wca-1', 'payrollRunId' => 'run-1', 'payslipId' => 'slip-1', 'costCenter' => 'CC-100', 'projectId' => null, 'gross' => 2280.00, 'employerCharges' => 389.88, 'totalCost' => 2669.88],
			['id' => 'wca-2', 'payrollRunId' => 'run-1', 'payslipId' => 'slip-1', 'costCenter' => 'CC-200', 'projectId' => 'PRJ-7', 'gross' => 1520.00, 'employerCharges' => 259.92, 'totalCost' => 1779.92],
			['id' => 'wca-other', 'payrollRunId' => 'run-other', 'payslipId' => 'slip-9', 'costCenter' => 'CC-900', 'projectId' => null, 'gross' => 999.00, 'employerCharges' => 1.00, 'totalCost' => 1000.00],
		];
	}//end allocationRows()

	/**
	 * payroll-cost-allocation REQ-PCA-002: a run allocated over two cost
	 * centres books a gross and an employer-charges debit line for each,
	 * with its codes; the liability lines stay totals and the journal
	 * balances. Another run's lines are not read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-002
	 */
	public function testTheJournalCarriesTwoCostCentres(): void {
		[$service] = $this->service();
		$built = $service->buildLines($this->payrollRun(), $this->allocationRows());

		self::assertNull($built['error']);
		$debits = array_values(array_filter($built['lines'], static fn (array $l): bool => $l['side'] === 'debit'));
		self::assertCount(4, $debits);
		self::assertSame(
			[['4001', 2280.0, 'CC-100', null], ['4001', 1520.0, 'CC-200', 'PRJ-7'], ['4002', 389.88, 'CC-100', null], ['4002', 259.92, 'CC-200', 'PRJ-7']],
			array_map(static fn (array $l): array => [$l['accountNumber'], $l['amount'], $l['costCenterCode'] ?? null, $l['projectCode'] ?? null], $debits)
		);
		self::assertArrayNotHasKey('projectCode', $debits[0]);

		$credits = array_values(array_filter($built['lines'], static fn (array $l): bool => $l['side'] === 'credit'));
		self::assertCount(2, $credits);
		self::assertArrayNotHasKey('costCenterCode', $credits[0]);
		self::assertEqualsWithDelta(array_sum(array_column($debits, 'amount')), array_sum(array_column($credits, 'amount')), 0.001);
		self::assertEqualsWithDelta(4449.80, $built['glExpensePosted'], 0.001);
	}//end testTheJournalCarriesTwoCostCentres()

	/**
	 * Allocation lines that do not cover the run's totals (a payslip
	 * without lines) leave the rest as one line without codes, so the
	 * journal still balances.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-002
	 */
	public function testAPartlyAllocatedRunKeepsTheRestUncoded(): void {
		[$service] = $this->service();
		$built = $service->buildLines($this->payrollRun(), [$this->allocationRows()[0]]);

		$gross = array_values(array_filter($built['lines'], static fn (array $l): bool => $l['accountNumber'] === '4001'));
		self::assertSame([2280.0, 1520.0], array_column($gross, 'amount'));
		self::assertArrayNotHasKey('costCenterCode', $gross[1]);
		$debit = array_sum(array_map(static fn (array $l): float => ($l['side'] === 'debit' ? $l['amount'] : 0.0), $built['lines']));
		$credit = array_sum(array_map(static fn (array $l): float => ($l['side'] === 'credit' ? $l['amount'] : 0.0), $built['lines']));
		self::assertEqualsWithDelta($debit, $credit, 0.001);
	}//end testAPartlyAllocatedRunKeepsTheRestUncoded()

	/**
	 * Posting reads the run's allocation lines, and the posted journal and
	 * its humaniq record both fit their real schemas with the codes on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-002
	 */
	public function testThePostedJournalCarriesTheCodesAndFitsBothSchemas(): void {
		[$service, $fake] = $this->service(['WageCostAllocation' => $this->allocationRows()]);

		$service->postRun($this->payrollRun());

		$journal = $this->savedFor($fake, 'JournalEntry')[0];
		self::assertContains('CC-200', array_column($journal['lines'], 'costCenterCode'));
		self::assertContains('PRJ-7', array_column($journal['lines'], 'projectCode'));
		self::assertNotContains('CC-900', array_column($journal['lines'], 'costCenterCode'));
		$fixture = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/shillinq/journal-entry-schema.json'), true);
		self::assertSame([], RegisterSchemaValidator::errorsAgainst($fixture['JournalEntry'], $journal));

		$posts = $this->savedFor($fake, 'PayrollGLPost');
		$record = end($posts);
		unset($record['id']);
		// The fixture's run id is a readable name; the schema wants the uuid a live run has.
		$record['payrollRunId'] = '5b1d3f4e-0000-4000-8000-000000000001';
		self::assertSame([], RegisterSchemaValidator::errors('PayrollGLPost', $record));
		$glPost = RegisterSchemaValidator::schema('PayrollGLPost');
		self::assertArrayHasKey('costCenterCode', $glPost['properties']['lines']['items']['properties']);
		self::assertArrayHasKey('projectCode', $glPost['properties']['lines']['items']['properties']);
	}//end testThePostedJournalCarriesTheCodesAndFitsBothSchemas()


	/**
	 * A journal entry shillinq took reports the ledger as configured (platform-integrations-catalogue D2).
	 *
	 * @return void
	 */
	public function testAPostShillinqTookReportsTheLedgerConfigured(): void {
		$connections = $this->createMock(ConnectionReporter::class);
		$connections->expects($this->once())->method('report')
			->with('shillinq-ledger', 'configured', 'Shillinq took journal entry HRMQ-LOON-2026-05-ADM-001.')
			->willReturn(true);
		[$service] = $this->service(connections: $connections);

		$this->assertSame('posted', $service->postRun($this->payrollRun())['status']);
	}//end testAPostShillinqTookReportsTheLedgerConfigured()

	/**
	 * A journal entry shillinq refused reports the ledger as an error with the reason.
	 *
	 * @return void
	 */
	public function testAJournalEntryShillinqRefusedReportsTheLedgerError(): void {
		$connections = $this->createMock(ConnectionReporter::class);
		$connections->expects($this->once())->method('report')
			->with('shillinq-ledger', 'error', 'Shillinq refused the journal entry: shillinq refused the write')
			->willReturn(true);
		[$service, $fake] = $this->service(connections: $connections);
		$fake->saveFails = ['JournalEntry'];

		$this->assertSame('failed', $service->postRun($this->payrollRun())['status']);
	}//end testAJournalEntryShillinqRefusedReportsTheLedgerError()

	/**
	 * Without shillinq the ledger is reported unavailable.
	 *
	 * @return void
	 */
	public function testAMissingShillinqReportsTheLedgerUnavailable(): void {
		$connections = $this->createMock(ConnectionReporter::class);
		$connections->expects($this->once())->method('report')
			->with('shillinq-ledger', 'unavailable', 'Shillinq is not installed, or its journal entries cannot be reached.')
			->willReturn(true);
		[$service] = $this->service(shillinqInstalled: false, connections: $connections);

		$this->assertSame('skipped-no-shillinq', $service->postRun($this->payrollRun())['status']);
	}//end testAMissingShillinqReportsTheLedgerUnavailable()

	/**
	 * A run humaniq itself refuses never reached shillinq, so it says nothing about the ledger.
	 *
	 * @return void
	 */
	public function testARunHumaniqRefusesReportsNothing(): void {
		$connections = $this->createMock(ConnectionReporter::class);
		$connections->expects($this->never())->method('report');
		[$service] = $this->service(connections: $connections);

		$this->assertSame('failed', $service->postRun($this->payrollRun(['id' => '']))['status']);
	}//end testARunHumaniqRefusesReportsNothing()
	/**
	 * A run whose payslips hold 187.50 employee and 375.00 employer pension
	 * premium: gross 4,000.00, employer charges 649.80 + 375.00, net
	 * 4,000.00 - 1,102.00 - 187.50.
	 *
	 * @return array<string, mixed>
	 */
	private function pensionRun(): array {
		return $this->payrollRun(
			[
				'totalGross' => 4000.00,
				'totalEmployerCharges' => 1024.80,
				'totalLoonheffing' => 1102.00,
				'totalNet' => 2710.50,
				'totalPensionEmployee' => 187.50,
				'totalPensionEmployer' => 375.00,
			]
		);

	}//end pensionRun()

	/**
	 * REQ-PPP-003 "The journal splits the pension payable": both premiums
	 * on the pension payable account, the net wages credit without them,
	 * and the entry balanced.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-003
	 */
	public function testTheJournalSplitsThePensionPayable(): void {
		[$service] = $this->service(appValues: ['glpost_account_pension_payable' => '1730']);
		$built = $service->buildLines($this->pensionRun());

		$this->assertNull($built['error']);
		$byAccount = [];
		foreach ($built['lines'] as $line) {
			$byAccount[$line['accountNumber']] = $line;
		}

		$this->assertSame('credit', $byAccount['1730']['side']);
		$this->assertSame('Pensioenpremie te betalen', $byAccount['1730']['description']);
		$this->assertEqualsWithDelta(562.50, $byAccount['1730']['amount'], 0.001);
		$this->assertEqualsWithDelta(1024.80, $byAccount['4002']['amount'], 0.001);
		$this->assertEqualsWithDelta(3360.30, $byAccount['1702']['amount'], 0.001);

		$debit = array_sum(array_map(static fn (array $l): float => ($l['side'] === 'debit' ? $l['amount'] : 0.0), $built['lines']));
		$credit = array_sum(array_map(static fn (array $l): float => ($l['side'] === 'credit' ? $l['amount'] : 0.0), $built['lines']));
		$this->assertEqualsWithDelta(5024.80, $debit, 0.001);
		$this->assertEqualsWithDelta($debit, $credit, 0.001);

	}//end testTheJournalSplitsThePensionPayable()

	/**
	 * A run without pension premiums needs no pension payable account and
	 * books no pension line.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-003
	 */
	public function testARunWithoutPremiumsBooksNoPensionLine(): void {
		[$service] = $this->service();
		$built = $service->buildLines($this->payrollRun(['totalPensionEmployee' => 0.0, 'totalPensionEmployer' => 0.0]));

		$this->assertNull($built['error']);
		$this->assertCount(4, $built['lines']);

	}//end testARunWithoutPremiumsBooksNoPensionLine()

	/**
	 * REQ-PPP-003 "No pension payable account is set": no entry is written
	 * and the GL post records that the account is missing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-003
	 */
	public function testAMissingPensionPayableAccountWritesNoEntry(): void {
		[$service, $fake] = $this->service();

		$result = $service->postRun($this->pensionRun());

		$this->assertSame('failed', $result['status']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));
		$glPosts = $this->savedFor($fake, 'PayrollGLPost');
		$this->assertCount(1, $glPosts);
		$this->assertSame('failed', $glPosts[0]['status']);
		$this->assertStringContainsString('glpost_account_pension_payable', $glPosts[0]['errorMessage']);

	}//end testAMissingPensionPayableAccountWritesNoEntry()

	/**
	 * Premiums larger than what the debits leave after wage tax and net
	 * cannot balance; the journal is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-003
	 */
	public function testPremiumsBeyondTheRemainderAreRefused(): void {
		[$service] = $this->service(appValues: ['glpost_account_pension_payable' => '1730']);
		$built = $service->buildLines($this->payrollRun(['totalPensionEmployee' => 2000.00]));

		$this->assertSame([], $built['lines']);
		$this->assertStringContainsString('pensioenpremie (2000.00)', (string)$built['error']);

	}//end testPremiumsBeyondTheRemainderAreRefused()

	/**
	 * With a pension payable account the run posts and the journal entry
	 * carries the pension line.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-003
	 */
	public function testARunWithPremiumsPostsThePensionLine(): void {
		[$service, $fake] = $this->service(appValues: ['glpost_account_pension_payable' => '1730']);

		$result = $service->postRun($this->pensionRun());

		$this->assertSame('posted', $result['status']);
		$entries = $this->savedFor($fake, 'JournalEntry');
		$this->assertCount(1, $entries);
		$this->assertContains('1730', array_column($entries[0]['lines'], 'accountNumber'));

	}//end testARunWithPremiumsPostsThePensionLine()

	/**
	 * A stale pending GL post while shillinq is absent is left as it is and
	 * the run is recorded as skipped for a later attempt.
	 *
	 * @return void
	 */
	public function testAStalePendingGlPostWithoutShillinqIsSkipped(): void {
		[$service, $fake] = $this->service(['PayrollGLPost' => [['id' => 'gp-1', 'payrollRunId' => 'run-1', 'period' => '2026-05', 'status' => 'pending']]], shillinqInstalled: false);

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('skipped-no-shillinq', $result['status']);
		$saved = $this->savedFor($fake, 'PayrollGLPost');
		$this->assertCount(1, $saved);
		$this->assertNotSame('gp-1', $saved[0]['id'], 'the stale record is not superseded without shillinq');
		$this->assertSame('skipped-no-shillinq', $saved[0]['status']);
	}//end testAStalePendingGlPostWithoutShillinqIsSkipped()

	/**
	 * A stale pending GL post whose JournalEntry shillinq already holds is
	 * not adopted when the run's totals can no longer make a journal: the
	 * record fails and asks for a manual check of that entry.
	 *
	 * @return void
	 */
	public function testAStalePendingGlPostWithUnpostableTotalsFailsForAManualCheck(): void {
		$rows = [
			'PayrollGLPost' => [['id' => 'gp-1', 'payrollRunId' => 'run-1', 'period' => '2026-05', 'status' => 'pending']],
			'JournalEntry' => [['id' => 'je-1', 'journalNumber' => 'HRMQ-LOON-2026-05-ADM-001']],
		];
		[$service, $fake] = $this->service($rows);

		$result = $service->postRun($this->payrollRun(['totalNet' => 99999.00]));

		$this->assertSame('failed', $result['status']);
		$this->assertStringContainsString('Shillinq heeft al journaalpost HRMQ-LOON-2026-05-ADM-001 van een eerdere poging', $result['message']);
		$saved = $this->savedFor($fake, 'PayrollGLPost');
		$this->assertSame('gp-1', $saved[0]['id']);
		$this->assertSame('failed', $saved[0]['status']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));
	}//end testAStalePendingGlPostWithUnpostableTotalsFailsForAManualCheck()

	/**
	 * When the journal-number lookup fails after the claim is written, the
	 * claim is withdrawn and no JournalEntry is created.
	 *
	 * @return void
	 */
	public function testAFailedJournalNumberLookupWithdrawsTheClaim(): void {
		[$service, $fake] = $this->service();
		$fake->filterFails = ['journalNumber'];

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('pending', $result['status']);
		$saved = $this->savedFor($fake, 'PayrollGLPost');
		$this->assertCount(2, $saved);
		$this->assertSame('pending', $saved[0]['status']);
		$this->assertSame('failed', $saved[1]['status']);
		$this->assertStringStartsWith('Withdrawn: ', $saved[1]['errorMessage']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));
	}//end testAFailedJournalNumberLookupWithdrawsTheClaim()

	/**
	 * When the cost allocation and the claims' VAT cannot be read the run is
	 * still posted, uncoded and without a VAT line, and both failures are logged.
	 *
	 * @return void
	 */
	public function testUnreadableAllocationsAndVatPostTheRunUncoded(): void {
		[$service, $fake] = $this->service(['WageCostAllocation' => $this->allocationRows()]);
		$fake->findFails = ['WageCostAllocation', 'Expense'];

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('posted', $result['status']);
		$lines = $this->savedFor($fake, 'JournalEntry')[0]['lines'];
		$this->assertCount(4, $lines);
		foreach ($lines as $line) {
			$this->assertArrayNotHasKey('costCentre', $line);
		}
	}//end testUnreadableAllocationsAndVatPostTheRunUncoded()

	/**
	 * A stale pending GL post whose JournalEntry in shillinq carries other
	 * totals than the run is not adopted: the record fails with both totals.
	 *
	 * @return void
	 */
	public function testAStalePendingGlPostIsNotAdoptedOntoAnEntryWithOtherTotals(): void {
		$rows = [
			'PayrollGLPost' => [['id' => 'gp-1', 'payrollRunId' => 'run-1', 'period' => '2026-05', 'status' => 'pending']],
			'JournalEntry' => [['id' => 'je-1', 'journalNumber' => 'HRMQ-LOON-2026-05-ADM-001', 'lines' => [['side' => 'debit', 'amount' => 1.00], ['side' => 'credit', 'amount' => 1.00]]]],
		];
		[$service, $fake] = $this->service($rows);

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('failed', $result['status']);
		$this->assertStringStartsWith('Shillinq-journaalpost HRMQ-LOON-2026-05-ADM-001 heeft debet 1.00 en credit 1.00', $result['message']);
		$saved = $this->savedFor($fake, 'PayrollGLPost');
		$this->assertCount(1, $saved);
		$this->assertSame(['gp-1', 'failed'], [$saved[0]['id'], $saved[0]['status']]);
		$this->assertCount(0, $this->savedFor($fake, 'PayrollRun'));
	}//end testAStalePendingGlPostIsNotAdoptedOntoAnEntryWithOtherTotals()

	/**
	 * A period that is not a YYYY-MM month ends the GL post failed, naming the period, and reaches no ledger.
	 *
	 * @param string $period The run's period.
	 *
	 * @return void
	 */
	#[DataProvider('notAMonth')]
	public function testAPeriodThatIsNotAMonthFailsClosedWithoutPostingAnything(string $period): void {
		[$service, $fake] = $this->service();

		$result = $service->postRun($this->payrollRun(['period' => $period]));

		$this->assertSame('failed', $result['status']);
		$this->assertCount(0, $this->savedFor($fake, 'JournalEntry'));
		if ($period !== '') {
			$this->assertStringContainsString('periode', (string)$result['message']);
			$glPostSaves = $this->savedFor($fake, 'PayrollGLPost');
			$this->assertSame('failed', end($glPostSaves)['status']);
			$this->assertSame($result['message'], end($glPostSaves)['errorMessage']);
		}

	}//end testAPeriodThatIsNotAMonthFailsClosedWithoutPostingAnything()

	/**
	 * Periods that are not a month.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function notAMonth(): array {
		return [
			'empty' => [''],
			'no separator' => ['202605'],
			'a word' => ['now'],
			'month zero' => ['2026-00'],
			'month thirteen' => ['2026-13'],
			'dutch month name' => ['mei'],
			'prefixed' => ['x2026-05'],
		];

	}//end notAMonth()

	/**
	 * A one-digit month is the same month and gets the zero-padded journal number.
	 *
	 * @return void
	 */
	public function testAOneDigitMonthGetsTheZeroPaddedJournalNumber(): void {
		[$service, $fake] = $this->service();

		$result = $service->postRun($this->payrollRun(['period' => '2026-5']));

		$this->assertSame('posted', $result['status']);
		$journalSaves = $this->savedFor($fake, 'JournalEntry');
		$this->assertSame('HRMQ-LOON-2026-05-ADM-001', $journalSaves[0]['journalNumber']);

	}//end testAOneDigitMonthGetsTheZeroPaddedJournalNumber()

	/**
	 * The entry date of a period that is not a month cannot be derived.
	 *
	 * @return void
	 */
	public function testThePeriodEndDateOfANonMonthIsRefused(): void {
		[$service] = $this->service();
		$method = new \ReflectionMethod(PayrollGLPostService::class, 'periodEndDate');

		$this->assertSame('2026-02-28', $method->invoke($service, '2026-02'));
		$this->expectException(\InvalidArgumentException::class);
		$method->invoke($service, '2026-P05');
	}//end testThePeriodEndDateOfANonMonthIsRefused()

	/**
	 * A run that cannot be updated after posting is still reported posted;
	 * the failure is logged.
	 *
	 * @return void
	 */
	public function testAPostedRunThatCannotBeUpdatedIsStillPosted(): void {
		[$service, $fake] = $this->service();
		$fake->saveFails = ['PayrollRun'];

		$result = $service->postRun($this->payrollRun());

		$this->assertSame('posted', $result['status']);
		$this->assertCount(1, $this->savedFor($fake, 'JournalEntry'));
		$this->assertCount(0, $this->savedFor($fake, 'PayrollRun'));
	}//end testAPostedRunThatCannotBeUpdatedIsStillPosted()

	/**
	 * A run without an id is never written back.
	 *
	 * @return void
	 */
	public function testARunWithoutAnIdIsNotUpdated(): void {
		[$service, $fake] = $this->service();

		$method = new \ReflectionMethod(PayrollGLPostService::class, 'applySuccessToRun');
		$method->invoke($service, ['period' => '2026-05'], 10.0, 5.0);

		$this->assertSame([], $fake->saved);
	}//end testARunWithoutAnIdIsNotUpdated()

	/**
	 * When the runs cannot be read, there is nothing to post.
	 *
	 * @return void
	 */
	public function testUnreadableRunsPostNothing(): void {
		[$service, $fake] = $this->service(['PayrollRun' => [$this->payrollRun()]]);
		$fake->findFails = ['PayrollRun'];

		$this->assertSame([], $service->postApprovedRuns('2026-05'));
		$this->assertSame([], $fake->saved);
	}//end testUnreadableRunsPostNothing()

}//end class
