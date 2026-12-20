<?php

/**
 * An agency employee on the roster is an ordinary roster assignment.
 *
 * Reads the RosterAssignment declaration and every PHP file that handles a
 * RosterAssignment. The assignment carries no contract-type field, the same
 * payload validates whatever contract the employee has, and no roster code
 * branches on an agency (uitzend) contract.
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

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Tests for agency employees on the roster.
 */
class AgencyRosterTest extends TestCase {

	/**
	 * Uitzend-flexpool "An agency employee appears on the roster": a RosterAssignment names the employee and
	 * nothing about their contract, validates the same for any employee, and no PHP code that handles a
	 * RosterAssignment mentions an agency or uitzend contract.
	 *
	 * @spec openspec/specs/uitzend-flexpool/spec.md
	 *
	 * @return void
	 */
	public function testAnAgencyEmployeeIsAnOrdinaryRosterAssignment(): void {
		$schema = RegisterSchemaValidator::schema('RosterAssignment');
		self::assertSame(['rosterId', 'employeeId', 'shiftId', 'date'], $schema['required']);
		foreach (array_keys($schema['properties']) as $property) {
			self::assertDoesNotMatchRegularExpression('/contract|agency|uitzend|employmentType/i', $property);
		}

		$assignment = [
			'rosterId'   => '5b1d3f4e-0000-4000-8000-000000000001',
			'shiftId'    => '5b1d3f4e-0000-4000-8000-000000000002',
			'date'       => '2026-09-14',
		];
		foreach (['5b1d3f4e-0000-4000-8000-0000000000a1', '5b1d3f4e-0000-4000-8000-0000000000b2'] as $employee) {
			self::assertSame([], RegisterSchemaValidator::errors('RosterAssignment', array_merge($assignment, ['employeeId' => $employee])));
		}

		$lib = dirname(__DIR__, 3) . '/lib';
		$handlers = 0;
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib)) as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}
			$source = (string) file_get_contents($file->getPathname());
			if (str_contains($source, 'RosterAssignment') === false) {
				continue;
			}
			$handlers++;
			self::assertDoesNotMatchRegularExpression("/'agency'|\buitzend/i", $source, $file->getFilename() . ' treats agency staff differently');
		}
		self::assertGreaterThan(0, $handlers);
	}//end testAnAgencyEmployeeIsAnOrdinaryRosterAssignment()
}//end class
