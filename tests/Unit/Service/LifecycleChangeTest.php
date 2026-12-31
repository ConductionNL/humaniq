<?php

/**
 * Unit tests for LifecycleChange: the old and new state of one record whose change may be an HR lifecycle moment.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/hr-lifecycle-events/spec.md#REQ-HLE-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\LifecycleChange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A lifecycle change starts as a creation (no old state) and keeps the states and ids it is given.
 *
 * @spec openspec/specs/hr-lifecycle-events/spec.md#REQ-HLE-001
 */
#[CoversClass(LifecycleChange::class)]
final class LifecycleChangeTest extends TestCase {

	/**
	 * A new change has no old state, so it reads as a record that was just created.
	 *
	 * @return void
	 */
	public function testANewChangeHasNoOldState(): void {
		$change = new LifecycleChange();

		$this->assertNull(actual: $change->old);
		$this->assertSame(expected: [], actual: $change->new);
		$this->assertSame(expected: '', actual: $change->today);
		$this->assertSame(expected: '', actual: $change->employeeId);
		$this->assertSame(expected: '', actual: $change->subjectId);
	}//end testANewChangeHasNoOldState()

	/**
	 * The old and new state, the day and both ids are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesBothStatesAndTheIds(): void {
		$change = new LifecycleChange();

		$change->old        = ['status' => 'probation'];
		$change->new        = ['status' => 'active'];
		$change->today      = '2026-12-30';
		$change->employeeId = 'emp-42';
		$change->subjectId  = 'contract-7';

		$this->assertSame(expected: ['status' => 'probation'], actual: $change->old);
		$this->assertSame(expected: ['status' => 'active'], actual: $change->new);
		$this->assertSame(expected: '2026-12-30', actual: $change->today);
		$this->assertSame(expected: 'emp-42', actual: $change->employeeId);
		$this->assertSame(expected: 'contract-7', actual: $change->subjectId);
	}//end testItCarriesBothStatesAndTheIds()

	/**
	 * The old state can be cleared again, for a change that turns out to be a creation.
	 *
	 * @return void
	 */
	public function testTheOldStateCanBeClearedAgain(): void {
		$change      = new LifecycleChange();
		$change->old = ['status' => 'active'];
		$change->old = null;

		$this->assertNull(actual: $change->old);
	}//end testTheOldStateCanBeClearedAgain()
}//end class
