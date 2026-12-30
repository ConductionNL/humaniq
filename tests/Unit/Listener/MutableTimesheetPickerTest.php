<?php

/**
 * Unit tests for MutableTimesheetPicker.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Listener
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

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Listener\MutableTimesheetPicker;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MutableTimesheetPicker.
 *
 * @spec openspec/specs/time-entry-capture/spec.md
 */
class MutableTimesheetPickerTest extends TestCase {

	/**
	 * A draft timesheet is picked, whatever its id key and status casing.
	 *
	 * @return void
	 */
	public function testPicksTheFirstMutableCandidate(): void {
		$candidates = [
			['id' => 'a', 'status' => 'approved'],
			['@self' => ['id' => 'b'], 'status' => ' Draft '],
		];

		$this->assertSame('b', (new MutableTimesheetPicker())->idOf($candidates, ['draft', 'rejected']));

	}//end testPicksTheFirstMutableCandidate()

	/**
	 * No candidates means the caller creates one.
	 *
	 * @return void
	 */
	public function testReturnsNullWithoutCandidates(): void {
		$this->assertNull((new MutableTimesheetPicker())->idOf([], ['draft', 'rejected']));

	}//end testReturnsNullWithoutCandidates()

	/**
	 * Only locked candidates refuse the write.
	 *
	 * @return void
	 */
	public function testRefusesWhenEveryCandidateIsLocked(): void {
		$this->expectException(HoursWriteRefusedException::class);

		(new MutableTimesheetPicker())->idOf([['id' => 'a', 'status' => 'submitted']], ['draft', 'rejected']);

	}//end testRefusesWhenEveryCandidateIsLocked()

}//end class
