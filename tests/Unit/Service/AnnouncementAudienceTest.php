<?php

/**
 * Who an announcement reaches: published and in period, the employee not
 * gone, in the administration, and everyone or a department they are under.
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
 * @spec openspec/specs/announcements-and-digest/spec.md#REQ-AND-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AnnouncementAudience;
use OCA\Humaniq\Service\AnnouncementReader;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\UnitMembership;
use PHPUnit\Framework\TestCase;

class AnnouncementAudienceTest extends TestCase {

	private AnnouncementAudience $audience;

	protected function setUp(): void {
		parent::setUp();
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('loadAll')->willReturn([
			['id' => 'dept', 'parentUnitId' => ''],
			['id' => 'team', 'parentUnitId' => 'dept'],
			['id' => 'other', 'parentUnitId' => ''],
		]);
		$this->audience = new AnnouncementAudience(gateway: $gateway, membership: new UnitMembership());
	}

	/**
	 * A reader on a day, in the given units.
	 *
	 * @param array<int, string>   $units    The units of their live assignments.
	 * @param array<string, mixed> $employee The employee.
	 * @param string               $today    The day.
	 *
	 * @return AnnouncementReader
	 */
	private static function reader(array $units=[], array $employee=['administrationId' => 'adm'], string $today='2026-12-30'): AnnouncementReader {
		$reader = new AnnouncementReader();
		$reader->employee = $employee;
		$reader->units = $units;
		$reader->today = $today;
		return $reader;
	}

	/**
	 * A published announcement for administration `adm`, with overrides.
	 *
	 * @param array<string, mixed> $fields Overrides.
	 *
	 * @return array<string, mixed>
	 */
	private static function announcement(array $fields=[]): array {
		return $fields + ['status' => AnnouncementAudience::PUBLISHED, 'administrationId' => 'adm', 'audience' => 'administration'];
	}

	public function testAPublishedAnnouncementReachesTheWholeAdministration(): void {
		$this->assertTrue($this->audience->reaches(announcement: self::announcement(), reader: self::reader()));
		$this->assertTrue($this->audience->reaches(announcement: self::announcement(['administrationId' => '']), reader: self::reader()));
		$this->assertFalse($this->audience->reaches(announcement: self::announcement(['administrationId' => 'elsewhere']), reader: self::reader()));
	}

	public function testOnlyAPublishedAnnouncementInItsPeriodReaches(): void {
		$this->assertFalse($this->audience->reaches(announcement: self::announcement(['status' => 'concept']), reader: self::reader()));
		$this->assertFalse($this->audience->reaches(announcement: self::announcement(['publishFrom' => '2026-12-31']), reader: self::reader()));
		$this->assertFalse($this->audience->reaches(announcement: self::announcement(['publishUntil' => '2026-12-29']), reader: self::reader()));
		$this->assertTrue($this->audience->reaches(announcement: self::announcement(['publishFrom' => '2026-12-30', 'publishUntil' => '2026-12-30']), reader: self::reader()));
		$this->assertTrue($this->audience->reaches(announcement: self::announcement(['status' => 'concept']), reader: self::reader(today: '')));
	}

	public function testAnEmployeeWhoLeftIsNotReached(): void {
		$gone = ['administrationId' => 'adm', 'endDate' => '2026-12-29'];

		$this->assertFalse($this->audience->reaches(announcement: self::announcement(), reader: self::reader(employee: $gone)));
		$this->assertTrue($this->audience->reaches(announcement: self::announcement(), reader: self::reader(employee: ['administrationId' => 'adm', 'endDate' => '2026-12-30'])));
	}

	public function testADepartmentReachesItsTeamsAndNoOneElse(): void {
		$toDept = self::announcement(['audience' => 'orgUnits', 'orgUnitIds' => ['dept']]);

		$this->assertTrue($this->audience->reaches(announcement: $toDept, reader: self::reader(units: ['dept'])));
		$this->assertTrue($this->audience->reaches(announcement: $toDept, reader: self::reader(units: ['team'])));
		$this->assertFalse($this->audience->reaches(announcement: $toDept, reader: self::reader(units: ['other'])));
		$this->assertFalse($this->audience->reaches(announcement: $toDept, reader: self::reader()));
	}
}
