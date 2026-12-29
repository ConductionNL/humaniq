<?php

/**
 * The Asset and AssetAssignment schemas and the Asset custody lifecycle.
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
 * @spec openspec/specs/asset-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * A new asset validates in stock, an unknown category is refused, an issued
 * asset cannot be written off, a checked-in asset returns to stock, and an
 * open uitgifte validates while one without an asset does not.
 *
 * @spec openspec/specs/asset-management/spec.md
 */
class AssetDeclarationTest extends TestCase {

	/**
	 * The properties that stay null when a new asset leaves them out.
	 */
	private const OPTIONAL_NULL = ['serialNumber', 'licencePlate', 'purchaseDate', 'purchaseValue', 'listPrice', 'fuelType', 'companyCarTaxCategory'];

	/**
	 * The declared Asset lifecycle transitions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function transitions(): array {
		$lifecycle = RegisterSchemaValidator::schema('Asset')['configuration']['x-openregister-lifecycle'];
		$this->assertSame('status', $lifecycle['field']);
		$this->assertSame('available', $lifecycle['initial']);

		return $lifecycle['transitions'];

	}//end transitions()

	/**
	 * The transition names that leave a status.
	 *
	 * @param string $status The current status.
	 *
	 * @return array<int, string>
	 */
	private function edgesFrom(string $status): array {
		$names = [];
		foreach ($this->transitions() as $name => $edge) {
			if (in_array($status, $edge['from'], true) === true) {
				$names[] = $name;
			}
		}

		sort($names);
		return $names;

	}//end edgesFrom()

	/**
	 * The phone of the scenario validates, active defaults to true and the
	 * optional facts have no default, so they are stored as null.
	 *
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-001
	 *
	 * @return void
	 */
	public function testANewPhoneValidatesInStock(): void {
		$properties = RegisterSchemaValidator::schema('Asset')['properties'];

		$this->assertSame([], RegisterSchemaValidator::errors('Asset', ['name' => 'Fairphone 5', 'category' => 'phone', 'status' => 'available']));
		$this->assertTrue($properties['active']['default']);
		foreach (self::OPTIONAL_NULL as $name) {
			$this->assertArrayNotHasKey('default', $properties[$name], $name);
			$this->assertTrue($properties[$name]['nullable'], $name);
		}

		$explicitNulls = array_fill_keys(self::OPTIONAL_NULL, null);
		$this->assertSame([], RegisterSchemaValidator::errors('Asset', array_merge(['name' => 'Fairphone 5', 'category' => 'phone', 'status' => 'available', 'active' => true], $explicitNulls)));

	}//end testANewPhoneValidatesInStock()

	/**
	 * Furniture is not a category.
	 *
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-001
	 *
	 * @return void
	 */
	public function testAnUnknownCategoryIsRefused(): void {
		$this->assertNotSame([], RegisterSchemaValidator::errors('Asset', ['name' => 'Bureau', 'category' => 'furniture', 'status' => 'available']));

	}//end testAnUnknownCategoryIsRefused()

	/**
	 * Write-off leaves only available and checkedIn; the only exit from
	 * issued is checkIn.
	 *
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-001
	 *
	 * @return void
	 */
	public function testAnIssuedAssetCannotBeWrittenOff(): void {
		$transitions = $this->transitions();

		$this->assertSame(['available', 'checkedIn'], $transitions['writeOff']['from']);
		$this->assertSame(['checkIn'], $this->edgesFrom('issued'));

	}//end testAnIssuedAssetCannotBeWrittenOff()

	/**
	 * Release takes a checked-in asset to available, from where issue is
	 * offered again.
	 *
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-001
	 *
	 * @return void
	 */
	public function testAReturnedAssetReEntersStock(): void {
		$transitions = $this->transitions();

		$this->assertSame(['checkedIn'], $transitions['release']['from']);
		$this->assertSame('available', $transitions['release']['to']);
		$this->assertContains('issue', $this->edgesFrom($transitions['release']['to']));
		$this->assertSame('issued', $transitions['issue']['to']);

	}//end testAReturnedAssetReEntersStock()

	/**
	 * Work shoes without any fiscal fact validate: none of the three vehicle
	 * facts is required.
	 *
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-001
	 *
	 * @return void
	 */
	public function testANonVehicleAssetNeedsNoFiscalFacts(): void {
		$required = RegisterSchemaValidator::schema('Asset')['required'];

		$this->assertSame([], RegisterSchemaValidator::errors('Asset', ['name' => 'Werkschoenen', 'category' => 'clothing', 'status' => 'available']));
		foreach (['listPrice', 'fuelType', 'companyCarTaxCategory'] as $name) {
			$this->assertNotContains($name, $required);
		}

	}//end testANonVehicleAssetNeedsNoFiscalFacts()

	/**
	 * An uitgifte without a return date validates, with the receipt flag
	 * false and the contribution 0 by default.
	 *
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-002
	 *
	 * @return void
	 */
	public function testAnOpenUitgifteIsValid(): void {
		$properties = RegisterSchemaValidator::schema('AssetAssignment')['properties'];
		$open = ['assetId' => '6f1c1c9e-0a4b-4d3e-9b8c-1a2b3c4d5e6f', 'employeeId' => '0b5e1f0c-7d2a-4c8e-8f1a-9e8d7c6b5a40', 'issuedOn' => '2026-06-15'];

		$this->assertSame([], RegisterSchemaValidator::errors('AssetAssignment', $open));
		$this->assertArrayNotHasKey('default', $properties['returnedOn']);
		$this->assertTrue($properties['returnedOn']['nullable']);
		$this->assertFalse($properties['issueReceiptSigned']['default']);
		$this->assertSame(0, $properties['employeeContribution']['default']);
		$this->assertSame([], RegisterSchemaValidator::errors('AssetAssignment', array_merge($open, ['returnedOn' => null, 'issueReceiptSigned' => false, 'employeeContribution' => 0])));

	}//end testAnOpenUitgifteIsValid()

	/**
	 * An uitgifte without assetId is refused.
	 *
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-002
	 *
	 * @return void
	 */
	public function testAnUitgifteWithoutAnAssetIsRefused(): void {
		$this->assertNotSame([], RegisterSchemaValidator::errors('AssetAssignment', ['employeeId' => '0b5e1f0c-7d2a-4c8e-8f1a-9e8d7c6b5a40', 'issuedOn' => '2026-06-15']));

	}//end testAnUitgifteWithoutAnAssetIsRefused()

	/**
	 * Scenario "Asset.status cannot be rewritten through the guarded save path":
	 * every state the lifecycle starts from is in the current dialect, and the
	 * old Dutch state is none of them, so no declared transition matches it.
	 *
	 * @spec openspec/specs/asset-management/spec.md#REQ-AST-001
	 *
	 * @return void
	 */
	public function testNoTransitionStartsFromTheOldDialect(): void {
		$statuses = RegisterSchemaValidator::schema('Asset')['properties']['status']['enum'];
		$this->assertNotContains('uitgegeven', $statuses);

		$from = [];
		foreach ($this->transitions() as $edge) {
			$from = array_merge($from, $edge['from']);
		}

		$this->assertNotSame([], $from);
		$this->assertSame([], array_values(array_diff($from, $statuses)), 'every from state is a current status');
		$this->assertNotContains('uitgegeven', $from);

	}//end testNoTransitionStartsFromTheOldDialect()
}//end class
