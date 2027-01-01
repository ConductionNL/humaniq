<?php

/**
 * Humaniq LeaveCalendarChoice
 *
 * The leave calendar an administrator picks in the admin settings: the
 * calendars they can choose from, the one configured now, and saving a choice
 * as the app config keys `leave_calendar_principal` and `leave_calendar_uri`
 * that CalendarSettings reads for the leave sync.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use InvalidArgumentException;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Calendar\ICalendar;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;
use Throwable;

/**
 * Reads and saves the calendar approved leave is written to.
 *
 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
 */
final class LeaveCalendarChoice {

	public const KEY_PRINCIPAL = 'leave_calendar_principal';

	public const KEY_URI = 'leave_calendar_uri';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig humaniq's app config.
	 * @param IManager   $calendars Nextcloud's calendar manager.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IManager $calendars,
	) {
	}//end __construct()

	/**
	 * The configured calendar and the calendars the administrator can pick.
	 *
	 * @param string $uid The administrator's user id.
	 *
	 * @return array{principal: string, uri: string, options: array<int, array{principal: string, uri: string, name: string}>}
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
	 */
	public function read(string $uid): array {
		return [
			'principal' => $this->appConfig->getAppValueString(self::KEY_PRINCIPAL, ''),
			'uri'       => $this->appConfig->getAppValueString(self::KEY_URI, ''),
			'options'   => $this->writable(principal: 'principals/users/' . $uid, uris: []),
		];
	}//end read()

	/**
	 * Save the leave calendar. Both values empty clears the choice, which turns
	 * the sync off; otherwise the pair must name a calendar leave can be written to.
	 *
	 * @param string $uid       The administrator's user id.
	 * @param string $principal The calendar owner's principal, e.g. `principals/users/hr`.
	 * @param string $uri       The calendar's URI on that principal.
	 *
	 * @return array{principal: string, uri: string, options: array<int, array{principal: string, uri: string, name: string}>}
	 *
	 * @throws InvalidArgumentException When only one value is given or the calendar cannot be written to.
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
	 */
	public function save(string $uid, string $principal, string $uri): array {
		$principal = trim($principal);
		$uri       = trim($uri);
		if ($principal === '' && $uri === '') {
			$this->appConfig->setAppValueString(self::KEY_PRINCIPAL, '');
			$this->appConfig->setAppValueString(self::KEY_URI, '');
			return $this->read(uid: $uid);
		}

		if ($principal === '' || $uri === '') {
			throw new InvalidArgumentException('Choose a calendar, or clear both values to turn the leave calendar off.');
		}

		if ($this->writable(principal: $principal, uris: [$uri]) === []) {
			throw new InvalidArgumentException('Leave cannot be written to this calendar. Choose a calendar you can edit.');
		}

		$this->appConfig->setAppValueString(self::KEY_PRINCIPAL, $principal);
		$this->appConfig->setAppValueString(self::KEY_URI, $uri);

		return $this->read(uid: $uid);
	}//end save()

	/**
	 * The calendars under a principal that leave events can be written to.
	 *
	 * @param string             $principal The principal.
	 * @param array<int, string> $uris      Only these URIs, or every calendar when empty.
	 *
	 * @return array<int, array{principal: string, uri: string, name: string}>
	 */
	private function writable(string $principal, array $uris): array {
		try {
			$found = $this->calendars->getCalendarsForPrincipal($principal, $uris);
		} catch (Throwable $e) {
			return [];
		}

		$options = [];
		foreach ($found as $calendar) {
			if (($calendar instanceof ICreateFromString) === false) {
				continue;
			}

			if ($uris !== [] && in_array($calendar->getUri(), $uris, true) === false) {
				continue;
			}

			$options[] = [
				'principal' => $principal,
				'uri'       => $calendar->getUri(),
				'name'      => self::name(calendar: $calendar),
			];
		}

		return $options;
	}//end writable()

	/**
	 * The calendar's display name, or its URI when it has none.
	 *
	 * @param ICalendar $calendar The calendar.
	 *
	 * @return string
	 */
	private static function name(ICalendar $calendar): string {
		$name = $calendar->getDisplayName();
		if ($name === null || $name === '') {
			return $calendar->getUri();
		}

		return $name;
	}//end name()
}//end class
