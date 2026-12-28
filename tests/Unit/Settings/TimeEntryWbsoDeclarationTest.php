<?php

/**
 * The TimeEntry schema declares the WBSO tag of an hour.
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
 * @spec openspec/specs/time-entry-capture/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The WBSO tag is a boolean that is false unless someone sets it.
 *
 * @spec openspec/specs/time-entry-capture/spec.md
 */
class TimeEntryWbsoDeclarationTest extends TestCase {

	/**
	 * Read the TimeEntry properties from the timesheet fragment.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function properties(): array {
		$path = dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-timesheet.json';
		$data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $data['components']['schemas']['TimeEntry']['properties'];
	}

	public function testWbsoIsABooleanThatDefaultsToFalse(): void {
		$wbso = $this->properties()['wbso'] ?? null;

		$this->assertIsArray($wbso, 'TimeEntry declares a wbso property');
		$this->assertSame('boolean', $wbso['type']);
		$this->assertFalse($wbso['default']);
	}

	public function testWbsoIsNotRequiredSoAnEntryWithoutItStillSaves(): void {
		$path = dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-timesheet.json';
		$data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		$required = $data['components']['schemas']['TimeEntry']['required'] ?? [];

		$this->assertNotContains('wbso', $required);
	}
}
