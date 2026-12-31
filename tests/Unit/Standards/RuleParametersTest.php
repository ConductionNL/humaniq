<?php

/**
 * Unit tests for RuleParameters.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Standards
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
 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Standards\RuleParameters;
use PHPUnit\Framework\TestCase;

/**
 * The parameters of a corpus rule come from the catalogue, by rule id.
 *
 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
 */
class RuleParametersTest extends TestCase {

	/**
	 * The break rule carries its statutory tiers.
	 *
	 * @return void
	 */
	public function testTheBreakRuleCarriesItsTiers(): void {
		$parameters = (new RuleParameters())->forRule('nl-atw-pauze');

		$this->assertIsArray($parameters);
		$this->assertIsArray($parameters['breakTiers']);
		$this->assertNotEmpty($parameters['breakTiers']);
	}//end testTheBreakRuleCarriesItsTiers()

	/**
	 * An unknown rule id has no parameters.
	 *
	 * @return void
	 */
	public function testAnUnknownRuleHasNoParameters(): void {
		$this->assertNull((new RuleParameters())->forRule('nl-no-such-rule'));
	}//end testAnUnknownRuleHasNoParameters()

}//end class
