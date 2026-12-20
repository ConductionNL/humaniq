<?php

/**
 * The Employee schema records which public-sector regime applies.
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
 * @spec openspec/specs/aor-ambtenarenrecht/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * Genormaliseerd and ambtenarenwet are two distinct stored values, null is
 * the private-sector default, and nothing else is accepted.
 *
 * @spec openspec/specs/aor-ambtenarenrecht/spec.md#REQ-AOR-001
 */
class PublicSectorRegimeSchemaTest extends TestCase {

	/**
	 * An ordinary employee record with a given regime.
	 *
	 * @param mixed $regime The publicSectorRegime value.
	 *
	 * @return array<string, mixed>
	 */
	private function employee(mixed $regime): array {
		return ['lastName' => 'Bakker', 'startDate' => '2024-01-01', 'publicSectorRegime' => $regime];

	}//end employee()

	/**
	 * Both regimes validate as their own value and the default is null.
	 *
	 * @spec openspec/specs/aor-ambtenarenrecht/spec.md#REQ-AOR-001
	 *
	 * @return void
	 */
	public function testBothRegimesAreDistinctStoredValues(): void {
		$property = RegisterSchemaValidator::schema('Employee')['properties']['publicSectorRegime'];

		$this->assertSame(['genormaliseerd', 'ambtenarenwet'], $property['enum']);
		$this->assertNull($property['default']);
		$this->assertSame([], RegisterSchemaValidator::errors('Employee', $this->employee('genormaliseerd')));
		$this->assertSame([], RegisterSchemaValidator::errors('Employee', $this->employee('ambtenarenwet')));
		$this->assertSame([], RegisterSchemaValidator::errors('Employee', $this->employee(null)));
		$this->assertNotSame([], RegisterSchemaValidator::errors('Employee', $this->employee('politie')));

	}//end testBothRegimesAreDistinctStoredValues()
}//end class
