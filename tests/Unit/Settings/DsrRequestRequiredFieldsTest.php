<?php

/**
 * Declaration test for the DsrRequest lifecycle fields (avg-dsr).
 *
 * A request with the employee, the right and the received date validates and
 * starts as `ontvangen`; leaving a required field out, or naming a right the
 * schema does not know, does not validate.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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
 * @spec openspec/specs/avg-dsr/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

class DsrRequestRequiredFieldsTest extends TestCase {

	private const EMPLOYEE = '6b7f2c1e-3d4a-4b5c-8d9e-0f1a2b3c4d5e';

	/**
	 * A request with its required fields validates and defaults to ontvangen.
	 *
	 * @return void
	 */
	public function testARequestWithTheRequiredFieldsValidatesAndStartsAsReceived(): void {
		$request = ['employeeId' => self::EMPLOYEE, 'right' => 'inzage', 'receivedDate' => '2026-07-16', 'deadlineDate' => '2026-08-16'];

		self::assertSame([], RegisterSchemaValidator::errors('DsrRequest', $request));
		unset($request['deadlineDate']);
		self::assertSame([], RegisterSchemaValidator::errors('DsrRequest', $request), 'the deadline is set by DsrDeadlineListener, after validation');
		self::assertSame('ontvangen', RegisterSchemaValidator::schema('DsrRequest')['properties']['status']['default']);
	}//end testARequestWithTheRequiredFieldsValidatesAndStartsAsReceived()

	/**
	 * Leaving a required field out, or an unknown right, is refused.
	 *
	 * @return void
	 */
	public function testALeftOutRequiredFieldOrAnUnknownRightDoesNotValidate(): void {
		$request = ['employeeId' => self::EMPLOYEE, 'right' => 'inzage', 'receivedDate' => '2026-07-16', 'deadlineDate' => '2026-08-16'];

		foreach (['employeeId', 'right', 'receivedDate'] as $required) {
			$without = $request;
			unset($without[$required]);
			self::assertNotSame([], RegisterSchemaValidator::errors('DsrRequest', $without), $required . ' is required');
		}
		self::assertNotSame([], RegisterSchemaValidator::errors('DsrRequest', array_merge($request, ['right' => 'bezwaar'])));
	}//end testALeftOutRequiredFieldOrAnUnknownRightDoesNotValidate()

}//end class
