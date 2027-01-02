<?php

/**
 * Declaration tests for the BHV certification schema and its pages.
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
 * @spec openspec/specs/bhv-organisatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the BhvCertificering declaration.
 */
class BhvCertificationDeclarationTest extends TestCase {

	/**
	 * Decode a JSON file relative to the app root.
	 *
	 * @param string $relative Path under the app root.
	 *
	 * @return array<string, mixed>
	 */
	private function load(string $relative): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/' . $relative);
		self::assertNotFalse($raw);
		return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
	}//end load()

	/**
	 * The BhvCertificering schema.
	 *
	 * @return array<string, mixed>
	 */
	private function certification(): array {
		return $this->load('lib/Settings/register.d/hr-bhv.json')['components']['schemas']['BhvCertificering'];
	}//end certification()

	/**
	 * A certification needs an employee, a role and a validity date; the role is a closed enum.
	 *
	 * @return void
	 */
	public function testACertificationRecordValidates(): void {
		$certification = $this->certification();

		self::assertSame(['employeeId', 'rol', 'certificaatGeldigTot'], $certification['required']);
		self::assertContains('bhv_basis', $certification['properties']['rol']['enum']);
		self::assertArrayHasKey('certificaatBehaaldOp', $certification['properties']);
	}//end testACertificationRecordValidates()

	/**
	 * A renewal is a new record: the schema declares no lifecycle, so there is no state to change.
	 *
	 * @return void
	 */
	public function testARenewalIsANewRecordNotAStateChange(): void {
		$certification = $this->certification();

		self::assertArrayNotHasKey('x-openregister-lifecycle', $certification['configuration'] ?? []);
		self::assertArrayNotHasKey('status', $certification['properties']);
	}//end testARenewalIsANewRecordNotAStateChange()

	/**
	 * The BHV page lists plain facts, filterable by unit and role, with no adequacy indicator.
	 *
	 * @return void
	 */
	public function testThePageListsCertifiedPersonnelGroupedByUnitWithoutAnAdequacyVerdict(): void {
		$config = null;
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] === 'BhvCertificeringen') {
				$config = $page['config'];
			}
		}
		self::assertNotNull($config);

		self::assertSame('BhvCertificering', $config['schema']);
		self::assertSame(['orgUnitId', 'rol'], $config['filters']);
		// A column is a key, or an object whose key is the property (the employee column resolves the name).
		$keys = array_map(static fn ($column) => is_array($column) === true ? $column['key'] : $column, $config['columns']);
		self::assertSame(['employeeId', 'rol', 'certificaatGeldigTot', 'orgUnitId'], $keys);
		foreach (['coverage', 'ratio', 'dekking', 'adequa', 'indicator'] as $word) {
			self::assertStringNotContainsStringIgnoringCase($word, (string) json_encode($config['columns']));
		}
	}//end testThePageListsCertifiedPersonnelGroupedByUnitWithoutAnAdequacyVerdict()

	/**
	 * Scoping is by the existing OrgUnit; no Location or Vestiging schema exists.
	 *
	 * @return void
	 */
	public function testNoLocationSchemaExists(): void {
		self::assertSame('OrgUnit', $this->certification()['properties']['orgUnitId']['$ref']);

		$names = [];
		foreach (glob(dirname(__DIR__, 3) . '/lib/Settings/register.d/*.json') ?: [] as $file) {
			$decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
			$names   = array_merge($names, array_keys($decoded['components']['schemas'] ?? []));
		}
		self::assertContains('OrgUnit', $names);
		foreach (['Location', 'Vestiging', 'Site', 'Locatie'] as $site) {
			self::assertNotContains($site, $names);
		}
	}//end testNoLocationSchemaExists()

	/**
	 * The BHV page sits under the Verlof & verzuim group.
	 *
	 * @return void
	 */
	public function testTheBhvPageIsReachableUnderLeaveAndAbsence(): void {
		$children = null;
		foreach ($this->load('src/manifest.effective.json')['menu'] as $group) {
			if ($group['id'] === 'VerlofVerzuimGroup') {
				$children = array_column($group['children'], 'id');
			}
		}
		self::assertNotNull($children);
		self::assertContains('BhvCertificeringen', $children);
		self::assertNotContains(
			'BhvCertificeringen',
			array_column($this->load('src/manifest.effective.json')['menu'], 'id'),
			'BHV adds no top-level menu entry'
		);
	}//end testTheBhvPageIsReachableUnderLeaveAndAbsence()

	/**
	 * The Dashboard has no dedicated BHV widget: expiring certificates are
	 * rows of the one Open obligations list, beside expiring contracts.
	 *
	 * @return void
	 */
	public function testTheDashboardHasNoDedicatedBhvWidget(): void {
		$dashboard = null;
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] === 'Dashboard') {
				$dashboard = $page;
			}
		}
		self::assertNotNull($dashboard);

		$obligations = [];
		foreach ($dashboard['config']['widgets'] as $widget) {
			$encoded = json_encode($widget, JSON_THROW_ON_ERROR);
			self::assertStringNotContainsStringIgnoringCase('"title":"Aflopende BHV', $encoded);
			self::assertNotSame('BhvCertificering', $widget['content']['schema'] ?? null, 'no widget lists BhvCertificering on its own');
			if (($widget['content']['endpointSource']['url'] ?? null) === '/apps/humaniq/api/analytics/obligations') {
				$obligations[] = $widget;
			}
		}
		self::assertCount(1, $obligations, 'one shared Open obligations list');
		self::assertSame('object-table', $obligations[0]['type']);
	}//end testTheDashboardHasNoDedicatedBhvWidget()
}//end class
