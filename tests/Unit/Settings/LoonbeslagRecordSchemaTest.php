<?php

/**
 * The Loonbeslag schema holds every field a garnishment order needs.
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
 * @spec openspec/specs/loonbeslag/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * A deurwaarder's order recorded as a Loonbeslag validates, starts as concept,
 * and cannot be saved without any of its legally required fields.
 *
 * @spec openspec/specs/loonbeslag/spec.md
 */
class LoonbeslagRecordSchemaTest extends TestCase {

	private const REQUIRED = ['employeeId', 'creditor', 'dossierRef', 'totalClaim', 'orderedAmount', 'beslagvrijeVoet', 'effectiveFrom'];

	/**
	 * A garnishment order with the seven order fields.
	 *
	 * @return array<string, mixed>
	 */
	private function order(): array {
		return [
			'employeeId' => '7f0c5a1e-3b2d-4c8e-9a10-2b3c4d5e6f70',
			'creditor' => 'Gerechtsdeurwaarderskantoor Jansen',
			'dossierRef' => 'GDW-2026-0412',
			'totalClaim' => 4800.00,
			'orderedAmount' => 800.00,
			'beslagvrijeVoet' => 2950.00,
			'effectiveFrom' => '2026-08-01',
		];

	}//end order()

	/**
	 * The order validates with the schema's own default status, which is concept.
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-001
	 *
	 * @return void
	 */
	public function testAnOrderValidatesAndStartsAsConcept(): void {
		$schema = RegisterSchemaValidator::schema('Loonbeslag');

		$this->assertSame('concept', $schema['properties']['status']['default']);
		foreach (self::REQUIRED as $field) {
			$this->assertContains($field, $schema['required'], $field . ' is required');
		}

		$record = array_merge($this->order(), ['status' => $schema['properties']['status']['default']]);
		$this->assertSame([], RegisterSchemaValidator::errors('Loonbeslag', $record));

	}//end testAnOrderValidatesAndStartsAsConcept()

	/**
	 * Leaving out any one of the order fields fails validation.
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-001
	 *
	 * @return void
	 */
	public function testEveryOrderFieldIsRequired(): void {
		$record = array_merge($this->order(), ['status' => 'concept']);
		foreach (self::REQUIRED as $field) {
			$without = $record;
			unset($without[$field]);
			$this->assertNotSame([], RegisterSchemaValidator::errors('Loonbeslag', $without), $field . ' may not be left out');
		}

	}//end testEveryOrderFieldIsRequired()
}//end class
