<?php

/**
 * Humaniq CloseDayDiscards
 *
 * The objects a user discarded on the close-day page, per day. Kept as one user
 * preference of the user's own, so nobody else reads or changes them.
 *
 * @category Service
 * @package  OCA\Humaniq\Service\DayTimeline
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
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\DayTimeline;

use OCA\Humaniq\AppInfo\Application;
use OCP\IConfig;

/**
 * Reads and writes the discarded close-day rows of one user.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
 */
class CloseDayDiscards {

	/**
	 * The user preference that holds the discarded objects per day.
	 */
	public const KEY = 'closeDayDiscarded';

	/**
	 * How many days are kept; older days are dropped when a row is discarded.
	 */
	public const DAYS_KEPT = 62;

	/**
	 * Constructor.
	 *
	 * @param IConfig $config Nextcloud's configuration, for the user preference.
	 */
	public function __construct(private readonly IConfig $config) {

	}//end __construct()

	/**
	 * The objects the user discarded on the day.
	 *
	 * @param string $userId The user.
	 * @param string $date   The day, as YYYY-MM-DD.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	public function forDay(string $userId, string $date): array {
		return array_values(($this->all(userId: $userId)[$date] ?? []));
	}//end forDay()

	/**
	 * Discard one object on the day for the user. Discarding it twice changes nothing.
	 *
	 * @param string $userId The user.
	 * @param string $date   The day, as YYYY-MM-DD.
	 * @param string $object The object's key.
	 *
	 * @return list<string> The objects discarded on the day afterwards.
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	public function discard(string $userId, string $date, string $object): array {
		$all = $this->all(userId: $userId);
		$day = ($all[$date] ?? []);
		if (in_array($object, $day, true) === false) {
			$day[] = $object;
		}

		$all[$date] = array_values($day);
		ksort($all);
		$all = array_slice($all, -self::DAYS_KEPT, null, true);
		$this->config->setUserValue($userId, Application::APP_ID, self::KEY, (string)json_encode($all));

		return ($all[$date] ?? []);
	}//end discard()

	/**
	 * Every kept day of the user, with its discarded objects. A damaged value reads as none.
	 *
	 * @param string $userId The user.
	 *
	 * @return array<string, list<string>>
	 */
	private function all(string $userId): array {
		$decoded = json_decode($this->config->getUserValue($userId, Application::APP_ID, self::KEY, ''), true);
		if (is_array($decoded) === false) {
			return [];
		}

		$all = [];
		foreach ($decoded as $date => $objects) {
			if (is_array($objects) === true) {
				$all[(string)$date] = array_values(array_filter($objects, 'is_string'));
			}
		}

		return $all;
	}//end all()
}//end class
