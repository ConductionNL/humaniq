<?php

/**
 * What the hr-assets fragment declares for Asset and AssetAssignment.
 *
 * Reads the fragment as JSON and checks the schema facts the asset-management
 * scenarios rest on: required fields, the category enum, defaults and nullable
 * fiscal facts, the absence of a schema-level conditional, the custody
 * lifecycle and the AssetAssignment defaults.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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

namespace OCA\Humaniq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * The asset schemas as declared in lib/Settings/register.d/hr-assets.json.
 *
 * @spec openspec/specs/asset-management/spec.md
 */
class AssetRegisterDeclarationTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/hr-assets.json';

	/**
	 * Read one schema of the fragment.
	 *
	 * @param string $name The schema name.
	 *
	 * @return array<string,mixed>
	 */
	private function schema(string $name): array {
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true, 512, JSON_THROW_ON_ERROR);

		return $fragment['components']['schemas'][$name];
	}

	public function testAnAssetNeedsOnlyANameACategoryAndAStatus(): void {
		$asset = $this->schema('Asset');

		self::assertSame(['name', 'category', 'status'], $asset['required']);
		self::assertTrue($asset['properties']['active']['default']);
		foreach (['serialNumber', 'licencePlate', 'purchaseDate', 'purchaseValue', 'listPrice', 'fuelType', 'companyCarTaxCategory'] as $optional) {
			self::assertTrue($asset['properties'][$optional]['nullable'], $optional . ' is nullable');
			self::assertArrayNotHasKey('default', $asset['properties'][$optional], $optional . ' has no default, so it stays null');
		}
	}

	public function testACategoryOutsideTheEnumIsNotDeclared(): void {
		$category = $this->schema('Asset')['properties']['category']['enum'];

		self::assertSame(['laptop', 'phone', 'vehicle', 'tool', 'accessPass', 'clothing', 'other'], $category);
		self::assertNotContains('furniture', $category);
	}

	public function testTheSchemaCarriesNoConditionalRequired(): void {
		$asset = $this->schema('Asset');

		foreach (['allOf', 'anyOf', 'oneOf', 'if', 'then'] as $keyword) {
			self::assertArrayNotHasKey($keyword, $asset, 'a schema-level conditional the validator never sees');
		}
		self::assertNotContains('listPrice', $asset['required']);
	}

	public function testAnIssuedAssetCannotBeWrittenOff(): void {
		$lifecycle = $this->schema('Asset')['configuration']['x-openregister-lifecycle'];

		self::assertSame('status', $lifecycle['field']);
		self::assertSame('available', $lifecycle['initial']);
		self::assertSame(['available', 'checkedIn'], $lifecycle['transitions']['writeOff']['from']);
		self::assertNotContains('issued', $lifecycle['transitions']['writeOff']['from']);
		self::assertSame(['issued'], $lifecycle['transitions']['checkIn']['from']);
	}

	public function testAReturnedAssetCanReenterStock(): void {
		$transitions = $this->schema('Asset')['configuration']['x-openregister-lifecycle']['transitions'];

		self::assertSame(['checkedIn'], $transitions['release']['from']);
		self::assertSame('available', $transitions['release']['to']);
		self::assertSame(['available'], $transitions['issue']['from']);
		self::assertSame('issued', $transitions['issue']['to']);
	}

	public function testAnOpenAssignmentNeedsOnlyTheAssetTheEmployeeAndTheIssueDate(): void {
		$assignment = $this->schema('AssetAssignment');

		self::assertSame(['assetId', 'employeeId', 'issuedOn'], $assignment['required']);
		self::assertTrue($assignment['properties']['returnedOn']['nullable']);
		self::assertFalse($assignment['properties']['issueReceiptSigned']['default']);
		self::assertSame(0, $assignment['properties']['employeeContribution']['default']);
	}

	public function testAnAssignmentReferencesItsAssetAndEmployeeAsUuids(): void {
		$properties = $this->schema('AssetAssignment')['properties'];

		self::assertSame('Asset', $properties['assetId']['$ref']);
		self::assertSame('uuid', $properties['assetId']['format']);
		self::assertSame('Employee', $properties['employeeId']['$ref']);
		self::assertSame('uuid', $properties['employeeId']['format']);
	}
}
