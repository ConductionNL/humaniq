<?php

/**
 * The TimeEntry schema keeps the id of the record an entry was imported from.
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * A synced entry keeps sourceRef; a manual entry needs none.
 */
class TimeEntrySourceRefDeclarationTest extends TestCase {

	/**
	 * The source id is declared as an optional string.
	 *
	 * @return void
	 */
	public function testTheSourceIdIsDeclaredAsAnOptionalString(): void {
		$entry = RegisterSchemaValidator::schema('TimeEntry');

		$this->assertArrayHasKey('sourceRef', $entry['properties']);
		$this->assertSame('string', $entry['properties']['sourceRef']['type']);
		$this->assertNotContains('sourceRef', $entry['required'] ?? []);
	}

	/**
	 * A synced entry keeps its source id and a manual entry has none.
	 *
	 * @return void
	 */
	public function testAManualEntryHasNoSourceId(): void {
		$entry = RegisterSchemaValidator::schema('TimeEntry');
		$schema = ['type' => 'object', 'properties' => array_intersect_key($entry['properties'], ['sourceRef' => true])];

		$this->assertSame([], RegisterSchemaValidator::errorsAgainst($schema, ['sourceRef' => '4711']));
		$this->assertSame([], RegisterSchemaValidator::errorsAgainst($schema, ['hours' => 8]));
		$this->assertNotSame([], RegisterSchemaValidator::errorsAgainst($schema, ['sourceRef' => str_repeat('x', 256)]));
	}
}
