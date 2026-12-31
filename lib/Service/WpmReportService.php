<?php

/**
 * WPM Report Service
 *
 * Compiles the yearly werkgebonden personenmobiliteit (WPM) kilometres for
 * one administration (expenses-travel-calculation D5): business kilometres
 * from approved and paid travel claims, commuting kilometres from approved
 * commuting arrangements under the 214-day rule pro rata for the months
 * they were active, both per transport mode and fuel type; the number of
 * people employed in the year against the 100-employee threshold; and the
 * trips that name no transport mode, listed rather than counted under a
 * guessed one. The result is kept as one `WpmReport` per administration and
 * year, updated on every compile.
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
 * @spec openspec/specs/expenses-travel-calculation/spec.md#REQ-TRV-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\WpmReportServiceInterface;
use Override;

/**
 * Keeps the yearly mobility figures of one administration: the figures come from
 * OpenRegister's report engine (the `wpm-report`, `wpm-commute-report` and
 * `wpm-headcount-report` templates), and the report is saved as one `WpmReport`
 * object per administration and year.
 *
 * @spec openspec/specs/expenses-travel-calculation/spec.md#REQ-TRV-004
 */
class WpmReportService implements WpmReportServiceInterface {

	/**
	 * The headcount from which the reporting duty applies.
	 *
	 * @var int
	 */
	public const THRESHOLD = 100;

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $gateway Reads and writes the register.
	 * @param WpmTemplateRender    $engine  The figures, from OpenRegister's report engine.
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
		private readonly WpmTemplateRender $engine,
	) {

	}//end __construct()

	/**
	 * Compile and keep the report for an administration and a year.
	 *
	 * @param string $administrationId The administration.
	 * @param int    $year             The calendar year.
	 * @param string $userId           Who compiles it.
	 *
	 * @return array<string, mixed> The report as saved, with its id.
	 *
	 * @spec openspec/specs/expenses-travel-calculation/spec.md#REQ-TRV-004
	 */
	#[Override]
	public function compile(string $administrationId, int $year, string $userId): array {
		$report = $this->report(figures: $this->engine->figures(administrationId: $administrationId, year: $year), header: ['administrationId' => $administrationId, 'year' => $year, 'userId' => $userId]);
		$saved = $this->gateway->save(payload: $report, schema: 'WpmReport', uuid: $this->storedReportId(administrationId: $administrationId, year: $year));

		return array_merge($report, ['id' => (string)$saved->getUuid()]);
	}//end compile()

	/**
	 * The report as it is saved.
	 *
	 * @param array<string, mixed>                                    $figures The engine's figures.
	 * @param array{administrationId: string, year: int, userId: string} $header  The administration, the year and who compiles.
	 *
	 * @return array<string, mixed>
	 */
	private function report(array $figures, array $header): array {
		return [
			'administrationId' => $header['administrationId'],
			'year' => $header['year'],
			'employeeCount' => $figures['employeeCount'],
			'meetsThreshold' => $figures['employeeCount'] >= self::THRESHOLD,
			'businessKm' => $figures['businessKm'],
			'commuteKm' => $figures['commuteKm'],
			'totalBusinessKm' => $figures['totalBusinessKm'],
			'totalCommuteKm' => $figures['totalCommuteKm'],
			'tripsWithoutMode' => $figures['tripsWithoutMode'],
			'compiledAt' => gmdate('Y-m-d\TH:i:s\Z'),
			'compiledBy' => $header['userId'],
		];
	}//end report()

	/**
	 * The id of the report kept for the administration and year, or null when there is none yet.
	 *
	 * @param string $administrationId The administration.
	 * @param int    $year             The year.
	 *
	 * @return string|null
	 */
	private function storedReportId(string $administrationId, int $year): ?string {
		$existing = $this->gateway->findFiltered('WpmReport', ['administrationId' => $administrationId, 'year' => $year]);
		$uuid = ($existing === [] ? '' : (string)($existing[0]['id'] ?? ''));

		return ($uuid === '' ? null : $uuid);
	}//end storedReportId()
}//end class
