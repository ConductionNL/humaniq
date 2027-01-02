<?php

/**
 * Leave calendar choice test
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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

namespace OCA\Humaniq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Humaniq\Service\CalendarSettings;
use OCA\Humaniq\Service\LeaveCalendarChoice;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Calendar\ICalendar;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Scenario "admin picks the calendar": the administrator chooses a calendar for
 * leave and saves, and the keys the leave sync reads now name it.
 */
#[CoversClass(LeaveCalendarChoice::class)]
#[UsesClass(CalendarSettings::class)]
class LeaveCalendarChoiceTest extends TestCase {

	/**
	 * The stored app config values.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * The calendars the manager offers, by principal.
	 *
	 * @var array<string, array<int, ICalendar>>
	 */
	private array $byPrincipal = [];

	/**
	 * The administrator sees their writable calendars to pick from, and nothing is configured yet.
	 *
	 * @return void
	 */
	public function testReadListsTheWritableCalendarsOfTheAdministrator(): void {
		$this->byPrincipal['principals/users/admin'] = [
			$this->writable(uri: 'verlof', name: 'Verlof'),
			$this->readOnly(uri: 'feestdagen'),
			$this->writable(uri: 'team', name: ''),
		];

		$read = $this->choice()->read(uid: 'admin');

		self::assertSame('', $read['principal']);
		self::assertSame('', $read['uri']);
		self::assertSame(
			[
				['principal' => 'principals/users/admin', 'uri' => 'verlof', 'name' => 'Verlof'],
				['principal' => 'principals/users/admin', 'uri' => 'team', 'name' => 'team'],
			],
			$read['options']
		);
	}//end testReadListsTheWritableCalendarsOfTheAdministrator()

	/**
	 * Saving a writable calendar sets both keys, and the leave sync's settings read them.
	 *
	 * @return void
	 */
	public function testSavingACalendarSetsTheKeysTheLeaveSyncReads(): void {
		$this->byPrincipal['principals/users/hr'] = [$this->writable(uri: 'verlof', name: 'Verlof')];

		$saved = $this->choice()->save(uid: 'admin', calendar: ['principal' => ' principals/users/hr ', 'uri' => 'verlof']);

		self::assertSame(['principals/users/hr', 'verlof'], [$saved['principal'], $saved['uri']]);
		self::assertSame('principals/users/hr', $this->stored['leave_calendar_principal']);
		self::assertSame('verlof', $this->stored['leave_calendar_uri']);

		$settings = new CalendarSettings($this->appConfig());
		self::assertSame(['principals/users/hr', 'verlof'], [$settings->getLeaveCalendarPrincipal(), $settings->getLeaveCalendarUri()]);
	}//end testSavingACalendarSetsTheKeysTheLeaveSyncReads()

	/**
	 * A calendar that cannot be written to, or does not exist, is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testACalendarLeaveCannotBeWrittenToIsRefused(): void {
		$this->byPrincipal['principals/users/hr'] = [$this->readOnly(uri: 'feestdagen')];

		foreach (['feestdagen', 'bestaat-niet'] as $uri) {
			try {
				$this->choice()->save(uid: 'admin', calendar: ['principal' => 'principals/users/hr', 'uri' => $uri]);
				self::fail('A calendar leave cannot be written to must be refused: ' . $uri);
			} catch (InvalidArgumentException $e) {
				self::assertStringContainsString('cannot be written', $e->getMessage());
			}
		}

		self::assertSame([], $this->stored);
	}//end testACalendarLeaveCannotBeWrittenToIsRefused()

	/**
	 * Only one of the two values is refused; both empty clears the choice.
	 *
	 * @return void
	 */
	public function testOneValueIsRefusedAndBothEmptyClears(): void {
		$this->stored = ['leave_calendar_principal' => 'principals/users/hr', 'leave_calendar_uri' => 'verlof'];

		try {
			$this->choice()->save(uid: 'admin', calendar: ['principal' => 'principals/users/hr', 'uri' => '']);
			self::fail('A principal without a calendar must be refused');
		} catch (InvalidArgumentException $e) {
			self::assertSame('principals/users/hr', $this->stored['leave_calendar_principal']);
		}

		$cleared = $this->choice()->save(uid: 'admin', calendar: ['principal' => '', 'uri' => ' ']);

		self::assertSame(['', ''], [$cleared['principal'], $cleared['uri']]);
		self::assertSame(['leave_calendar_principal' => '', 'leave_calendar_uri' => ''], $this->stored);
	}//end testOneValueIsRefusedAndBothEmptyClears()

	/**
	 * A calendar manager that fails offers nothing to pick and refuses a save.
	 *
	 * @return void
	 */
	public function testAFailingCalendarManagerOffersNothing(): void {
		$manager = $this->createStub(IManager::class);
		$manager->method('getCalendarsForPrincipal')->willThrowException(new RuntimeException('dav down'));
		$choice = new LeaveCalendarChoice($this->appConfig(), $manager);

		self::assertSame([], $choice->read(uid: 'admin')['options']);
		$this->expectException(InvalidArgumentException::class);
		$choice->save(uid: 'admin', calendar: ['principal' => 'principals/users/hr', 'uri' => 'verlof']);
	}//end testAFailingCalendarManagerOffersNothing()

	/**
	 * The choice on an in-memory app config and calendar manager.
	 *
	 * @return LeaveCalendarChoice
	 */
	private function choice(): LeaveCalendarChoice {
		$manager = $this->createStub(IManager::class);
		$manager->method('getCalendarsForPrincipal')->willReturnCallback(
			fn (string $principal, array $uris = []): array => array_values(
				array_filter(
					$this->byPrincipal[$principal] ?? [],
					static fn (ICalendar $calendar): bool => $uris === [] || in_array($calendar->getUri(), $uris, true)
				)
			)
		);

		return new LeaveCalendarChoice($this->appConfig(), $manager);
	}//end choice()

	/**
	 * An app config that reads and writes $this->stored.
	 *
	 * @return IAppConfig
	 */
	private function appConfig(): IAppConfig {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getAppValueString')->willReturnCallback(
			fn (string $key, string $default = ''): string => $this->stored[$key] ?? $default
		);
		$config->method('setAppValueString')->willReturnCallback(
			function (string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);

		return $config;
	}//end appConfig()

	/**
	 * A calendar leave events can be written to.
	 *
	 * @param string $uri  The URI.
	 * @param string $name The display name.
	 *
	 * @return ICreateFromString
	 */
	private function writable(string $uri, string $name): ICreateFromString {
		$calendar = $this->createStub(ICreateFromString::class);
		$calendar->method('getUri')->willReturn($uri);
		$calendar->method('getDisplayName')->willReturn($name);

		return $calendar;
	}//end writable()

	/**
	 * A calendar that can only be read.
	 *
	 * @param string $uri The URI.
	 *
	 * @return ICalendar
	 */
	private function readOnly(string $uri): ICalendar {
		$calendar = $this->createStub(ICalendar::class);
		$calendar->method('getUri')->willReturn($uri);
		$calendar->method('getDisplayName')->willReturn($uri);

		return $calendar;
	}//end readOnly()
}//end class
