<?php

/**
 * The optional fields of a time entry request: reading, validating, telling a mark from a booking.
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
 * @spec openspec/specs/time-entry-capture/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\TimeEntryRequestExtras;
use PHPUnit\Framework\TestCase;

/**
 * TimeEntryRequestExtras names the first invalid optional field, in a fixed order.
 */
class TimeEntryRequestExtrasTest extends TestCase {

	private const UUID = '0a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';

	/**
	 * Text trims strings and numbers, and turns everything else, blanks included, into null.
	 *
	 * @return void
	 */
	public function testTextNormalisesScalars(): void {
		$extras = new TimeEntryRequestExtras();

		self::assertSame('abc', $extras->text('  abc '));
		self::assertSame('42', $extras->text(42));
		self::assertSame('1.5', $extras->text(1.5));
		self::assertNull($extras->text('   '));
		self::assertNull($extras->text(null));
		self::assertNull($extras->text(['x']));
		self::assertNull($extras->text(true));
	}//end testTextNormalisesScalars()

	/**
	 * A valid request is read into trimmed extras with absent fields as null.
	 *
	 * @return void
	 */
	public function testAValidRequestIsRead(): void {
		$read = (new TimeEntryRequestExtras())->read(
			[
				'id' => ' ' . self::UUID . ' ',
				'employeeId' => strtoupper(self::UUID),
				'sourceStatus' => 'active',
				'billable' => true,
				'projectId' => ' P-1 ',
			]
		);

		self::assertSame(self::UUID, $read['id']);
		self::assertSame(strtoupper(self::UUID), $read['employeeId'], 'the uuid pattern is case-insensitive');
		self::assertSame('active', $read['sourceStatus']);
		self::assertTrue($read['billable']);
		self::assertSame('P-1', $read['projectId']);
		self::assertNull($read['allocationKey']);
		self::assertArrayNotHasKey('reason', $read);

		$empty = (new TimeEntryRequestExtras())->read([]);
		self::assertNull($empty['billable']);
		self::assertNull($empty['id']);
	}//end testAValidRequestIsRead()

	/**
	 * Each invalid optional field names its own reason.
	 *
	 * @return void
	 */
	public function testEachInvalidFieldNamesItsReason(): void {
		$extras = new TimeEntryRequestExtras();

		self::assertSame('Het id van de boeking is een uuid.', $extras->read(['id' => 'not-a-uuid'])['reason']);
		self::assertSame('Het id van de medewerker is een uuid.', $extras->read(['employeeId' => '123'])['reason']);
		self::assertSame('De bronstatus is active of removed-in-tempo.', $extras->read(['sourceStatus' => 'gone'])['reason']);
		self::assertSame('Declarabel is waar of onwaar.', $extras->read(['billable' => 'ja'])['reason']);
		self::assertSame('Declarabel is waar of onwaar.', $extras->read(['billable' => 1])['reason']);

		$valid = $extras->read(['billable' => false, 'sourceStatus' => 'removed-in-tempo']);
		self::assertArrayNotHasKey('reason', $valid, 'false is a valid billable value');
		self::assertFalse($valid['billable']);
	}//end testEachInvalidFieldNamesItsReason()

	/**
	 * With several invalid fields the first in the fixed order wins: id, employee, status, billable.
	 *
	 * @return void
	 */
	public function testTheFirstInvalidFieldWins(): void {
		$extras = new TimeEntryRequestExtras();

		self::assertSame('Het id van de boeking is een uuid.', $extras->read(['id' => 'x', 'employeeId' => 'y', 'sourceStatus' => 'z', 'billable' => 'q'])['reason']);
		self::assertSame('Het id van de medewerker is een uuid.', $extras->read(['employeeId' => 'y', 'sourceStatus' => 'z', 'billable' => 'q'])['reason']);
		self::assertSame('De bronstatus is active of removed-in-tempo.', $extras->read(['sourceStatus' => 'z', 'billable' => 'q'])['reason']);
	}//end testTheFirstInvalidFieldWins()

	/**
	 * A mark names an entry and a status and carries no date or hours.
	 *
	 * @return void
	 */
	public function testIsMark(): void {
		$extras = new TimeEntryRequestExtras();

		self::assertTrue($extras->isMark(['id' => self::UUID, 'sourceStatus' => 'removed-in-tempo']));
		self::assertFalse($extras->isMark(['id' => self::UUID, 'sourceStatus' => 'active', 'date' => '2026-03-02']));
		self::assertFalse($extras->isMark(['id' => self::UUID, 'sourceStatus' => 'active', 'hours' => 4]));
		self::assertFalse($extras->isMark(['id' => self::UUID]));
		self::assertFalse($extras->isMark(['sourceStatus' => 'active']));
		self::assertFalse($extras->isMark(['id' => self::UUID, 'sourceStatus' => null]), 'isset() is false for null');
	}//end testIsMark()

}//end class
