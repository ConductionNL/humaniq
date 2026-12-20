<?php

/**
 * Employee field fill
 *
 * Which values read from a document may fill an employee: a value that is
 * empty, or a BSN that fails the elfproef, is dropped; a field the employee
 * already holds is listed as read but not applied, so HR's own entry is never
 * overwritten.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Humaniq\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/hire-to-employee/spec.md#REQ-HTE-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Payroll\Loonaangifte\PersonPart;

/**
 * Splits the values read from a document into the employee fields to write
 * and the fields HR already filled.
 *
 * @spec openspec/specs/hire-to-employee/spec.md#REQ-HTE-003
 */
final class EmployeeFieldFill {

	/**
	 * The usable values per employee field: each read field mapped to its
	 * target, keeping only non-empty values and a BSN that passes the elfproef.
	 *
	 * @param array<string, string> $targets Read field => employee field.
	 * @param array<string, mixed>  $fields  filinq's values, each with `value`.
	 *
	 * @return array<string, string> Employee field => value.
	 *
	 * @spec openspec/specs/hire-to-employee/spec.md#REQ-HTE-003
	 */
	public function candidates(array $targets, array $fields): array {
		$out = [];
		foreach ($targets as $read => $target) {
			$value = trim((string)($fields[$read]['value'] ?? ''));
			if ($this->isUsable($target, $value) === true) {
				$out[$target] = $value;
			}
		}

		return $out;
	}//end candidates()

	/**
	 * The candidates the employee's empty fields take, and the fields it
	 * already holds.
	 *
	 * @param array<string, mixed>  $employee   The employee object.
	 * @param array<string, string> $candidates Employee field => value.
	 *
	 * @return array{writes: array<string, string>, notApplied: list<string>}
	 *
	 * @spec openspec/specs/hire-to-employee/spec.md#REQ-HTE-003
	 */
	public function split(array $employee, array $candidates): array {
		$held = array_filter(
			$candidates,
			static fn (string $value, string $target): bool => trim((string)($employee[$target] ?? '')) !== '',
			ARRAY_FILTER_USE_BOTH
		);

		return ['writes' => array_diff_key($candidates, $held), 'notApplied' => array_keys($held)];
	}//end split()

	/**
	 * Whether a read value may fill the field: not empty, and a BSN only when
	 * it passes the elfproef.
	 *
	 * @param string $target The employee field.
	 * @param string $value  The trimmed value.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PersonPart::elfproef is the pure BSN check the wage tax return uses.
	 */
	private function isUsable(string $target, string $value): bool {
		if ($value === '') {
			return false;
		}

		return ($target !== 'bsn' || PersonPart::elfproef($value) === true);
	}//end isUsable()
}//end class
