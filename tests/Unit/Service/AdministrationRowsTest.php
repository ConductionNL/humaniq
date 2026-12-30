<?php

/**
 * Unit tests for AdministrationRows, the page-scoping of denormalised rows to one administration.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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
 * @spec openspec/specs/multi-administratie/spec.md#REQ-MULTI-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AdministrationRows;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AdministrationRows.
 */
class AdministrationRowsTest extends TestCase {

	/**
	 * Only rows whose administrationId is exactly the id stay, in their order; blank, missing and other ids drop out.
	 *
	 * @return void
	 */
	public function testOnlyTheAdministrationsOwnRowsStay(): void {
		$rows = [
			['id' => 1, 'administrationId' => 'ADM-001'],
			['id' => 2, 'administrationId' => 'ADM-002'],
			['id' => 3],
			['id' => 4, 'administrationId' => null],
			['id' => 5, 'administrationId' => 'ADM-001 '],
			['id' => 6, 'administrationId' => 'ADM-001'],
		];

		self::assertSame([1, 6], array_column((new AdministrationRows())->scopedTo($rows, 'ADM-001'), 'id'));
		self::assertSame([3, 4], array_column((new AdministrationRows())->scopedTo($rows, ''), 'id'));
		self::assertSame([], (new AdministrationRows())->scopedTo([], 'ADM-001'));
		self::assertSame([], (new AdministrationRows())->scopedTo([['administrationId' => '1e1']], '10'), 'numeric-looking ids are compared as text');
	}//end testOnlyTheAdministrationsOwnRowsStay()
}//end class
