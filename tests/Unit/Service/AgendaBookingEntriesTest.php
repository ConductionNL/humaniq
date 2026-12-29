<?php

/**
 * Unit tests for AgendaBookingEntries.
 *
 * The rows a booking or a cached busy period must have before it reaches an
 * agenda: a start and an end, a span touching the window, and a holder that
 * is the agenda's subject.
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
 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AgendaBookingEntries;
use OCA\Humaniq\Service\AgendaSubject;
use OCA\Humaniq\Service\AgendaWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Which bookings and busy periods reach an agenda.
 */
#[CoversClass(\OCA\Humaniq\Service\AgendaBookingEntries::class)]
#[UsesClass(\OCA\Humaniq\Service\AgendaSubject::class)]
#[UsesClass(\OCA\Humaniq\Service\AgendaWindow::class)]
class AgendaBookingEntriesTest extends TestCase {

	/**
	 * A booking without an end, one outside the window and one by another
	 * employee are left off; the employee's own booking in the window shows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-003
	 */
	public function testOnlyTheSubjectsBookingsInTheWindowShow(): void {
		$window  = new AgendaWindow(new AgendaSubject('employee', 'emp-1'), '2026-06-01', '2026-06-07');
		$sources = [
			'bookings' => [
				['id' => 'no-end', 'employeeId' => 'emp-1', 'start' => '2026-06-02T09:00:00'],
				['id' => 'blank-end', 'employeeId' => 'emp-1', 'start' => '2026-06-02T09:00:00', 'end' => '  '],
				['id' => 'after', 'employeeId' => 'emp-1', 'start' => '2026-06-08T09:00:00', 'end' => '2026-06-08T10:00:00'],
				['id' => 'before', 'employeeId' => 'emp-1', 'start' => '2026-05-30T09:00:00', 'end' => '2026-05-31T10:00:00'],
				['id' => 'other', 'employeeId' => 'emp-2', 'start' => '2026-06-02T09:00:00', 'end' => '2026-06-02T10:00:00'],
				['id' => 'nobody', 'resourceId' => 'car-1', 'start' => '2026-06-02T09:00:00', 'end' => '2026-06-02T10:00:00'],
				['id' => ' mine ', 'employeeId' => ' emp-1 ', 'resourceId' => 'car-1', 'start' => '2026-06-02T09:00:00', 'end' => '2026-06-02T10:00:00'],
			],
		];

		self::assertSame(
			[
				[
					'kind' => 'booking',
					'subjectType' => 'employee',
					'subjectId' => 'emp-1',
					'start' => '2026-06-02T09:00:00',
					'end' => '2026-06-02T10:00:00',
					'label' => 'Reservering',
					'sourceType' => 'ResourceBooking',
					'sourceId' => 'mine',
					'domainObjectType' => null,
					'domainObjectRef' => null,
				],
			],
			(new AgendaBookingEntries())->bookingEntries(sources: $sources, window: $window)
		);
	}//end testOnlyTheSubjectsBookingsInTheWindowShow()

	/**
	 * A resource agenda holds the bookings of that resource, whoever made them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-003
	 */
	public function testAResourceAgendaHoldsTheResourcesBookings(): void {
		$window  = new AgendaWindow(new AgendaSubject('resource', 'car-1'), '2026-06-01', '2026-06-07');
		$sources = [
			'bookings' => [
				['id' => 'b-1', 'employeeId' => 'emp-9', 'resourceId' => 'car-1', 'purpose' => ' Klantbezoek ', 'start' => '2026-06-03', 'end' => '2026-06-03', 'domainObjectType' => 'dossiq:case', 'domainObjectRef' => 'case-1'],
				['id' => 'b-2', 'employeeId' => 'emp-9', 'resourceId' => 'car-2', 'start' => '2026-06-03', 'end' => '2026-06-03'],
			],
		];

		$entries = (new AgendaBookingEntries())->bookingEntries(sources: $sources, window: $window);

		self::assertCount(1, $entries);
		self::assertSame('resource', $entries[0]['subjectType']);
		self::assertSame('car-1', $entries[0]['subjectId']);
		self::assertSame('Klantbezoek', $entries[0]['label']);
		self::assertSame('case-1', $entries[0]['domainObjectRef']);
	}//end testAResourceAgendaHoldsTheResourcesBookings()

	/**
	 * Busy periods of another employee, a subscription without a period list,
	 * a period that is not a row and one outside the window are skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-005
	 */
	public function testBusyEntriesKeepOnlyTheEmployeesPeriodsInTheWindow(): void {
		$window  = new AgendaWindow(new AgendaSubject('orgUnit', 'team-1', ['emp-1', 'emp-2']), '2026-06-01', '2026-06-07');
		$sources = [
			'subscriptions' => [
				['id' => 'sub-x', 'employeeId' => 'emp-3', 'busyPeriods' => [['start' => '2026-06-02T09:00:00', 'end' => '2026-06-02T10:00:00']]],
				['id' => 'sub-bad', 'employeeId' => 'emp-1', 'busyPeriods' => 'not a list'],
				[
					'id' => ' sub-1 ',
					'employeeId' => 'emp-2',
					'busyPeriods' => [
						'garbage',
						['start' => '2026-06-09T09:00:00', 'end' => '2026-06-09T10:00:00'],
						['start' => '2026-06-04T09:00:00', 'end' => '2026-06-04T10:00:00'],
					],
				],
			],
		];

		self::assertSame(
			[
				[
					'kind' => 'busy',
					'subjectType' => 'employee',
					'subjectId' => 'emp-2',
					'start' => '2026-06-04T09:00:00',
					'end' => '2026-06-04T10:00:00',
					'label' => 'Bezet',
					'sourceType' => 'CalendarSubscription',
					'sourceId' => 'sub-1',
				],
			],
			(new AgendaBookingEntries())->busyEntries(sources: $sources, window: $window)
		);
	}//end testBusyEntriesKeepOnlyTheEmployeesPeriodsInTheWindow()
}//end class
