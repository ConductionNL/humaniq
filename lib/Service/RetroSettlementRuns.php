<?php

/**
 * Retro Settlement Runs
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Finds the period and the PayrollRun a retro adjustment settles into
 * (retro-adjustments design.md D4), read only.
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
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\Humaniq\Support\LoadsAllRows;
use OCA\Humaniq\Support\ResolvesObjectService;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Resolves the settlement period and run of a retro adjustment.
 *
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-003
 */
class RetroSettlementRuns {

	use ConvertsRowsToArrays;
	use ResolvesObjectService;
	use LoadsAllRows;

	/**
	 * Max objects loaded per type.
	 *
	 * @var int
	 */
	private const LIMIT = 10000;

	/**
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param SettingsService $settingsService Register slug.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-003
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Resolve the settlement period: the given value when non-blank, else
	 * the most recent open draft PayrollRun's period (design.md D4's
	 * "current open period" default). Null when neither resolves.
	 *
	 * @param string|null $given The caller-supplied settlement period, or null.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-003
	 */
	public function settlementPeriod(?string $given): ?string {
		$given = trim((string)$given);
		if ($given !== '') {
			return $given;
		}

		$periods = array_filter(array_map(static fn (array $run): string => self::draftPeriod($run), $this->loadAll('PayrollRun')), static fn (string $period): bool => $period !== '');

		return ($periods === []) ? null : max($periods);
	}//end settlementPeriod()

	/**
	 * The wage period of a draft run, '' for a run that is not a draft or has no period.
	 *
	 * @param array<string, mixed> $run The PayrollRun.
	 *
	 * @return string
	 */
	private static function draftPeriod(array $run): string {
		return ((string)($run['status'] ?? '') === 'draft') ? (string)($run['period'] ?? '') : '';
	}//end draftPeriod()

	/**
	 * The PayrollRun of a given (period, administrationId), any status --
	 * used only to stamp `settlementPayrollRunId` when applying (design.md
	 * D4). Not required to exist.
	 *
	 * @param string $period Wage period, `YYYY-MM`.
	 * @param string $administrationId The administration.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-003
	 */
	public function runIdForPeriod(string $period, string $administrationId): string|null {
		foreach ($this->loadAll('PayrollRun') as $run) {
			if ((string)($run['period'] ?? '') === $period
				&& (string)($run['administrationId'] ?? '') === $administrationId
			) {
				return ($this->idOf($run) === '' ? null : $this->idOf($run));
			}
		}

		return null;
	}//end runIdForPeriod()

	/**
	 * The id of a stored row.
	 *
	 * @param array<string, mixed> $row The stored row.
	 *
	 * @return string
	 */
	private function idOf(array $row): string {
		return (string)($row['id'] ?? $row['@self']['id'] ?? '');
	}//end idOf()

	/**
	 * The register slug.
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) Called from LoadsAllRows::loadAll().
	 *
	 * @return string
	 */
	private function register(): string {
		return $this->settingsService->getRegisterSlug();
	}//end register()

}//end class
