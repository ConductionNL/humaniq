<?php

/**
 * The WNT seed, menu placement and register shape.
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
 * @spec openspec/specs/wnt-disclosure/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Standards\RuleEngine;
use PHPUnit\Framework\TestCase;

/**
 * The seeded topfunctionarissen give exactly one WNT violation, the
 * disclosures sit in the payroll menu, and no annual-report object exists.
 *
 * @spec openspec/specs/wnt-disclosure/spec.md
 */
class WntSeedAndMenuTest extends TestCase {

	private const ROOT = __DIR__ . '/../../../';

	/**
	 * @return void
	 */
	protected function setUp(): void {
		RuleEngine::reset();

	}//end setUp()

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		RuleEngine::reset();

	}//end tearDown()

	/**
	 * Decode one shipped JSON file.
	 *
	 * @param string $relative Path from the app root.
	 *
	 * @return array<mixed>
	 */
	private function json(string $relative): array {
		$data = json_decode((string)file_get_contents(self::ROOT . $relative), true);
		$this->assertIsArray($data, $relative . ' must parse');

		return $data;

	}//end json()

	/**
	 * Auditing the three seeded disclosures reports exactly one norm
	 * violation: the topfunctionaris over the norm without an exemption.
	 *
	 * @spec openspec/specs/wnt-disclosure/spec.md#REQ-WNT-005
	 *
	 * @return void
	 */
	public function testTheSeedReproducesExactlyOneViolation(): void {
		$objects = $this->json('lib/Settings/register.d/hr-seed.json')['components']['objects'];

		$employees = [];
		$disclosures = [];
		foreach ($objects as $object) {
			$schema = ($object['@self']['schema'] ?? '');
			if ($schema === 'Employee') {
				$slug = (string)$object['@self']['slug'];
				$employees[$slug] = array_merge($object, ['id' => $slug]);
			}

			if ($schema === 'WntDisclosure') {
				$disclosures[(string)$object['@self']['slug']] = $object;
			}
		}

		$this->assertCount(3, $disclosures, 'three seeded disclosures');
		$topfunctionarissen = array_filter($employees, static fn (array $e): bool => ($e['wntTopfunctionaris'] ?? false) === true);
		$this->assertCount(3, $topfunctionarissen, 'three seeded topfunctionarissen');

		$context = ['jurisdiction' => 'NL', 'related' => ['Employee' => ['byId' => $employees]]];
		$flagged = [];
		foreach ($disclosures as $slug => $disclosure) {
			$disclosure['employeeId'] = preg_replace('/^@ref:/', '', (string)$disclosure['employeeId']);
			$this->assertArrayHasKey($disclosure['employeeId'], $employees, $slug . ' points at a seeded employee');
			foreach (RuleEngine::evaluate('WntDisclosure', $disclosure, $context) as $violation) {
				if ($violation->ruleId === 'nl-wnt-norm-overschrijding') {
					$flagged[] = $slug;
				}
			}
		}

		$this->assertSame(['wnt-disclosure-molenaar-2026'], $flagged);

	}//end testTheSeedReproducesExactlyOneViolation()

	/**
	 * WntDisclosures is an entry of the existing PayrollGroup and not a
	 * top-level menu item of its own.
	 *
	 * @spec openspec/specs/wnt-disclosure/spec.md#REQ-WNT-004
	 *
	 * @return void
	 */
	public function testDisclosuresSitInThePayrollGroup(): void {
		$menu = $this->json('src/manifest.effective.json')['menu'];

		$parents = [];
		foreach ($menu as $entry) {
			$this->assertNotSame('WntDisclosures', $entry['id'] ?? null, 'no new top-level entry');
			foreach (($entry['children'] ?? []) as $child) {
				if (($child['id'] ?? null) === 'WntDisclosures') {
					$parents[] = $entry['id'];
				}
			}
		}

		$this->assertSame(['PayrollGroup'], $parents);

	}//end testDisclosuresSitInThePayrollGroup()

	/**
	 * The year's report is a filter over WntDisclosure rows: the register
	 * declares no aggregate WNT or annual-report schema.
	 *
	 * @spec openspec/specs/wnt-disclosure/spec.md#REQ-WNT-002
	 *
	 * @return void
	 */
	public function testNoAggregateReportSchemaExists(): void {
		$names = [];
		foreach (glob(self::ROOT . 'lib/Settings/register.d/*.json') as $file) {
			$fragment = json_decode((string)file_get_contents($file), true);
			$names = array_merge($names, array_keys($fragment['components']['schemas'] ?? []));
		}

		$this->assertContains('WntDisclosure', $names);
		$wnt = array_values(array_filter($names, static fn (string $n): bool => stripos($n, 'wnt') !== false));
		$this->assertSame(['WntDisclosure'], $wnt);
		foreach ($names as $name) {
			$this->assertDoesNotMatchRegularExpression('/annual.?report|jaarverslag|verantwoording/i', $name);
		}

	}//end testNoAggregateReportSchemaExists()
}//end class
