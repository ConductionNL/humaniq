<?php

/**
 * CommandRegistrations unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\AppInfo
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\AppInfo;

use OCA\Humaniq\AppInfo\CommandRegistrations;
use OCA\Humaniq\Event\TimeEntriesRequestedEvent;
use OCA\Humaniq\Event\TimeEntryRequestedEvent;
use OCA\Humaniq\Listener\OfferHrAssistantListener;
use OCA\Humaniq\Listener\TimeEntryRequestListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * Every cross-app command reaches its listener.
 */
class CommandRegistrationsTest extends TestCase {

	/**
	 * The Hermiq offer and both time-entry commands are registered.
	 *
	 * @return void
	 */
	public function testEveryCommandIsRegistered(): void {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		(new CommandRegistrations())->register($context);

		$this->assertSame(
			[
				[OfferHrAssistantListener::EVENT, OfferHrAssistantListener::class],
				[TimeEntryRequestedEvent::class, TimeEntryRequestListener::class],
				[TimeEntriesRequestedEvent::class, TimeEntryRequestListener::class],
			],
			$registered
		);
	}//end testEveryCommandIsRegistered()
}//end class
