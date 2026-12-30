<?php

/**
 * ReadsRegisterRows.
 *
 * Read-only access to the humaniq register for a service that has
 * $container, $settingsService and $logger: loads capped schema rows as
 * plain arrays and reads a stored row's id.
 *
 * @category Support
 * @package  OCA\Humaniq\Support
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
 * @spec exclude object row plumbing shared by services and jobs, no behavioural spec surface.
 */

declare(strict_types=1);

namespace OCA\Humaniq\Support;

/**
 * Loads register rows and reads their ids.
 */
trait ReadsRegisterRows {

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
	 * The id of a stored row, falling back to `@self.id`.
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
}//end trait
