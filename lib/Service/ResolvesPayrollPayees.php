<?php

/**
 * Employee lookup and payee naming for a payroll run's net-pay batch.
 *
 * Kept in a trait so the owning class stays under the class-size limits.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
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
 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Employee lookup and payee naming for a payroll run's net-pay batch.
 *
 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
 */
trait ResolvesPayrollPayees {

	/**
	 * Build the Employee resolution indexes -- by object id, by slug, and by
	 * employeeNumber -- covering both seed conventions (design.md Context).
	 *
	 * @return array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>, 2: array<string, array<string, mixed>>}
	 */
	private function employeeIndex(): array {
		try {
			$rows = $this->objectService()->setRegister($this->register())->setSchema('Employee')->findAll(['limit' => 10000]);
		} catch (\Throwable $e) {
			$this->logger->warning('PayrollNetPayService: kon Employee niet laden: ' . $e->getMessage());
			return [[], [], []];
		}

		return $this->indexEmployees($this->normaliseRows($rows));
	}//end employeeIndex()

	/**
	 * Index Employee rows by object id, slug and employeeNumber, skipping a key a row lacks.
	 *
	 * @param array<int, array<string, mixed>> $employees The normalised Employee rows.
	 *
	 * @return array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>, 2: array<string, array<string, mixed>>}
	 */
	private function indexEmployees(array $employees): array {
		return [
			$this->indexBy(employees: $employees, key: fn (array $row): string => $this->idOf($row)),
			$this->indexBy(employees: $employees, key: fn (array $row): string => $this->slugOf($row)),
			$this->indexBy(employees: $employees, key: fn (array $row): string => trim((string)($row['employeeNumber'] ?? ''))),
		];
	}//end indexEmployees()

	/**
	 * Index rows by the key a callback reads, skipping a row whose key is empty.
	 *
	 * @param array<int, array<string, mixed>>       $employees The normalised Employee rows.
	 * @param callable(array<string, mixed>): string $key       Reads a row's key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function indexBy(array $employees, callable $key): array {
		$index = [];
		foreach ($employees as $employee) {
			$value = $key($employee);
			if ($value !== '') {
				$index[$value] = $employee;
			}
		}

		return $index;
	}//end indexBy()

	/**
	 * The slug of a row (entity or array), read from `@self.slug`.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private function slugOf(array $row): string {
		return (string)($row['@self']['slug'] ?? $row['slug'] ?? '');
	}//end slugOf()
}//end trait
