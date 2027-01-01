<?php

/**
 * Tests for LoadsAllRows.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Support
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
 * @spec exclude helper trait, no behavioural spec surface.
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use OCA\Humaniq\Support\LoadsAllRows;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for LoadsAllRows.
 */
#[CoversTrait(LoadsAllRows::class)]
class LoadsAllRowsTest extends TestCase {

	/**
	 * A host of the trait whose object service answers or throws.
	 *
	 * @param mixed           $answer The findAll answer, or a Throwable to throw.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return object
	 */
	private function host(mixed $answer, LoggerInterface $logger): object {
		$service = new class ($answer) {
			/**
			 * Keep the answer.
			 *
			 * @param mixed $answer The answer.
			 */
			public function __construct(private mixed $answer) {
			}//end __construct()

			/**
			 * Chain step.
			 *
			 * @param mixed $value Ignored.
			 *
			 * @return static
			 */
			public function setRegister(mixed $value): static {
				return $this;
			}//end setRegister()

			/**
			 * Chain step.
			 *
			 * @param mixed $value Ignored.
			 *
			 * @return static
			 */
			public function setSchema(mixed $value): static {
				return $this;
			}//end setSchema()

			/**
			 * The answer, or throw it.
			 *
			 * @param array<string, mixed> $query Ignored.
			 *
			 * @return mixed
			 */
			public function findAll(array $query): mixed {
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}//end findAll()
		};

		return new class ($service, $logger) {
			use LoadsAllRows;

			private const LIMIT = 10;

			/**
			 * Keep the collaborators.
			 *
			 * @param object          $service The object service.
			 * @param LoggerInterface $logger  The logger.
			 */
			public function __construct(private object $service, private LoggerInterface $logger) {
			}//end __construct()

			/**
			 * The object service.
			 *
			 * @return object
			 */
			private function objectService(): object {
				return $this->service;
			}//end objectService()

			/**
			 * The register.
			 *
			 * @return string
			 */
			private function register(): string {
				return 'hrmq';
			}//end register()

			/**
			 * Cast a row to an array.
			 *
			 * @param mixed $row The row.
			 *
			 * @return array<string, mixed>
			 */
			private function toArray(mixed $row): array {
				return is_array($row) === true ? $row : ['wrapped' => $row];
			}//end toArray()

			/**
			 * Public door to the trait method.
			 *
			 * @param string $schema The schema.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function run(string $schema): array {
				return $this->loadAll($schema);
			}//end run()
		};
	}//end host()

	/**
	 * Rows are cast to arrays and re-indexed.
	 *
	 * @return void
	 */
	public function testRowsAreCastAndReindexed(): void {
		$host = $this->host([3 => ['a' => 1], 7 => 'x'], $this->createStub(LoggerInterface::class));
		$this->assertSame([['a' => 1], ['wrapped' => 'x']], $host->run('employee'));
	}//end testRowsAreCastAndReindexed()

	/**
	 * An answer that is no list gives an empty list.
	 *
	 * @return void
	 */
	public function testNonListGivesEmptyList(): void {
		$host = $this->host(null, $this->createStub(LoggerInterface::class));
		$this->assertSame([], $host->run('employee'));
	}//end testNonListGivesEmptyList()

	/**
	 * A failing read is logged with the schema and gives an empty list.
	 *
	 * @return void
	 */
	public function testFailingReadIsLoggedAndEmpty(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('employee'));
		$host = $this->host(new RuntimeException('boom'), $logger);
		$this->assertSame([], $host->run('employee'));
	}//end testFailingReadIsLoggedAndEmpty()
}//end class
