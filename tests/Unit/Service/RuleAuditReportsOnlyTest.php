<?php

/**
 * The rule audit reports and never writes.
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
 * @spec openspec/specs/document-dossier-avg/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RuleAuditService;
use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An employee past a retention ceiling is flagged and left as it is.
 */
class RuleAuditReportsOnlyTest extends TestCase {

	/**
	 * The audit flags an employee whose identity document is past its
	 * retention date, and makes no call but reads: nothing is deleted,
	 * anonymised or rewritten.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-dossier-avg/spec.md
	 */
	public function testAFlaggedRecordIsReportedAndNeverTouched(): void {
		RuleEngine::reset();
		RuleCatalogue::reset();

		$employee = [
			'id' => 'employee-retained',
			'identityDocumentVerified' => true,
			'identityDocumentRetainedUntil' => date('Y-m-d', strtotime('-30 days')),
			'loonheffingenVerklaringOnFile' => true,
			'loonheffingenVerklaringRetainedUntil' => date('Y-m-d', strtotime('+1 year')),
		];

		$objectService = new class(['Employee' => [$employee]]) {

			/**
			 * Every call that is not a read.
			 *
			 * @var list<string>
			 */
			public array $writes = [];

			/**
			 * The schema of the last read.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @param array<string, list<array<string, mixed>>> $rows Rows by schema.
			 */
			public function __construct(public array $rows) {
			}//end __construct()

			/**
			 * @param string $register Ignored.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}//end setRegister()

			/**
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * @param array<string, mixed> $options Ignored.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findAll(array $options = []): array {
				return ($this->rows[$this->schema] ?? []);
			}//end findAll()

			/**
			 * Any other method is a write this audit must not make.
			 *
			 * @param string            $name The method.
			 * @param array<int, mixed> $args Its arguments.
			 *
			 * @return null
			 */
			public function __call(string $name, array $args): mixed {
				$this->writes[] = $name;
				return null;
			}//end __call()
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('humaniq');

		$report = (new RuleAuditService($container, $appConfig, $this->createMock(LoggerInterface::class)))->audit(['jurisdiction' => 'NL']);

		$byRule = array_column($report['topViolatedRules'], 'count', 'ruleId');
		self::assertSame(1, ($byRule['nl-bewaartermijn-verstreken'] ?? 0), 'the past retention date is reported');
		self::assertSame([], $objectService->writes, 'the audit made no call but reads');
		self::assertSame($employee, $objectService->rows['Employee'][0], 'the flagged record is unchanged');
	}//end testAFlaggedRecordIsReportedAndNeverTouched()

}//end class
