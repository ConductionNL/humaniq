<?php

/**
 * The working-calendar split between humaniq and openregister, in the register.
 *
 * Reads humaniq's merged register fragments. humaniq holds, per person, a
 * working pattern and non-working times; it holds no organisation calendar,
 * public holiday, freeze period or week-numbering setting (decision D19).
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
 * @spec openspec/specs/working-hours-per-person/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the working-calendar split.
 */
class WorkingHoursSplitTest extends TestCase {

	/**
	 * Property names per schema, merged over every register fragment.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function schemas(): array {
		$schemas = [];
		foreach (glob(dirname(__DIR__, 3) . '/lib/Settings/register.d/*.json') as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			foreach (($fragment['components']['schemas'] ?? []) as $name => $schema) {
				$schemas[$name] = array_values(array_unique(array_merge(($schemas[$name] ?? []), array_keys(($schema['properties'] ?? [])))));
			}
		}
		return $schemas;
	}//end schemas()

	/**
	 * Working-hours-per-person "The split holds in the register": a per-person working pattern and per-person
	 * non-working times, and no organisation calendar, public holiday, freeze period or week-numbering
	 * setting anywhere in the fragments.
	 *
	 * @spec openspec/specs/working-hours-per-person/spec.md
	 *
	 * @return void
	 */
	public function testTheSplitHoldsInTheRegister(): void {
		$schemas = $this->schemas();

		foreach (['WorkingPattern', 'NonWorkingTime'] as $perPerson) {
			self::assertArrayHasKey($perPerson, $schemas);
			self::assertContains('employeeId', $schemas[$perPerson], $perPerson . ' belongs to a person');
		}
		self::assertContains('hoursMonday', $schemas['WorkingPattern']);

		foreach (array_keys($schemas) as $name) {
			self::assertDoesNotMatchRegularExpression('/holiday|feestdag|freeze|bevries|workingcalendar|werkkalender/i', $name, $name . ' is an organisation calendar');
			if (preg_match('/calendar/i', $name) === 1) {
				self::assertContains('employeeId', $schemas[$name], $name . ' is a calendar of one person, not of the organisation');
			}
		}

		foreach ($schemas as $name => $properties) {
			foreach ($properties as $property) {
				self::assertDoesNotMatchRegularExpression('/week.?number|weeknum|first.?week|isoweek|freeze|bevries/i', $property, $name . '.' . $property . ' is a week-numbering or freeze setting');
			}
		}
	}//end testTheSplitHoldsInTheRegister()
}//end class
