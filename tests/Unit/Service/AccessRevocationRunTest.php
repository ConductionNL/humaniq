<?php

/**
 * Unit tests for AccessRevocationRun: the offboarding, case, actor and time of one access revocation.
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
 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AccessRevocationRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * AccessRevocationRun starts empty and keeps what it is given.
 *
 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-003
 */
#[CoversClass(AccessRevocationRun::class)]
final class AccessRevocationRunTest extends TestCase {

	/**
	 * A new run names no offboarding, case, actor or time.
	 *
	 * @return void
	 */
	public function testANewOneIsEmpty(): void {
		$run = new AccessRevocationRun();

		$this->assertSame(expected: '', actual: $run->offboardingId);
		$this->assertSame(expected: [], actual: $run->case);
		$this->assertSame(expected: '', actual: $run->actorUid);
		$this->assertSame(expected: '', actual: $run->now);
	}//end testANewOneIsEmpty()

	/**
	 * The offboarding, case, actor and time are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesWhatItIsGiven(): void {
		$run = new AccessRevocationRun();

		$run->offboardingId = 'offb-3';
		$run->case          = ['id' => 'offb-3', 'employee' => 'emp-8'];
		$run->actorUid      = 'hr-admin';
		$run->now           = '2026-12-30T06:45:00+00:00';

		$this->assertSame(expected: 'offb-3', actual: $run->offboardingId);
		$this->assertSame(expected: ['id' => 'offb-3', 'employee' => 'emp-8'], actual: $run->case);
		$this->assertSame(expected: 'hr-admin', actual: $run->actorUid);
		$this->assertSame(expected: '2026-12-30T06:45:00+00:00', actual: $run->now);
	}//end testItCarriesWhatItIsGiven()
}//end class
