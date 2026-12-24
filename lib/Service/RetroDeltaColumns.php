<?php

/**
 * Retro Delta Columns
 *
 * The delta columns of a PayrollAdjustment, taken from a computed delta.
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
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Maps a computed delta in euros onto the PayrollAdjustment delta columns.
 *
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-002
 */
final class RetroDeltaColumns {

	/**
	 * The delta columns of a PayrollAdjustment.
	 *
	 * @param array<string, mixed> $deltaEuros The delta in euros.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-002
	 */
	public static function columns(array $deltaEuros): array {
		return [
			'deltaGross' => $deltaEuros['gross'],
			'deltaLoonheffing' => $deltaEuros['loonheffing'],
			'deltaNet' => $deltaEuros['net'],
			'deltaWerknemersverzekeringen' => $deltaEuros['werknemersverzekeringen'],
			'deltaZvw' => $deltaEuros['zvw'],
			'deltaVolksverzekeringen' => $deltaEuros['volksverzekeringen'],
			'deltaVakantiegeldReserved' => $deltaEuros['vakantiegeldReserved'],
		];

	}//end columns()

}//end class
