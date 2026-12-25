<?php

/**
 * Declaration tests for the uitzend (agency work) surface.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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
 * @spec openspec/specs/uitzend-flexpool/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests that an agency worker is an ordinary Employee and EmploymentContract.
 */
class UitzendDeclarationTest extends TestCase {

	/**
	 * Every schema declared in any register fragment.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function allSchemas(): array {
		$all = [];
		foreach (glob(dirname(__DIR__, 3) . '/lib/Settings/register.d/*.json') ?: [] as $file) {
			$decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
			$all     = array_replace_recursive($all, $decoded['components']['schemas'] ?? []);
		}
		return $all;
	}//end allSchemas()

	/**
	 * An agency contract is the ordinary contract with type agency; no client-side schema exists.
	 *
	 * @return void
	 */
	public function testAnAgencyWorkerIsAnOrdinaryEmployeeAndContractPair(): void {
		$schemas = $this->allSchemas();

		self::assertContains('agency', $schemas['EmploymentContract']['properties']['type']['enum']);
		self::assertArrayHasKey('Employee', $schemas);
		foreach (['Bureau', 'InhuurOpdracht', 'Inlener', 'Uitzendbureau', 'Opdracht'] as $clientSide) {
			self::assertArrayNotHasKey($clientSide, $schemas, $clientSide . ' is a client-side schema');
		}
	}//end testAnAgencyWorkerIsAnOrdinaryEmployeeAndContractPair()

	/**
	 * The agency rule fields live on the contract, with no separate object.
	 *
	 * @return void
	 */
	public function testTheAgencyFieldsLiveOnTheContract(): void {
		$properties = $this->allSchemas()['EmploymentContract']['properties'];

		foreach (['uitzendFase', 'uitzendbedingVanToepassing', 'inlenersbeloningReferentie'] as $field) {
			self::assertArrayHasKey($field, $properties);
		}
	}//end testTheAgencyFieldsLiveOnTheContract()
}//end class
