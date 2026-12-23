<?php

/**
 * PicksCoveringContract.
 *
 * The contract that covers a date: started on or before it, not ended before
 * it, the latest start winning.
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
 * @spec exclude helper shared by services, no behavioural spec surface.
 */

declare(strict_types=1);

namespace OCA\Humaniq\Support;

/**
 * Picks the contract covering a date.
 */
trait PicksCoveringContract {

	/**
	 * The contract covering the date, the latest start winning; null when none does.
	 *
	 * @param array<int, array<string, mixed>> $contracts The contracts.
	 * @param string                           $onDate    ISO date.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function coveringOn(array $contracts, string $onDate): ?array {
		$found = null;
		foreach ($contracts as $contract) {
			if (self::runsOn(contract: $contract, onDate: $onDate) === true && self::startsAfter(contract: $contract, found: $found) === true) {
				$found = $contract;
			}
		}

		return $found;
	}//end coveringOn()

	/**
	 * Whether the contract has started on the date and not ended before it.
	 *
	 * @param array<string, mixed> $contract The contract.
	 * @param string               $onDate   ISO date.
	 *
	 * @return bool
	 */
	private static function runsOn(array $contract, string $onDate): bool {
		$start = (string)($contract['startDate'] ?? '');
		$end = trim((string)($contract['endDate'] ?? ''));
		return $start !== '' && $start <= $onDate && ($end === '' || $end >= $onDate);
	}//end runsOn()

	/**
	 * Whether the contract starts after the one found so far (or none is found).
	 *
	 * @param array<string, mixed>      $contract The contract, carrying a startDate.
	 * @param array<string, mixed>|null $found    The contract found so far.
	 *
	 * @return bool
	 */
	private static function startsAfter(array $contract, ?array $found): bool {
		return $found === null || (string)$contract['startDate'] > (string)$found['startDate'];
	}//end startsAfter()
}//end trait
