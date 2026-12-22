<?php

/**
 * Declaration test for the optional client reference on a timesheet.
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
 * @spec openspec/specs/portal-schemas/spec.md#requirement-timesheet-carries-an-optional-clientref-uuid-domain-reference-req-psch-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The Timesheet schema's clientRef is a nullable uuid, never required.
 */
class TimesheetClientRefDeclarationTest extends TestCase {

	/**
	 * The Timesheet schema as shipped.
	 *
	 * @return array<string, mixed>
	 */
	private function timesheet(): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-timesheet.json');
		return json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['components']['schemas']['Timesheet'];
	}//end timesheet()

	/**
	 * clientRef is a nullable uuid titled Client, outside the required list, on a schema whose properties all carry a title and description.
	 *
	 * @return void
	 */
	public function testClientRefIsAdditiveAndOptional(): void {
		$schema = $this->timesheet();
		$client = $schema['properties']['clientRef'];

		self::assertSame('string', $client['type']);
		self::assertSame('uuid', $client['format']);
		self::assertTrue($client['nullable']);
		self::assertSame('Client', $client['title']);
		self::assertNotContains('clientRef', ($schema['required'] ?? []));

		foreach ($schema['properties'] as $name => $property) {
			self::assertNotSame('', trim((string) ($property['title'] ?? '')), $name . ' needs a title');
			self::assertNotSame('', trim((string) ($property['description'] ?? '')), $name . ' needs a description');
		}
	}//end testClientRefIsAdditiveAndOptional()
}//end class
