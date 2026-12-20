<?php

/**
 * One rule-test-data seeding run against OpenRegister.
 *
 * RuleTestDataRun backfills provider-declared defaults without touching a
 * value a human set, upserts samples by a key field and creates samples only
 * into an empty schema. Every write goes to the run's register as the
 * seeding admin, and a failing read or write is logged and skipped.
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
 * @spec openspec/specs/hrm-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RuleTestDataRun;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for RuleTestDataRun.
 */
class RuleTestDataRunTest extends TestCase {

	/**
	 * A fake ObjectService holding rows per schema and recording every save.
	 *
	 * @param array<string, list<mixed>> $rows     Rows per schema.
	 * @param list<string>               $failFor  Schemas whose read throws.
	 * @param list<string>               $refuse   Titles whose save throws.
	 *
	 * @return object
	 */
	private function objectService(array $rows, array $failFor=[], array $refuse=[]): object {
		return new class($rows, $failFor, $refuse) {
			/**
			 * @var list<array{object: array<string, mixed>, register: mixed, schema: mixed, uuid: ?string, rbac: bool}>
			 */
			public array $saved = [];

			/**
			 * @var array<int, string>
			 */
			public array $reads = [];

			private string $register = '';

			private string $schema = '';

			/**
			 * @param array<string, list<mixed>> $rows    Rows per schema.
			 * @param list<string>               $failFor Schemas whose read throws.
			 * @param list<string>               $refuse  Titles whose save throws.
			 */
			public function __construct(private array $rows, private array $failFor, private array $refuse) {
			}

			public function setRegister(string $register): self {
				$this->register = $register;
				return $this;
			}

			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return list<mixed>
			 */
			public function findAll(array $config): array {
				$this->reads[] = $this->register . '/' . $this->schema . '/' . $config['limit'];
				if (in_array($this->schema, $this->failFor, true) === true) {
					throw new RuntimeException('read refused');
				}
				return $this->rows[$this->schema] ?? [];
			}

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The save options.
			 * @param bool                 $_rbac   Whether RBAC applies.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options, bool $_rbac=true, bool $_multitenancy=true): array {
				if (in_array((string)($object['title'] ?? ''), $this->refuse, true) === true) {
					throw new RuntimeException('write refused');
				}
				$this->saved[] = [
					'object' => $object,
					'register' => $options->target->register,
					'schema' => $options->target->schema,
					'uuid' => $options->uuid,
					'rbac' => $_rbac,
				];
				return $object;
			}
		};
	}//end objectService()

	/**
	 * A logger that keeps its warnings.
	 *
	 * @param list<string> $warnings Collected warnings.
	 *
	 * @return LoggerInterface
	 */
	private function logger(array &$warnings): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		return $logger;
	}//end logger()

	/**
	 * A backfill fills only empty or missing fields, keeps a value a human
	 * set, counts the compliant rows and writes back by id without @self.
	 *
	 * @return void
	 */
	public function testABackfillFillsOnlyEmptyFieldsAndKeepsSetValues(): void {
		$entity = new class {
			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['@self' => ['id' => 'uuid-3'], 'title' => 'C', 'contractType' => '  '];
			}
		};
		$service  = $this->objectService(
			[
				'Employee' => [
					['id' => 'uuid-1', 'title' => 'A'],
					['id' => 'uuid-2', 'title' => 'B', 'contractType' => 'vast'],
					$entity,
				],
			]
		);
		$warnings = [];
		$run      = new RuleTestDataRun($service, 'humaniq', null, $this->logger($warnings));

		$added = $run->backfillFields('Employee', ['contractType' => 'tijdelijk']);

		self::assertSame(2, $added);
		self::assertSame(1, $run->alreadyCompliant);
		self::assertSame(['humaniq/Employee/10000'], $service->reads);
		self::assertSame(['uuid-1', 'uuid-3'], array_column($service->saved, 'uuid'));
		self::assertSame('tijdelijk', $service->saved[0]['object']['contractType']);
		self::assertSame('tijdelijk', $service->saved[1]['object']['contractType'], 'a blank value counts as missing');
		self::assertArrayNotHasKey('@self', $service->saved[1]['object']);
		self::assertSame(['humaniq'], array_values(array_unique(array_column($service->saved, 'register'))));
		self::assertSame(['Employee'], array_values(array_unique(array_column($service->saved, 'schema'))));
		self::assertSame([false], array_values(array_unique(array_column($service->saved, 'rbac'))), 'seeding writes as the system');
		self::assertSame([], $warnings);
	}//end testABackfillFillsOnlyEmptyFieldsAndKeepsSetValues()

	/**
	 * A failing read stops the backfill with a warning; a failing write is
	 * logged and the rest goes on.
	 *
	 * @return void
	 */
	public function testABackfillLogsAFailedReadAndAFailedWrite(): void {
		$warnings = [];
		$unread   = new RuleTestDataRun($this->objectService([], ['Employee']), 'humaniq', null, $this->logger($warnings));
		self::assertSame(0, $unread->backfillFields('Employee', ['contractType' => 'tijdelijk']));
		self::assertStringContainsString('cannot load Employee', $warnings[0]);

		$warnings = [];
		$service  = $this->objectService(['Employee' => [['id' => 'u1', 'title' => 'refused'], ['id' => 'u2', 'title' => 'ok']]], [], ['refused']);
		$run      = new RuleTestDataRun($service, 'humaniq', null, $this->logger($warnings));
		self::assertSame(1, $run->backfillFields('Employee', ['contractType' => 'tijdelijk']));
		self::assertCount(1, $warnings);
		self::assertStringContainsString('backfill failed for Employee u1', $warnings[0]);
	}//end testABackfillLogsAFailedReadAndAFailedWrite()

	/**
	 * Upsert updates a sample whose key already exists under its id,
	 * creates the others and skips a sample without a key.
	 *
	 * @return void
	 */
	public function testUpsertUpdatesByKeyAndCreatesTheRest(): void {
		$service  = $this->objectService(['Caos' => [['id' => 'cao-uuid', 'code' => 'cao-rijk'], ['id' => 'x', 'code' => '']]]);
		$warnings = [];
		$run      = new RuleTestDataRun($service, 'humaniq', null, $this->logger($warnings));

		$written = $run->upsertSamples(
			'Caos',
			[
				['code' => 'cao-rijk', 'title' => 'Rijk'],
				['code' => 'cao-generiek', 'title' => 'Generiek'],
				['code' => ' ', 'title' => 'No key'],
			],
			'code'
		);

		self::assertSame(2, $written);
		self::assertSame(['cao-uuid', null], array_column($service->saved, 'uuid'), 'the existing key is updated in place, the new one created');
		self::assertSame(['Rijk', 'Generiek'], array_column(array_column($service->saved, 'object'), 'title'));
	}//end testUpsertUpdatesByKeyAndCreatesTheRest()

	/**
	 * Upsert writes nothing when the existing rows cannot be read, and logs
	 * a failing write without stopping.
	 *
	 * @return void
	 */
	public function testUpsertStopsOnAFailedReadAndLogsAFailedWrite(): void {
		$warnings = [];
		$unread   = new RuleTestDataRun($this->objectService([], ['Caos']), 'humaniq', null, $this->logger($warnings));
		self::assertSame(0, $unread->upsertSamples('Caos', [['code' => 'a']], 'code'));
		self::assertStringContainsString('cannot load Caos for upsert', $warnings[0]);

		$warnings = [];
		$service  = $this->objectService(['Caos' => []], [], ['refused']);
		$run      = new RuleTestDataRun($service, 'humaniq', null, $this->logger($warnings));
		self::assertSame(1, $run->upsertSamples('Caos', [['code' => 'a', 'title' => 'refused'], ['code' => 'b', 'title' => 'ok']], 'code'));
		self::assertStringContainsString('upsert Caos a failed', $warnings[0]);
	}//end testUpsertStopsOnAFailedReadAndLogsAFailedWrite()

	/**
	 * Samples are created only into an empty schema; a schema that already
	 * holds a row is counted compliant and left alone.
	 *
	 * @return void
	 */
	public function testSamplesAreCreatedOnlyIntoAnEmptySchema(): void {
		$warnings = [];
		$filled   = $this->objectService(['Vacancy' => [['id' => 'v1']]]);
		$run      = new RuleTestDataRun($filled, 'humaniq', null, $this->logger($warnings));
		self::assertSame(0, $run->createMissingSamples('Vacancy', [['title' => 'New']]));
		self::assertSame(1, $run->alreadyCompliant);
		self::assertSame(['humaniq/Vacancy/1'], $filled->reads, 'one row is enough to know the schema is not empty');
		self::assertSame([], $filled->saved);

		$empty = $this->objectService(['Vacancy' => []], [], ['refused']);
		$run   = new RuleTestDataRun($empty, 'humaniq', null, $this->logger($warnings));
		self::assertSame(1, $run->createMissingSamples('Vacancy', [['title' => 'refused'], ['title' => 'New']]));
		self::assertSame([null], array_column($empty->saved, 'uuid'));
		self::assertStringContainsString('sample Vacancy create failed', $warnings[0]);

		$warnings = [];
		$unread   = new RuleTestDataRun($this->objectService([], ['Vacancy']), 'humaniq', null, $this->logger($warnings));
		self::assertSame(0, $unread->createMissingSamples('Vacancy', [['title' => 'New']]));
		self::assertStringContainsString('cannot probe Vacancy', $warnings[0]);
	}//end testSamplesAreCreatedOnlyIntoAnEmptySchema()
}//end class
