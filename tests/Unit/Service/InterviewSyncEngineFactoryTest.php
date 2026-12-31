<?php

/**
 * Unit tests for InterviewSyncEngineFactory.
 *
 * Pins REQ-INTV-010: the engine names attendees only when a user manager is
 * given and delivers to their own calendars only when a calendar manager is
 * given.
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

use OCA\Humaniq\Service\InterviewAttendees;
use OCA\Humaniq\Service\InterviewRepository;
use OCA\Humaniq\Service\InterviewSyncEngine;
use OCA\Humaniq\Service\InterviewSyncEngineFactory;
use OCA\Humaniq\Service\SchedulingCalendarWriter;
use OCA\Humaniq\Service\SettingsService;
use OCP\Calendar\IManager;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * Tests for InterviewSyncEngineFactory.
 */
class InterviewSyncEngineFactoryTest extends TestCase {

	/**
	 * Build a factory over a repository of doubles.
	 *
	 * @return InterviewSyncEngineFactory
	 */
	private function factory(): InterviewSyncEngineFactory {
		$repository = new InterviewRepository(
			$this->createMock(ContainerInterface::class),
			$this->createMock(SettingsService::class),
			$this->createMock(LoggerInterface::class)
		);

		return new InterviewSyncEngineFactory($repository);
	}//end factory()

	/**
	 * Read a private engine property.
	 *
	 * @param InterviewSyncEngine $engine   The engine.
	 * @param string              $property The property name.
	 *
	 * @return mixed
	 */
	private function read(InterviewSyncEngine $engine, string $property): mixed {
		return (new ReflectionProperty($engine, $property))->getValue($engine);
	}//end read()

	/**
	 * Without managers the engine names no attendees and delivers nowhere else.
	 *
	 * @return void
	 */
	public function testWithoutManagersTheEngineHasNeitherAttendeesNorScheduler(): void {
		$engine = $this->factory()->create(users: null, calendarManager: null);

		$this->assertNull($this->read($engine, 'attendees'));
		$this->assertNull($this->read($engine, 'scheduler'));
	}//end testWithoutManagersTheEngineHasNeitherAttendeesNorScheduler()

	/**
	 * Each manager wires its own collaborator and nothing else.
	 *
	 * @return void
	 */
	public function testEachManagerWiresItsOwnCollaborator(): void {
		$users = $this->factory()->create(users: $this->createMock(IUserManager::class), calendarManager: null);
		$calendar = $this->factory()->create(users: null, calendarManager: $this->createMock(IManager::class));

		$this->assertInstanceOf(InterviewAttendees::class, $this->read($users, 'attendees'));
		$this->assertNull($this->read($users, 'scheduler'));
		$this->assertNull($this->read($calendar, 'attendees'));
		$this->assertInstanceOf(SchedulingCalendarWriter::class, $this->read($calendar, 'scheduler'));
	}//end testEachManagerWiresItsOwnCollaborator()
}//end class
