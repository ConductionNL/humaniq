<?php

/**
 * Personnel Budget Rows
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The span and row lookups the personnel budget reads its contracts, places
 * and employees through, split out of `PersonnelBudgetService`.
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
 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Finds rows by id and tells whether a dated span applies on a day.
 *
 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
 */
class PersonnelBudgetRows {

	/**
	 * @param AbsenceProgression $progression The shared date parser.
	 */
	public function __construct(
		private readonly AbsenceProgression $progression,
	) {

	}//end __construct()

	/**
	 * Whether a contract applies on a day.
	 *
	 * @param array<string, mixed> $contract The contract.
	 * @param string               $day      The day (Y-m-d).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
	 */
	public function contractRunsOn(array $contract, string $day): bool {
		return $this->runsOn(span: [($contract['startDate'] ?? null), ($contract['endDate'] ?? null)], day: $day);
	}//end contractRunsOn()

	/**
	 * Whether a span of a from and an until date applies on a day; a missing
	 * date does not limit it.
	 *
	 * @param array{0: mixed, 1: mixed} $span The raw from and until values.
	 * @param string                    $day  The day (Y-m-d).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
	 */
	public function runsOn(array $span, string $day): bool {
		$start = $this->progression->date(value: $span[0])?->format('Y-m-d');
		$end = $this->progression->date(value: $span[1])?->format('Y-m-d');

		return ($start === null || $start <= $day) && ($end === null || $end >= $day);
	}//end runsOn()

	/**
	 * A row by id.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 * @param string $id The id.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
	 */
	public function find(array $rows, string $id): array {
		foreach ($rows as $row) {
			if ($id !== '' && (string)($row['id'] ?? '') === $id) {
				return $row;
			}
		}

		return [];
	}//end find()

}//end class
