<?php

/**
 * Unit tests for ManagerAccessListeners: the subscriptions of the manager
 * record access stamp and its org-change refresh.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Listener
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
 * @spec openspec/changes/manager-record-access/specs/mss-team-scope/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\ManagerAccessListeners;
use OCA\Humaniq\Listener\ManagerAccessOrgChangeListener;
use OCA\Humaniq\Listener\ManagerAccessStampListener;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The stamp runs before every save of a stamped schema; the refresh after
 * every change of the org structure.
 */
#[CoversClass(\OCA\Humaniq\Listener\ManagerAccessListeners::class)]
class ManagerAccessListenersTest extends TestCase {

	/**
	 * Five subscriptions, in order, each with its own schemas.
	 *
	 * @return void
	 */
	public function testTheStampAndTheRefreshAreSubscribed(): void {
		$seen = [];
		(new ManagerAccessListeners())->register(subscribe: static function (array $on) use (&$seen): void {
			$seen[] = $on;
		});

		$stamped = array_keys(ManagerAccessStampListener::SLUGS);
		self::assertSame(
			[
				['event' => ObjectCreatingEvent::class, 'listener' => ManagerAccessStampListener::class, 'schemas' => $stamped],
				['event' => ObjectUpdatingEvent::class, 'listener' => ManagerAccessStampListener::class, 'schemas' => $stamped],
				['event' => ObjectCreatedEvent::class, 'listener' => ManagerAccessOrgChangeListener::class, 'schemas' => ManagerAccessOrgChangeListener::SLUGS],
				['event' => ObjectUpdatedEvent::class, 'listener' => ManagerAccessOrgChangeListener::class, 'schemas' => ManagerAccessOrgChangeListener::SLUGS],
				['event' => ObjectDeletedEvent::class, 'listener' => ManagerAccessOrgChangeListener::class, 'schemas' => ManagerAccessOrgChangeListener::SLUGS],
			],
			$seen
		);
		self::assertNotSame([], $stamped);
	}//end testTheStampAndTheRefreshAreSubscribed()

}//end class
