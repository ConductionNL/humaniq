<?php

/**
 * MigrationEntryIdentity unit tests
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\MigrationEntryIdentity;
use PHPUnit\Framework\TestCase;

/**
 * A timesheet's migration entry gets the same RFC 4122 version-5 uuid on every run.
 *
 * @covers \OCA\Humaniq\Service\MigrationEntryIdentity
 */
class MigrationEntryIdentityTest extends TestCase {

	/**
	 * The uuid is the standard UUIDv5 of the timesheet's name in the fixed namespace.
	 *
	 * The expected values come from Python's `uuid.uuid5`, an independent implementation.
	 *
	 * @return void
	 */
	public function testTheUuidIsTheStandardVersion5Uuid(): void {
		$identity = new MigrationEntryIdentity();

		$this->assertSame('8bcfcebe-1756-529b-b057-5bf26ed89a67', $identity->uuidFor('ts-1'));
		$this->assertSame('8d255ccc-b9c5-5ed6-9927-f5c2ab7ce5ee', $identity->uuidFor('ts-2'));
	}//end testTheUuidIsTheStandardVersion5Uuid()

	/**
	 * The same timesheet always gets the same uuid, also with surrounding whitespace.
	 *
	 * @return void
	 */
	public function testTheUuidIsStableAndTrimsTheTimesheetId(): void {
		$identity = new MigrationEntryIdentity();

		$this->assertSame($identity->uuidFor('ts-1'), (new MigrationEntryIdentity())->uuidFor('ts-1'));
		$this->assertSame($identity->uuidFor('ts-1'), $identity->uuidFor('  ts-1 '));
		$this->assertNotSame($identity->uuidFor('ts-1'), $identity->uuidFor('ts-2'));
	}//end testTheUuidIsStableAndTrimsTheTimesheetId()

	/**
	 * The uuid carries version 5 and the RFC 4122 variant.
	 *
	 * @return void
	 */
	public function testTheUuidHasVersion5AndTheRfcVariant(): void {
		$this->assertMatchesRegularExpression(
			'/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
			(new MigrationEntryIdentity())->uuidFor('any-timesheet')
		);
		$this->assertSame('migration', MigrationEntryIdentity::ORIGIN);
	}//end testTheUuidHasVersion5AndTheRfcVariant()
}//end class
