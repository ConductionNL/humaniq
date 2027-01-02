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
	 * @param string                                $uid      The administrator's user id.
	 * @param array{principal: string, uri: string} $calendar The calendar owner's principal, e.g. `principals/users/hr`, and the calendar's URI on it.
	 *
	 * @return array{principal: string, uri: string, options: array<int, array{principal: string, uri: string, name: string}>}
	 *
	 * @throws InvalidArgumentException When only one value is given or the calendar cannot be written to.
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
	 */
	public function save(string $uid, array $calendar): array {
		$principal = trim($calendar['principal']);
		$uri       = trim($calendar['uri']);
		if ($principal !== '' || $uri !== '') {
			$this->assertWritable(principal: $principal, uri: $uri);
		}

		$this->appConfig->setAppValueString(self::KEY_PRINCIPAL, $principal);
		$this->appConfig->setAppValueString(self::KEY_URI, $uri);

		return $this->read(uid: $uid);
	}//end save()

	/**
	 * Refuse a choice that is half given or names a calendar leave cannot be written to.
	 *
	 * @param string $principal The principal.
	 * @param string $uri       The calendar URI.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the choice cannot be saved.
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
	 */
	private function assertWritable(string $principal, string $uri): void {
		if ($principal === '' || $uri === '') {
			throw new InvalidArgumentException('Choose a calendar, or clear both values to turn the leave calendar off.');
		}

		if ($this->writable(principal: $principal, uris: [$uri]) === []) {
			throw new InvalidArgumentException('Leave cannot be written to this calendar. Choose a calendar you can edit.');
		}
	}//end assertWritable()

	/**
	 * The calendars under a principal that leave events can be written to.
	 *
	 * @param string             $principal The principal.
	 * @param array<int, string> $uris      Only these URIs, or every calendar when empty.
	 *
	 * @return array<int, array{principal: string, uri: string, name: string}>
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
	 */
	private function writable(string $principal, array $uris): array {
		try {
			$found = $this->calendars->getCalendarsForPrincipal($principal, $uris);
		} catch (Throwable $e) {
			return [];
		}

		$options = [];
		foreach ($found as $calendar) {
			if (self::accepts(calendar: $calendar, uris: $uris) === true) {
				$options[] = ['principal' => $principal, 'uri' => $calendar->getUri(), 'name' => self::name(calendar: $calendar)];
			}
		}

		return $options;
	}//end writable()

	/**
	 * Whether leave can be written to the calendar and it is one of the asked URIs.
	 *
	 * @param ICalendar          $calendar The calendar.
	 * @param array<int, string> $uris     The asked URIs, or empty for any.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
	 */
	private static function accepts(ICalendar $calendar, array $uris): bool {
		if (($calendar instanceof ICreateFromString) === false) {
			return false;
		}

		return $uris === [] || in_array($calendar->getUri(), $uris, true);
	}//end accepts()

	/**
	 * The calendar's display name, or its URI when it has none.
	 *
	 * @param ICalendar $calendar The calendar.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
	 */
	private static function name(ICalendar $calendar): string {
		$name = $calendar->getDisplayName();
		if ($name === null || $name === '') {
			return $calendar->getUri();
		}

		return $name;
	}//end name()
}//end class
