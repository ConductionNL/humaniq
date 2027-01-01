<?php

/**
 * Unit tests for InterviewCalendarTargetResolver.
 *
 * Pins the REQ-INTV-006 degradation: every miss on the way to the calendar
 * (unconfigured, no CalDAV backend, a backend without a method the sync calls,
 * a calendar that is not there or whose lookup throws) answers the reason the
 * run is skipped for, and only a full chain answers the target.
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
 * @spec openspec/specs/interview-scheduling/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CalendarSettings;
use OCA\Humaniq\Service\InterviewCalendarTarget;
use OCA\Humaniq\Service\InterviewCalendarTargetResolver;
use OCA\Humaniq\Tests\Unit\Support\AppConfigValues;
use OCP\AppFramework\Services\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The CalDAV backend double: every method the calendar syncs call, and a
 * lookup answered from a map or thrown.
 */
class InterviewTargetResolverFakeBackend {

	/**
	 * @param array<string, array<string, mixed>> $calendars Calendar rows by "principal|uri".
	 * @param bool                                $throws    Whether the lookup throws.
	 */
	public function __construct(private array $calendars, private bool $throws = false) {

	}//end __construct()

	/**
	 * @param string $principal The principal.
	 * @param string $uri       The calendar URI.
	 *
	 * @return array<string, mixed>|null
	 */
	public function getCalendarByUri(string $principal, string $uri): ?array {
		if ($this->throws === true) {
			throw new RuntimeException('backend down');
		}

		return ($this->calendars[$principal . '|' . $uri] ?? null);
	}//end getCalendarByUri()

	/**
	 * @return null
	 */
	public function getCalendarObjectByUID(): mixed {
		return null;
	}//end getCalendarObjectByUID()

	/**
	 * @return null
	 */
	public function createCalendarObject(): mixed {
		return null;
	}//end createCalendarObject()

	/**
	 * @return null
	 */
	public function updateCalendarObject(): mixed {
		return null;
	}//end updateCalendarObject()

	/**
	 * @return null
	 */
	public function deleteCalendarObject(): mixed {
		return null;
	}//end deleteCalendarObject()

	/**
	 * @return null
	 */
	public function getCalendarObjects(): mixed {
		return null;
	}//end getCalendarObjects()
}//end class

/**
 * Tests for InterviewCalendarTargetResolver.
 */
class InterviewCalendarTargetResolverTest extends TestCase {

	/**
	 * Build a resolver over a container that serves the given backend.
	 *
	 * @param string      $principal The configured principal.
	 * @param string      $uri       The configured calendar URI.
	 * @param object|null $backend   The backend the container serves, or null for none.
	 *
	 * @return InterviewCalendarTargetResolver
	 */
	private function resolver(string $principal, string $uri, ?object $backend): InterviewCalendarTargetResolver {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $class) use ($backend): object {
				if ($class === 'OCA\DAV\CalDAV\CalDavBackend' && $backend !== null) {
					return $backend;
				}

				throw new RuntimeException('unexpected container->get(' . $class . ')');
			}
		);
		$config = AppConfigValues::answer(
			$this->createMock(IAppConfig::class),
			['interview_calendar_principal' => $principal, 'interview_calendar_uri' => $uri]
		);

		return new InterviewCalendarTargetResolver($container, new CalendarSettings($config), $this->createMock(LoggerInterface::class));
	}//end resolver()

	/**
	 * An unconfigured principal or URI is named in the skip reason.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredCalendarIsNamedInTheReason(): void {
		$backend = new InterviewTargetResolverFakeBackend(['principals/users/a|hr' => ['id' => 7]]);

		$this->assertStringContainsString('niet geconfigureerd', $this->resolver('', 'hr', $backend)->resolve());
		$this->assertStringContainsString('niet geconfigureerd', $this->resolver('principals/users/a', '', $backend)->resolve());
	}//end testAnUnconfiguredCalendarIsNamedInTheReason()

	/**
	 * A container without the CalDAV backend skips with the backend reason.
	 *
	 * @return void
	 */
	public function testAMissingBackendIsNamedInTheReason(): void {
		$result = $this->resolver('principals/users/a', 'hr', null)->resolve();

		$this->assertIsString($result);
		$this->assertStringContainsString('CalDAV-back-end', $result);
	}//end testAMissingBackendIsNamedInTheReason()

	/**
	 * A calendar the backend does not know, or whose lookup throws, names the calendar and principal.
	 *
	 * @return void
	 */
	public function testAnUnknownOrFailingCalendarNamesTheCalendarAndPrincipal(): void {
		$unknown = $this->resolver('principals/users/a', 'hr', new InterviewTargetResolverFakeBackend([]))->resolve();
		$failing = $this->resolver('principals/users/a', 'hr', new InterviewTargetResolverFakeBackend([], true))->resolve();

		$expected = 'Kalender "hr" niet gevonden voor principal "principals/users/a".';
		$this->assertSame($expected, $unknown);
		$this->assertSame($expected, $failing);
	}//end testAnUnknownOrFailingCalendarNamesTheCalendarAndPrincipal()

	/**
	 * A full chain answers the target with the calendar id, principal and URI.
	 *
	 * @return void
	 */
	public function testAResolvableCalendarAnswersTheTarget(): void {
		$backend = new InterviewTargetResolverFakeBackend(['principals/users/a|hr' => ['id' => 7]]);

		$target = $this->resolver('principals/users/a', 'hr', $backend)->resolve();

		$this->assertInstanceOf(InterviewCalendarTarget::class, $target);
		$this->assertSame($backend, $target->backend);
		$this->assertSame(7, $target->calendarId);
		$this->assertSame('principals/users/a', $target->principal);
		$this->assertSame('hr', $target->calendarUri);
	}//end testAResolvableCalendarAnswersTheTarget()
}//end class
