<?php

/**
 * RuleTestDataEmployeeIndex unit tests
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
 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use JsonSerializable;
use OCA\Humaniq\Service\RuleTestDataEmployeeIndex;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Employee numbers in rule test data resolve to the employee's object id.
 */
class RuleTestDataEmployeeIndexTest extends TestCase {

	/**
	 * A fake object service that records the register, schema and query it is given.
	 *
	 * @param mixed           $rows  What findAll returns.
	 * @param \Throwable|null $error What findAll throws, if anything.
	 *
	 * @return object
	 */
	private function objectService(mixed $rows, ?\Throwable $error=null): object {
		return new class($rows, $error) {
			/**
			 * The register set last.
			 *
			 * @var string
			 */
			public string $register = '';

			/**
			 * The schema set last.
			 *
			 * @var string
			 */
			public string $schema = '';

			/**
			 * The query findAll got.
			 *
			 * @var array<string, mixed>
			 */
			public array $query = [];

			/**
			 * The fake.
			 *
			 * @param mixed           $rows  What findAll returns.
			 * @param \Throwable|null $error What findAll throws.
			 */
			public function __construct(private mixed $rows, private ?\Throwable $error) {
			}//end __construct()

			/**
			 * Record the register.
			 *
			 * @param string $register The register.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				$this->register = $register;
				return $this;
			}//end setRegister()

			/**
			 * Record the schema.
			 *
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * Return the rows, or throw.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return mixed
			 */
			public function findAll(array $query): mixed {
				$this->query = $query;
				if ($this->error !== null) {
					throw $this->error;
				}

				return $this->rows;
			}//end findAll()
		};
	}//end objectService()

	/**
	 * Employees are indexed by their trimmed number, from arrays and serialisable objects.
	 *
	 * @return void
	 */
	public function testEmployeesAreIndexedByNumber(): void {
		$entity = new class implements JsonSerializable {
			/**
			 * The serialised employee.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['employeeNumber' => 'E-002', '@self' => ['id' => 'uuid-2']];
			}//end jsonSerialize()
		};
		$service = $this->objectService(
			[
				['employeeNumber' => ' E-001 ', 'id' => 'uuid-1'],
				$entity,
				['employeeNumber' => '', 'id' => 'uuid-3'],
				['employeeNumber' => 'E-004'],
			]
		);

		$index = (new RuleTestDataEmployeeIndex($this->createStub(LoggerInterface::class)))->byNumber($service, 'hrmq');

		$this->assertSame(['E-001' => 'uuid-1', 'E-002' => 'uuid-2'], $index);
		$this->assertSame('hrmq', $service->register);
		$this->assertSame('Employee', $service->schema);
		$this->assertSame(['limit' => 10000], $service->query);
	}//end testEmployeesAreIndexedByNumber()

	/**
	 * A failing lookup logs a warning and gives an empty index.
	 *
	 * @return void
	 */
	public function testFailingLookupGivesEmptyIndex(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('register down'));

		$index = (new RuleTestDataEmployeeIndex($logger))->byNumber($this->objectService([], new RuntimeException('register down')), 'hrmq');

		$this->assertSame([], $index);
	}//end testFailingLookupGivesEmptyIndex()

	/**
	 * A lookup that returns no list gives an empty index.
	 *
	 * @return void
	 */
	public function testNonListResultGivesEmptyIndex(): void {
		$index = (new RuleTestDataEmployeeIndex($this->createStub(LoggerInterface::class)))->byNumber($this->objectService(null), 'hrmq');

		$this->assertSame([], $index);
	}//end testNonListResultGivesEmptyIndex()

	/**
	 * A known employee number in a sample is replaced by the object id; others stay.
	 *
	 * @return void
	 */
	public function testPlaceholderResolvesKnownNumbersOnly(): void {
		$subject = new RuleTestDataEmployeeIndex($this->createStub(LoggerInterface::class));
		$index   = ['E-001' => 'uuid-1'];

		$this->assertSame(
			['employeeId' => 'uuid-1', 'hours' => 8],
			$subject->resolvePlaceholder(['employeeId' => 'E-001', 'hours' => 8], $index)
		);
		$this->assertSame(['employeeId' => 'E-999'], $subject->resolvePlaceholder(['employeeId' => 'E-999'], $index));
		$this->assertSame(['employeeId' => 42], $subject->resolvePlaceholder(['employeeId' => 42], $index));
		$this->assertSame(['hours' => 8], $subject->resolvePlaceholder(['hours' => 8], $index));
	}//end testPlaceholderResolvesKnownNumbersOnly()
}//end class
