<?php

/**
 * Who an announcement reaches (self-service-announcements-and-digest D1).
 *
 * An announcement reaches an employee while it is published and inside its
 * period, when the employee has not left, is in the announcement's
 * administration, and the audience is everyone or a department (or a unit
 * under it) the employee is placed in.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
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

namespace OCA\Humaniq\Service;

/**
 * The audience rules of an announcement.
 *
 * @spec openspec/specs/announcements-and-digest/spec.md#REQ-AND-001
 */
class AnnouncementAudience {

	/**
	 * The status of a published announcement.
	 */
	public const PUBLISHED = 'gepubliceerd';

	/**
	 * Constructor.
	 *
	 * @param HoursRegisterGateway $gateway    Reads the units.
	 * @param UnitMembership       $membership Unit trees.
	 */
	public function __construct(
		private readonly HoursRegisterGateway $gateway,
		private readonly UnitMembership $membership,
	) {
	}//end __construct()

	/**
	 * Whether an announcement reaches an employee: published and in period on
	 * the day (skipped when the day is empty), in the employee's
	 * administration, and to everyone or to a department they are in.
	 *
	 * @param array<string, mixed> $announcement The announcement.
	 * @param AnnouncementReader   $reader       The employee, the units of their live assignments and the day ('' for audience only).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/announcements-and-digest/spec.md#REQ-AND-001
	 */
	public function reaches(array $announcement, AnnouncementReader $reader): bool {
		if ($reader->today !== '' && $this->inPeriod(announcement: $announcement, today: $reader->today) === false) {
			return false;
		}

		if (self::hasLeft(reader: $reader) === true || self::inAdministration(announcement: $announcement, employee: $reader->employee) === false) {
			return false;
		}

		return $this->inAudience(announcement: $announcement, reader: $reader);
	}//end reaches()

	/**
	 * Whether the reader is in the announcement's audience: everyone, or a
	 * department (or a unit under it) the reader is placed in.
	 *
	 * @param array<string, mixed> $announcement The announcement.
	 * @param AnnouncementReader   $reader       The units of the reader's live assignments.
	 *
	 * @return bool
	 */
	private function inAudience(array $announcement, AnnouncementReader $reader): bool {
		if (($announcement['audience'] ?? 'administration') !== 'orgUnits') {
			return true;
		}

		return array_intersect($reader->units, $this->audienceUnits(announcement: $announcement)) !== [];
	}//end inAudience()

	/**
	 * Whether the employee left before the day (or before today when the
	 * day is empty).
	 *
	 * @param AnnouncementReader $reader The employee and the day.
	 *
	 * @return bool
	 */
	private static function hasLeft(AnnouncementReader $reader): bool {
		$ended = trim((string)($reader->employee['endDate'] ?? ''));

		return $ended !== '' && $ended < ($reader->today !== '' ? $reader->today : gmdate('Y-m-d'));
	}//end hasLeft()

	/**
	 * Whether the employee is in the announcement's administration; an
	 * announcement without one is for every administration.
	 *
	 * @param array<string, mixed> $announcement The announcement.
	 * @param array<string, mixed> $employee     The employee.
	 *
	 * @return bool
	 */
	private static function inAdministration(array $announcement, array $employee): bool {
		$administration = trim((string)($announcement['administrationId'] ?? ''));

		return $administration === '' || $administration === trim((string)($employee['administrationId'] ?? ''));
	}//end inAdministration()

	/**
	 * Whether an announcement is published and shown on a day.
	 *
	 * @param array<string, mixed> $announcement The announcement.
	 * @param string               $today        The day.
	 *
	 * @return bool
	 */
	private function inPeriod(array $announcement, string $today): bool {
		if (($announcement['status'] ?? '') !== self::PUBLISHED) {
			return false;
		}

		$from = trim((string)($announcement['publishFrom'] ?? ''));
		$until = trim((string)($announcement['publishUntil'] ?? ''));

		return ($from === '' || $from <= $today) && ($until === '' || $until >= $today);
	}//end inPeriod()

	/**
	 * The chosen departments and every unit under them.
	 *
	 * @param array<string, mixed> $announcement The announcement.
	 *
	 * @return array<int, string>
	 */
	private function audienceUnits(array $announcement): array {
		$units = $this->gateway->loadAll('OrgUnit');
		$out = [];
		foreach ((array)($announcement['orgUnitIds'] ?? []) as $unitId) {
			$out = array_merge($out, $this->membership->subtree((string)$unitId, $units));
		}

		return array_values(array_unique($out));
	}//end audienceUnits()
}//end class
