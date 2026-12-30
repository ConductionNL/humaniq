<?php

/**
 * RouteDistanceUnavailableException unit tests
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
 * @spec openspec/specs/expenses-travel-calculation/spec.md#REQ-TRV-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use LogicException;
use OCA\Humaniq\Service\RouteDistanceUnavailableException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The refusal a route distance lookup raises is a runtime exception that keeps its message, code and cause.
 *
 * @covers \OCA\Humaniq\Service\RouteDistanceUnavailableException
 */
class RouteDistanceUnavailableExceptionTest extends TestCase {

	/**
	 * A caller that catches runtime exceptions also catches this one.
	 *
	 * @return void
	 */
	public function testItIsARuntimeException(): void {
		$this->assertInstanceOf(RuntimeException::class, new RouteDistanceUnavailableException());
	}//end testItIsARuntimeException()

	/**
	 * The message, code and cause given to it are read back.
	 *
	 * @return void
	 */
	public function testItKeepsItsMessageCodeAndCause(): void {
		$cause     = new LogicException('no route');
		$exception = new RouteDistanceUnavailableException('Route distance is not available', 503, $cause);

		$this->assertSame('Route distance is not available', $exception->getMessage());
		$this->assertSame(503, $exception->getCode());
		$this->assertSame($cause, $exception->getPrevious());
	}//end testItKeepsItsMessageCodeAndCause()
}//end class
