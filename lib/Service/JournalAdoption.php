<?php

/**
 * Journal adoption
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Whether a payroll run may adopt a JournalEntry shillinq already carries
 * under its journal number (design.md D6): only when this run's journal can
 * be built and the entry's debit and credit totals equal this run's.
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
 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Decides whether an existing shillinq JournalEntry may be adopted.
 *
 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-003
 */
final class JournalAdoption {

	/**
	 * Why a stale GL post may not adopt the JournalEntry: this run's journal
	 * cannot be built, or its totals differ. Null to adopt.
	 *
	 * @param array<string, mixed>                                      $built The buildLines() result.
	 * @param array{adopted: array<string, mixed>, journalNumber: string} $entry The JournalEntry and its number.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-003
	 */
	public function refusal(array $built, array $entry): string|null {
		if ($built['error'] !== null) {
			return $built['error'] . ' Shillinq heeft al journaalpost ' . $entry['journalNumber'] . ' van een eerdere poging; controleer die met de hand.';
		}

		return $this->adoptionMismatch(adopted: $entry['adopted'], lines: $built['lines'], journalNumber: $entry['journalNumber']);
	}//end refusal()

	/**
	 * Why an existing JournalEntry may not be adopted for these lines: its
	 * debit or credit total differs from this run's. Null when both match.
	 *
	 * @param array<string, mixed> $adopted       The JournalEntry found by journal number.
	 * @param array<int, mixed>    $lines         The run's balanced journal lines.
	 * @param string               $journalNumber The journal number.
	 *
	 * @return string|null The refusal, or null to adopt.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-003
	 */
	public function adoptionMismatch(array $adopted, array $lines, string $journalNumber): ?string {
		$found = self::sideTotalsCents(lines: (array)($adopted['lines'] ?? []));
		$expected = self::sideTotalsCents(lines: $lines);
		if ($found === $expected) {
			return null;
		}

		return sprintf(
			'Shillinq-journaalpost %s heeft debet %.2f en credit %.2f, deze loonrun debet %.2f en credit %.2f; niet overgenomen, controleer die met de hand.',
			$journalNumber,
			($found['debit'] / 100),
			($found['credit'] / 100),
			($expected['debit'] / 100),
			($expected['credit'] / 100)
		);
	}//end adoptionMismatch()

	/**
	 * The debit and credit totals of journal lines, in cents.
	 *
	 * @param array<int, mixed> $lines Lines with `side` and `amount` in euros.
	 *
	 * @return array{debit: int, credit: int}
	 */
	private static function sideTotalsCents(array $lines): array {
		$totals = ['debit' => 0, 'credit' => 0];
		foreach ($lines as $line) {
			$side = (string)(is_array($line) === true ? ($line['side'] ?? '') : '');
			if (isset($totals[$side]) === true) {
				$totals[$side] += (int)round(((float)($line['amount'] ?? 0)) * 100);
			}
		}

		return $totals;
	}//end sideTotalsCents()
}//end class
