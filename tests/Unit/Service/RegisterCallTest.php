<?php

/**
 * Unit tests for RegisterCall: the register, endpoint, method and options of one prefill call.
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
 * @spec openspec/specs/register-prefill/spec.md#REQ-RPF-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RegisterCall;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use TypeError;

/**
 * A register call starts as a logged GET with no register, and keeps what it is given.
 *
 * @spec openspec/specs/register-prefill/spec.md#REQ-RPF-001
 */
#[CoversClass(RegisterCall::class)]
final class RegisterCallTest extends TestCase {

	/**
	 * A new call is a GET, its log is kept, and it names no register or endpoint yet.
	 *
	 * @return void
	 */
	public function testANewCallIsALoggedGetWithNoTarget(): void {
		$call = new RegisterCall();

		$this->assertSame(expected: 'GET', actual: $call->method);
		$this->assertTrue(condition: $call->persistLog);
		$this->assertSame(expected: '', actual: $call->register);
		$this->assertSame(expected: '', actual: $call->endpoint);
		$this->assertSame(expected: [], actual: $call->config);
	}//end testANewCallIsALoggedGetWithNoTarget()

	/**
	 * The register, endpoint, method, options and log choice it is given are the ones it carries.
	 *
	 * @return void
	 */
	public function testItCarriesWhatItIsGiven(): void {
		$call = new RegisterCall();

		$call->register   = 'brp';
		$call->endpoint   = '/ingeschrevenpersonen/999993653';
		$call->method     = 'POST';
		$call->config     = ['query' => ['fields' => 'naam']];
		$call->persistLog = false;

		$this->assertSame(expected: 'brp', actual: $call->register);
		$this->assertSame(expected: '/ingeschrevenpersonen/999993653', actual: $call->endpoint);
		$this->assertSame(expected: 'POST', actual: $call->method);
		$this->assertSame(expected: ['query' => ['fields' => 'naam']], actual: $call->config);
		$this->assertFalse(condition: $call->persistLog);
	}//end testItCarriesWhatItIsGiven()

	/**
	 * The log choice is a boolean, so a string is refused instead of read as true.
	 *
	 * @return void
	 */
	public function testTheLogChoiceRefusesANonBoolean(): void {
		$call = new RegisterCall();

		$this->expectException(exception: TypeError::class);
		$call->persistLog = 'no';
	}//end testTheLogChoiceRefusesANonBoolean()
}//end class
