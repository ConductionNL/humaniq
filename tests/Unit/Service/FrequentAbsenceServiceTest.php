<?php

/**
 * Unit tests for FrequentAbsenceService: a case it cannot evaluate.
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
 * @spec openspec/specs/absence-deadlines-and-signals/spec.md#REQ-ADS-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\FrequentAbsenceService;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\RecordStoreInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A case without an employee or first sick day is neither counted nor stamped.
 */
#[CoversClass(\OCA\Humaniq\Service\FrequentAbsenceService::class)]
class FrequentAbsenceServiceTest extends TestCase {

	/**
	 * Nothing is read or written for a case the count cannot place.
	 *
	 * @return void
	 */
	public function testACaseWithoutEmployeeOrFirstSickDayIsNotStamped(): void {
		$store = $this->createMock(RecordStoreInterface::class);
		$store->expects(self::never())->method('loadAll');
		$store->expects(self::never())->method('findFiltered');
		$store->expects(self::never())->method('save');
		$service = new FrequentAbsenceService($store, new InternalWriteMarker());

		self::assertNull($service->evaluate(['employeeId' => ' ', 'firstSickDay' => '2026-05-01']));
		self::assertNull($service->evaluate(['employeeId' => 'emp-1']));
		$service->stamp('case-1', ['employeeId' => 'emp-1', 'firstSickDay' => '']);
	}//end testACaseWithoutEmployeeOrFirstSickDayIsNotStamped()

}//end class
