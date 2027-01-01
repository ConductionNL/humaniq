<?php

/**
 * Payroll Prior Run Resolver
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Finds the PayrollRun a mutation report compares a run against: the run of
 * the same administration whose period is the closest one before the reviewed
 * run's period (payroll-mutation-reports design.md D4). Split out of
 * `PayrollMutationService`, which keeps the diff and the report.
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
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Picks the prior PayrollRun of one administration.
 *
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-006
 */
final class PayrollPriorRunResolver {

	/**
	 * D4 — the PayrollRun of the SAME administration whose `period` is the
	 * closest one strictly before `$toRun`'s period (string compare on the
	 * seeded YYYY-MM convention), or null when none exists (the first-run
	 * path, D5).
	 *
	 * @param array<string, mixed> $toRun The reviewed PayrollRun.
	 * @param array<string, array<string, mixed>> $runsById All PayrollRuns, by id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-006
	 */
	public function priorRun(array $toRun, array $runsById): ?array {
		$periods = $this->earlierPeriods($this->otherRunsOfAdministration($toRun, $runsById), (string)($toRun['period'] ?? ''));
		if ($periods === []) {
			return null;
		}

		// Latest period first; the sort is stable, so on a tie the run met
		// first wins.
		arsort($periods);

		return $runsById[array_key_first($periods)];
	}//end priorRun()

	/**
	 * The other PayrollRuns of `$toRun`'s administration, by id.
	 *
	 * @param array<string, mixed> $toRun The reviewed PayrollRun.
	 * @param array<string, array<string, mixed>> $runsById All PayrollRuns, by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function otherRunsOfAdministration(array $toRun, array $runsById): array {
		$administrationId = (string)($toRun['administrationId'] ?? '');
		$toRunId = (string)($toRun['id'] ?? $toRun['@self']['id'] ?? '');

		$runs = [];
		foreach ($runsById as $candidateId => $candidate) {
			if ($candidateId === $toRunId || (string)($candidate['administrationId'] ?? '') !== $administrationId) {
				continue;
			}

			$runs[$candidateId] = $candidate;
		}

		return $runs;
	}//end otherRunsOfAdministration()

	/**
	 * The periods of the runs whose period is set and strictly before
	 * `$toPeriod` (string compare on the seeded YYYY-MM convention), by id.
	 *
	 * @param array<string, array<string, mixed>> $runs Candidate PayrollRuns, by id.
	 * @param string $toPeriod The reviewed run's period.
	 *
	 * @return array<string, string>
	 */
	private function earlierPeriods(array $runs, string $toPeriod): array {
		$periods = [];
		foreach ($runs as $candidateId => $candidate) {
			$period = (string)($candidate['period'] ?? '');
			if ($period !== '' && $period < $toPeriod) {
				$periods[$candidateId] = $period;
			}
		}

		return $periods;
	}//end earlierPeriods()

}//end class
