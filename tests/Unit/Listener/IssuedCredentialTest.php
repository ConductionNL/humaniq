<?php

/**
 * Unit tests for IssuedCredential: the id, data and register of one credential an LMS issued.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/training-and-lms-sync/spec.md#REQ-TRN-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\IssuedCredential;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * IssuedCredential starts empty and keeps what it is given.
 *
 * @spec openspec/specs/training-and-lms-sync/spec.md#REQ-TRN-003
 */
#[CoversClass(IssuedCredential::class)]
final class IssuedCredentialTest extends TestCase {

	/**
	 * A new credential has no id, no data and no register.
	 *
	 * @return void
	 */
	public function testANewOneIsEmpty(): void {
		$run = new IssuedCredential();

		$this->assertSame(expected: '', actual: $run->id);
		$this->assertSame(expected: [], actual: $run->data);
		$this->assertSame(expected: '', actual: $run->register);
	}//end testANewOneIsEmpty()

	/**
	 * The id, data and register are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesWhatItIsGiven(): void {
		$run = new IssuedCredential();

		$run->id       = 'cred-12';
		$run->data     = ['course' => 'First aid', 'issuedOn' => '2026-12-01'];
		$run->register = 'hrmq';

		$this->assertSame(expected: 'cred-12', actual: $run->id);
		$this->assertSame(expected: ['course' => 'First aid', 'issuedOn' => '2026-12-01'], actual: $run->data);
		$this->assertSame(expected: 'hrmq', actual: $run->register);
	}//end testItCarriesWhatItIsGiven()
}//end class
