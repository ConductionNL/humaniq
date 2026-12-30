<?php

/**
 * Retro Engine Inputs
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The payroll engine's static factories behind instance methods, so the retro
 * services take them as a dependency instead of reaching for them statically.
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

use OCA\Humaniq\Payroll\AwfTariffResolver;
use OCA\Humaniq\Payroll\CalculationInput;
use OCA\Humaniq\Payroll\TaxTables;

/**
 * Builds the engine's tables and input, and the stored delta columns.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Every method is a one-call adapter over a pure static factory of the payroll engine.
 *
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
 */
class RetroEngineInputs {

	/**
	 * The tax tables of one year.
	 *
	 * @param string $tableId The table set id, `nl-YYYY`.
	 *
	 * @return TaxTables
	 *
	 * @throws \Throwable When the table set does not exist.
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
	 */
	public function taxTables(string $tableId): TaxTables {
		return TaxTables::load($tableId);
	}//end taxTables()

	/**
	 * The engine input from its decoded form.
	 *
	 * @param array<string, mixed> $decoded The decoded input.
	 *
	 * @return CalculationInput
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
	 */
	public function calculationInput(array $decoded): CalculationInput {
		return CalculationInput::fromDecoded($decoded);
	}//end calculationInput()

	/**
	 * The Awf tariff the shared resolution gives a contract and payslip.
	 *
	 * @param array<string, mixed> $contract The covering EmploymentContract.
	 * @param array<string, mixed> $slip     The date of birth, period and paid hours.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
	 */
	public function awfTariff(array $contract, array $slip): string {
		$resolved = AwfTariffResolver::resolve($contract, $slip);
		return $resolved['tariff'];
	}//end awfTariff()

	/**
	 * The stored delta columns of a PayrollAdjustment.
	 *
	 * @param array<string, float> $deltaEuros The delta per figure.
	 *
	 * @return array<string, float>
	 *
	 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
	 */
	public function deltaColumns(array $deltaEuros): array {
		return RetroDeltaColumns::columns($deltaEuros);
	}//end deltaColumns()

}//end class
