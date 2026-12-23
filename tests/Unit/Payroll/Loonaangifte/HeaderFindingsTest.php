<?php

/**
 * The header findings of a loonaangifte message: the administration's tax number.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll\Loonaangifte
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
 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll\Loonaangifte;

use OCA\Humaniq\Payroll\Loonaangifte\LoonaangifteMessageBuilder;
use PHPUnit\Framework\TestCase;

/**
 * A loonheffingennummer is nine digits passing the elfproef, an L and a subnumber 01-99.
 */
class HeaderFindingsTest extends TestCase {

	/**
	 * The kinds of the findings a message with the given tax number carries.
	 *
	 * @param string $taxNumber The loonheffingennummer.
	 *
	 * @return array<int, string> The finding kinds.
	 */
	private function kinds(string $taxNumber): array {
		$administration = [
			'loonheffingennummer' => $taxNumber,
			'name' => 'Conduction Demo B.V.',
			'aangifteContactName' => 'Sam Jansen',
			'aangifteContactPhone' => '0201234567',
		];
		$built = LoonaangifteMessageBuilder::build($administration, ['idBer' => 'B1', 'createdAt' => '2026-02-01T00:00:00', 'relNr' => '12345678', 'software' => 'Humaniq'], ['period' => ['2026-01-01', '2026-01-31'], 'lines' => []]);

		return array_column($built['findings'], 'kind');
	}//end kinds()

	/**
	 * A well-formed number raises no finding.
	 *
	 * @return void
	 */
	public function testValidNumberIsAccepted(): void {
		$this->assertNotContains('administration-tax-number-invalid', $this->kinds('123456782L01'));
	}//end testValidNumberIsAccepted()

	/**
	 * Subnumber 00, a failing elfproef and a malformed number each raise the finding.
	 *
	 * @return void
	 */
	public function testInvalidNumbersAreFlagged(): void {
		foreach (['123456782L00', '123456783L01', '123456782X01', ''] as $number) {
			$this->assertContains('administration-tax-number-invalid', $this->kinds($number), $number);
		}
	}//end testInvalidNumbersAreFlagged()

}//end class
