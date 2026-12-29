<?php

/**
 * Unit test for ResolvesPayrollPayees.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ResolvesPayrollPayees;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The employee lookups a payroll service resolves its payees through.
 */
class ResolvesPayrollPayeesTest extends TestCase {

	/**
	 * A class using the trait over fixed employee rows.
	 *
	 * @param array<int, array<string, mixed>> $rows    The rows the object service answers.
	 * @param bool                              $failing Whether loading them throws.
	 *
	 * @return object
	 */
	private function resolver(array $rows, bool $failing=false): object {
		$service = new class ($rows, $failing) {
			/** @var array<int, string> */
			public array $asked = [];

			public function __construct(private readonly array $rows, private readonly bool $failing)
			{
			}

			public function setRegister(string $register): self
			{
				$this->asked[] = 'register:'.$register;
				return $this;
			}

			public function setSchema(string $schema): self
			{
				$this->asked[] = 'schema:'.$schema;
				return $this;
			}

			public function findAll(array $query): array
			{
				$this->asked[] = 'limit:'.($query['limit'] ?? '');
				if ($this->failing === true) {
					throw new RuntimeException('store down');
				}

				return $this->rows;
			}
		};
		$logger  = new class {
			/** @var array<int, string> */
			public array $warnings = [];

			public function warning(string $message): void
			{
				$this->warnings[] = $message;
			}
		};

		return new class ($service, $logger) {
			use ResolvesPayrollPayees;

			public function __construct(public readonly object $service, public readonly object $logger)
			{
			}

			public function objectService(): object
			{
				return $this->service;
			}

			public function register(): string
			{
				return 'hrmq';
			}

			public function normaliseRows(mixed $rows): array
			{
				return (array) $rows;
			}

			public function idOf(array $row): string
			{
				return (string) ($row['id'] ?? '');
			}

			public function index(): array
			{
				return $this->employeeIndex();
			}

			public function slug(array $row): string
			{
				return $this->slugOf($row);
			}
		};
	}//end resolver()

	/**
	 * Employees are indexed by id, slug and trimmed employee number; blanks are left out.
	 *
	 * @return void
	 */
	public function testEmployeesAreIndexedByIdSlugAndNumber(): void {
		$anna = ['id' => 'e1', '@self' => ['slug' => 'anna'], 'employeeNumber' => ' 1001 '];
		$bert = ['id' => 'e2', 'slug' => 'bert', 'employeeNumber' => ''];
		$none = ['id' => '', 'employeeNumber' => '   '];
		$resolver = $this->resolver([$anna, $bert, $none]);

		[$byId, $bySlug, $byNumber] = $resolver->index();

		$this->assertSame(['e1' => $anna, 'e2' => $bert], $byId);
		$this->assertSame(['anna' => $anna, 'bert' => $bert], $bySlug);
		$this->assertSame(['1001' => $anna], $byNumber);
		$this->assertSame(['register:hrmq', 'schema:Employee', 'limit:10000'], $resolver->service->asked);
	}//end testEmployeesAreIndexedByIdSlugAndNumber()

	/**
	 * An unreadable Employee schema yields three empty indexes and a warning, never an exception.
	 *
	 * @return void
	 */
	public function testAFailingLoadGivesEmptyIndexesAndAWarning(): void {
		$resolver = $this->resolver([], failing: true);

		$this->assertSame([[], [], []], $resolver->index());
		$this->assertSame(['PayrollNetPayService: kon Employee niet laden: store down'], $resolver->logger->warnings);
	}//end testAFailingLoadGivesEmptyIndexesAndAWarning()

	/**
	 * The slug is the `@self` slug first, then the plain one, else empty.
	 *
	 * @return void
	 */
	public function testTheSlugPrefersTheSelfBlock(): void {
		$resolver = $this->resolver([]);

		$this->assertSame('in-self', $resolver->slug(['@self' => ['slug' => 'in-self'], 'slug' => 'plain']));
		$this->assertSame('plain', $resolver->slug(['slug' => 'plain']));
		$this->assertSame('', $resolver->slug(['name' => 'x']));
	}//end testTheSlugPrefersTheSelfBlock()
}//end class
