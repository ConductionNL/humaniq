<?php

/**
 * Awf Review Records
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The stored records the Awf premium review reads (contracts, payslips,
 * sealed runs and the adjustments already made), split out of
 * `AwfReviewService`.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Loads and groups the records of the Awf review.
 *
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
 */
class AwfReviewRecords {

	/**
	 * @param RecordStoreInterface $gateway The register plumbing.
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
	) {

	}//end __construct()

	/**
	 * Every employee's contracts, keyed by the employee's object id (a
	 * contract may name the employee by id, slug or employee number).
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 *
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public function contractsByEmployee(): array {
		$idByKey = $this->employeeIdsByKey();

		$out = [];
		foreach ($this->gateway->loadAll('EmploymentContract') as $contract) {
			$employeeId = ($idByKey[trim((string)($contract['employeeId'] ?? ''))] ?? '');
			if ($employeeId !== '') {
				$out[$employeeId][] = $contract;
			}
		}

		return $out;

	}//end contractsByEmployee()

	/**
	 * Every employee's object id, keyed by each way a contract may name the
	 * employee: id, slug and employee number.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public function employeeIdsByKey(): array {
		$idByKey = [];
		foreach ($this->gateway->loadAll('Employee') as $employee) {
			$id = (string)($employee['id'] ?? '');
			foreach ([$id, (string)($employee['@self']['slug'] ?? ''), trim((string)($employee['employeeNumber'] ?? ''))] as $key) {
				if ($key !== '') {
					$idByKey[$key] = $id;
				}
			}
		}

		return $idByKey;

	}//end employeeIdsByKey()

	/**
	 * Every payslip, keyed by employee id.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 *
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public function payslipsByEmployee(): array {
		$out = [];
		foreach ($this->gateway->loadAll('Payslip') as $slip) {
			$employeeId = (string)($slip['employeeId'] ?? '');
			if ($employeeId !== '') {
				$out[$employeeId][] = $slip;
			}
		}

		return $out;

	}//end payslipsByEmployee()

	/**
	 * The ids of every run that is no longer a draft.
	 *
	 * @return array<string, bool>
	 *
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public function sealedRunIds(): array {
		$out = [];
		foreach ($this->gateway->loadAll('PayrollRun') as $run) {
			if (in_array((string)($run['status'] ?? ''), ['approved', 'posted', 'paid'], true) === true) {
				$out[(string)($run['id'] ?? '')] = true;
			}
		}

		return $out;

	}//end sealedRunIds()

	/**
	 * The payslips a review adjustment already settles.
	 *
	 * @return array<string, bool>
	 *
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public function reviewedPayslipIds(): array {
		$out = [];
		foreach ($this->gateway->loadAll('PayrollAdjustment') as $adjustment) {
			if ((string)($adjustment['correctionType'] ?? '') === AwfReviewService::CORRECTION_TYPE) {
				$out[(string)($adjustment['originalPayslipId'] ?? '')] = true;
			}
		}

		return $out;

	}//end reviewedPayslipIds()

}//end class
