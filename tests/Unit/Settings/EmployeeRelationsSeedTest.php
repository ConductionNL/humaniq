<?php

/**
 * Employee relations and the vacancy lifecycle, read from the register.
 *
 * The seeded Timesheet and Expense objects point at their Employee through a
 * `$ref: Employee` property; OpenRegister's relation graph follows that
 * reference, so it resolves when the referenced seed exists. The Vacancy
 * lifecycle is the declared publish/close walk with `gesloten` terminal.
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
 * @spec openspec/specs/humaniq-employee-relations/spec.md
 * @spec openspec/specs/recruiting-vacancies/spec.md
 * @spec openspec/specs/fleet-bijtelling/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for seeded employee references and the vacancy lifecycle.
 */
class EmployeeRelationsSeedTest extends TestCase {

	/**
	 * Every seeded object in the register fragments.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function seeds(): array {
		$objects = [];
		foreach (glob(dirname(__DIR__, 3) . '/lib/Settings/register.d/*.json') as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			$objects  = array_merge($objects, ($fragment['components']['objects'] ?? []));
		}
		return $objects;
	}//end seeds()

	/**
	 * The schemas whose employeeId must resolve to an Employee.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function referencingSchemas(): array {
		return [
			'Timesheet' => ['Timesheet'],
			'Expense'   => ['Expense'],
		];
	}//end referencingSchemas()

	/**
	 * Humaniq-employee-relations "A Timesheet's employeeId resolves to a real Employee object" and "An
	 * Expense claim's employeeId resolves to a real Employee object": the property is a `$ref: Employee`
	 * (what the relation graph follows), and every seeded object's reference names a seeded Employee.
	 *
	 * @param string $schemaName The referencing schema.
	 *
	 * @spec openspec/specs/humaniq-employee-relations/spec.md
	 *
	 * @return void
	 */
	#[DataProvider('referencingSchemas')]
	public function testEverySeededEmployeeIdResolvesToASeededEmployee(string $schemaName): void {
		$property = RegisterSchemaValidator::schema($schemaName)['properties']['employeeId'];
		self::assertSame('Employee', $property['$ref']);

		$seeds     = $this->seeds();
		$employees = [];
		foreach ($seeds as $seed) {
			if (($seed['@self']['schema'] ?? null) === 'Employee') {
				$employees[] = '@ref:' . $seed['@self']['slug'];
			}
		}

		$checked = 0;
		foreach ($seeds as $seed) {
			if (($seed['@self']['schema'] ?? null) !== $schemaName) {
				continue;
			}
			$checked++;
			self::assertContains(
				$seed['employeeId'] ?? null,
				$employees,
				$seed['@self']['slug'] . ' points at an Employee seed'
			);
		}
		self::assertGreaterThan(0, $checked, 'the seed carries ' . $schemaName . ' objects');
	}//end testEverySeededEmployeeIdResolvesToASeededEmployee()

	/**
	 * Recruiting-vacancies "Vacancy walks publish and close": publiceren takes a concept vacancy to
	 * gepubliceerd with a client-writable publishedDate on the carrying write, sluiten takes it to gesloten,
	 * and gesloten is terminal with no transition out of it.
	 *
	 * @spec openspec/specs/recruiting-vacancies/spec.md
	 *
	 * @return void
	 */
	public function testAVacancyWalksPublishAndClose(): void {
		$schema    = RegisterSchemaValidator::schema('Vacancy');
		$lifecycle = $schema['configuration']['x-openregister-lifecycle'];

		self::assertSame('concept', $lifecycle['initial']);
		$publish = $lifecycle['transitions']['publiceren'];
		self::assertSame(['concept'], $publish['from']);
		self::assertSame('gepubliceerd', $publish['to']);
		self::assertArrayHasKey('publishedDate', $schema['properties']);
		self::assertNotTrue(($schema['properties']['publishedDate']['readOnly'] ?? false));

		$close = $lifecycle['transitions']['sluiten'];
		self::assertSame(['gepubliceerd'], $close['from']);
		self::assertSame('gesloten', $close['to']);

		self::assertContains('gesloten', $lifecycle['terminal']);
		foreach ($lifecycle['transitions'] as $name => $transition) {
			self::assertNotContains('gesloten', $transition['from'], $name . ' leaves a closed vacancy');
		}
	}//end testAVacancyWalksPublishAndClose()

	/**
	 * Fleet-bijtelling "A vehicle Asset carries the fiscal facts a bijtelling assignment needs": the vehicle
	 * Asset and its AssetAssignment validate, both references are uuid `$ref`s to Asset and Employee, and no
	 * Vehicle or CarAssignment schema exists or is referenced.
	 *
	 * @spec openspec/specs/fleet-bijtelling/spec.md
	 *
	 * @return void
	 */
	public function testAVehicleAssetCarriesTheBijtellingFacts(): void {
		$asset = RegisterSchemaValidator::schema('Asset');
		foreach (['category' => 'vehicle', 'fuelType' => 'gasoline', 'companyCarTaxCategory' => 'standard'] as $field => $value) {
			self::assertContains($value, $asset['properties'][$field]['enum']);
		}
		self::assertSame('number', $asset['properties']['listPrice']['type']);

		$assignment = RegisterSchemaValidator::schema('AssetAssignment');
		foreach (['assetId' => 'Asset', 'employeeId' => 'Employee'] as $field => $target) {
			self::assertSame($target, $assignment['properties'][$field]['$ref']);
			self::assertSame('uuid', $assignment['properties'][$field]['format']);
		}
		self::assertSame(
			[],
			RegisterSchemaValidator::errors(
				'AssetAssignment',
				array_filter(
					[
						'assetId'              => '5b1d3f4e-0000-4000-8000-000000000001',
						'employeeId'           => '5b1d3f4e-0000-4000-8000-000000000002',
						'employeeContribution' => 325,
						'issuedOn'             => '2026-01-01',
					],
					static fn (string $key): bool => array_key_exists($key, $assignment['properties']),
					ARRAY_FILTER_USE_KEY
				)
			)
		);

		foreach (['Vehicle', 'CarAssignment'] as $absent) {
			try {
				RegisterSchemaValidator::schema($absent);
				self::fail($absent . ' must not be a schema');
			} catch (\RuntimeException) {
				// Expected: the schema is not declared.
			}
			foreach ([$asset, $assignment] as $schema) {
				foreach ($schema['properties'] as $property) {
					self::assertNotSame($absent, ($property['$ref'] ?? null));
				}
			}
		}
	}//end testAVehicleAssetCarriesTheBijtellingFacts()
}//end class
