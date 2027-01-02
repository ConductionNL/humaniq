<?php

/**
 * Leave calendar settings controller test
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Controller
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

namespace OCA\Humaniq\Tests\Unit\Controller;

use OCA\Humaniq\Controller\LeaveCalendarSettingsController;
use OCA\Humaniq\Service\LeaveCalendarChoice;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The leave calendar section's endpoint.
 */
#[CoversClass(LeaveCalendarSettingsController::class)]
#[UsesClass(LeaveCalendarChoice::class)]
class LeaveCalendarSettingsControllerTest extends TestCase {

	/**
	 * The stored app config values.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * GET lists the signed-in administrator's writable calendars.
	 *
	 * @return void
	 */
	public function testShowListsTheAdministratorsCalendars(): void {
		$data = $this->controller()->show()->getData();

		self::assertSame(['', ''], [$data['principal'], $data['uri']]);
		self::assertSame([['principal' => 'principals/users/admin', 'uri' => 'verlof', 'name' => 'Verlof']], $data['options']);
	}//end testShowListsTheAdministratorsCalendars()

	/**
	 * PUT with a calendar from the list saves it.
	 *
	 * @return void
	 */
	public function testUpdateSavesTheChosenCalendar(): void {
		$response = $this->controller()->update(principal: 'principals/users/admin', uri: 'verlof');

		self::assertSame(200, $response->getStatus());
		self::assertSame(['leave_calendar_principal' => 'principals/users/admin', 'leave_calendar_uri' => 'verlof'], $this->stored);
	}//end testUpdateSavesTheChosenCalendar()

	/**
	 * PUT with an unknown calendar or a value that is not text answers 400 and stores nothing.
	 *
	 * @return void
	 */
	public function testUpdateRefusesWhatCannotBeChosen(): void {
		$controller = $this->controller();

		self::assertSame(400, $controller->update(principal: 'principals/users/admin', uri: 'bestaat-niet')->getStatus());
		self::assertSame(400, $controller->update(principal: ['x'], uri: 'verlof')->getStatus());
		self::assertSame([], $this->stored);
	}//end testUpdateRefusesWhatCannotBeChosen()

	/**
	 * Neither method opens itself to non-administrators.
	 *
	 * @return void
	 */
	public function testOnlyAdministratorsReachIt(): void {
		foreach (['show', 'update'] as $method) {
			$reflection = new ReflectionMethod(LeaveCalendarSettingsController::class, $method);
			foreach ([NoAdminRequired::class, AuthorizedAdminSetting::class, PublicPage::class] as $attribute) {
				self::assertSame([], $reflection->getAttributes($attribute), $method . ' carries ' . $attribute);
			}
		}
	}//end testOnlyAdministratorsReachIt()

	/**
	 * The controller over an in-memory app config and one writable calendar of admin.
	 *
	 * @return LeaveCalendarSettingsController
	 */
	private function controller(): LeaveCalendarSettingsController {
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

		$calendar = $this->createStub(ICreateFromString::class);
		$calendar->method('getUri')->willReturn('verlof');
		$calendar->method('getDisplayName')->willReturn('Verlof');
		$manager = $this->createStub(IManager::class);
		$manager->method('getCalendarsForPrincipal')->willReturnCallback(
			static fn (string $principal, array $uris = []): array => ($principal === 'principals/users/admin' && ($uris === [] || in_array('verlof', $uris, true))) ? [$calendar] : []
		);

		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new LeaveCalendarSettingsController(
			$this->createStub(IRequest::class),
			new LeaveCalendarChoice($config, $manager),
			$session
		);
	}//end controller()
}//end class
