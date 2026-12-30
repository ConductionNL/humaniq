<?php

/**
 * RegisterPrefillUnavailableException unit tests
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
 * @spec openspec/specs/register-prefill/spec.md#REQ-RPF-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RegisterPrefillUnavailableException;
use PHPUnit\Framework\TestCase;

/**
 * The exception carries the user's message and a machine reason, `error` by default.
 *
 * @covers \OCA\Humaniq\Service\RegisterPrefillUnavailableException
 */
class RegisterPrefillUnavailableExceptionTest extends TestCase {

	/**
	 * Without a reason the machine reason is `error`.
	 *
	 * @return void
	 */
	public function testTheReasonDefaultsToError(): void {
		$exception = new RegisterPrefillUnavailableException('The register did not answer.');

		$this->assertSame('The register did not answer.', $exception->getMessage());
		$this->assertSame('error', $exception->getReason());
		$this->assertInstanceOf(\RuntimeException::class, $exception);
	}//end testTheReasonDefaultsToError()

	/**
	 * A given reason is read back, and the message stays the user's text.
	 *
	 * @return void
	 */
	public function testAGivenReasonIsReadBack(): void {
		$exception = new RegisterPrefillUnavailableException('No record for this number.', 'not-found');

		$this->assertSame('not-found', $exception->getReason());
		$this->assertSame('No record for this number.', $exception->getMessage());
		$this->assertSame(0, $exception->getCode());
	}//end testAGivenReasonIsReadBack()
}//end class
