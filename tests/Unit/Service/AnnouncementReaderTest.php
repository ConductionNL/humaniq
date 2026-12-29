<?php

/**
 * AnnouncementReader unit tests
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AnnouncementReader;
use PHPUnit\Framework\TestCase;

/**
 * An announcement reader starts blank and each one keeps its own values.
 *
 * @covers \OCA\Humaniq\Service\AnnouncementReader
 */
class AnnouncementReaderTest extends TestCase {

	/**
	 * A new reader has no employee, no units and no date.
	 *
	 * @return void
	 */
	public function testANewReaderIsBlank(): void {
		$reader = new AnnouncementReader();

		$this->assertSame([], $reader->employee);
		$this->assertSame('', $reader->employeeId);
		$this->assertSame([], $reader->units);
		$this->assertSame('', $reader->today);
	}//end testANewReaderIsBlank()

	/**
	 * What is set on a reader is read back, and two readers do not share state.
	 *
	 * @return void
	 */
	public function testEachReaderKeepsItsOwnValues(): void {
		$reader             = new AnnouncementReader();
		$reader->employee   = ['id' => 'emp-1', 'name' => 'Fatima'];
		$reader->employeeId = 'emp-1';
		$reader->units      = ['unit-a', 'unit-b'];
		$reader->today      = '2026-12-29';

		$other = new AnnouncementReader();

		$this->assertSame(['id' => 'emp-1', 'name' => 'Fatima'], $reader->employee);
		$this->assertSame('emp-1', $reader->employeeId);
		$this->assertSame(['unit-a', 'unit-b'], $reader->units);
		$this->assertSame('2026-12-29', $reader->today);
		$this->assertSame([], $other->units);
		$this->assertSame('', $other->employeeId);
	}//end testEachReaderKeepsItsOwnValues()
}//end class
