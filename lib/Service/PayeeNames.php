<?php

/**
 * The names and labels a net-pay batch prints for its payees.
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
 * Payee resolution, SEPA names and diagnostic labels of a net-pay batch.
 *
 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
 */
final class PayeeNames {

	/**
	 * Resolve a payslip's employeeId reference against the id/slug/
	 * employeeNumber indexes, in that order (design.md D2).
	 *
	 * @param string $key The payslip's employeeId value.
	 * @param array<string, array<string, mixed>> $byId Employees keyed by object id.
	 * @param array<string, array<string, mixed>> $bySlug Employees keyed by slug.
	 * @param array<string, array<string, mixed>> $byNumber Employees keyed by employeeNumber.
	 *
	 * @return array<string, mixed>|null
	 */
	public function resolveEmployee(string $key, array $byId, array $bySlug, array $byNumber): ?array {
		if ($key === '') {
			return null;
		}

		return $byId[$key] ?? $bySlug[$key] ?? $byNumber[$key] ?? null;
	}//end resolveEmployee()

	/**
	 * The name printed as Cdtr/Nm on the SEPA credit transfer: `tenaamstelling`
	 * when set, else `firstName + " " + lastName` (design.md D2).
	 *
	 * @param array<string, mixed> $employee The resolved Employee.
	 *
	 * @return string
	 */
	public function payeeName(array $employee): string {
		$tenaamstelling = trim((string)($employee['tenaamstelling'] ?? ''));
		if ($tenaamstelling !== '') {
			return $tenaamstelling;
		}

		$name = trim(trim((string)($employee['firstName'] ?? '')) . ' ' . trim((string)($employee['lastName'] ?? '')));
		return $name;
	}//end payeeName()

	/**
	 * A human label for an Employee in diagnostics: tenaamstelling/name when
	 * resolvable, else the raw key.
	 *
	 * @param array<string, mixed> $employee The resolved Employee.
	 *
	 * @return string
	 */
	public function employeeLabel(array $employee): string {
		$name = $this->payeeName($employee);
		return $name !== '' ? $name : $this->label((string)($employee['id'] ?? $employee['@self']['id'] ?? ''));
	}//end employeeLabel()

	/**
	 * A human label for an id used in diagnostics ("onbekend" when empty).
	 *
	 * @param string $id The id.
	 *
	 * @return string
	 */
	public function label(string $id): string {
		return $id === '' ? 'onbekend' : $id;
	}//end label()
}//end class
