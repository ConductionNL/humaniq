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
	 * The longest object key that is stored; a longer one is not a row key and is ignored.
	 */
	public const MAX_OBJECT_LENGTH = 255;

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
	 * @param UserDay $day The user and day.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	public function forDay(UserDay $day): array {
		return array_values(($this->all(userId: $day->uid)[$day->date] ?? []));
	}//end forDay()

	/**
	 * Discard one object on the day for the user. Discarding it twice changes nothing.
	 *
	 * @param UserDay $day    The user and day.
	 * @param string  $object The object's key.
	 *
	 * @return list<string> The objects discarded on the day afterwards.
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	public function discard(UserDay $day, string $object): array {
		$all  = $this->all(userId: $day->uid);
		$list = ($all[$day->date] ?? []);
		if ($object === '' || strlen($object) > self::MAX_OBJECT_LENGTH) {
			return array_values($list);
		}

		if (in_array($object, $list, true) === false) {
			$list[] = $object;
		}

		$all[$day->date] = array_values($list);
		ksort($all);
		$all = array_slice($all, -self::DAYS_KEPT, null, true);
		$this->config->setUserValue($day->uid, Application::APP_ID, self::KEY, (string)json_encode($all));

		// A day older than the kept window is trimmed away; the answer is still its list.
		return ($all[$day->date] ?? $list);
	}//end discard()

	/**
	 * Show one discarded object again on the day. Restoring one that is not discarded changes nothing.
	 *
	 * @param UserDay $day    The user and day.
	 * @param string  $object The object's key.
	 *
	 * @return list<string> The objects discarded on the day afterwards.
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	public function restore(UserDay $day, string $object): array {
		$all  = $this->all(userId: $day->uid);
		$list = array_values(array_diff(($all[$day->date] ?? []), [$object]));
		if (($all[$day->date] ?? []) === $list) {
			return $list;
		}

		$all[$day->date] = $list;
		$this->config->setUserValue($day->uid, Application::APP_ID, self::KEY, (string)json_encode($all));

		return $list;
	}//end restore()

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
