<?php

/**
 * The cost allocation guard is subscribed for cost allocation writes.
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
 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\AppInfo;

use OCA\Humaniq\AppInfo\ObjectListenerRegistrations;
use OCA\Humaniq\Listener\CostAllocationGuardListener;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;

/**
 * Asserts the wiring from the caller, Application.
 */
class CostAllocationWiringTest extends TestCase {

	/**
	 * The guard hears the creates and updates of cost allocations.
	 *
	 * @return void
	 */
	public function testTheGuardIsSubscribedForAllocationWrites(): void {
		if (property_exists(ObjectEventSubscription::class, 'recorded') === false) {
			self::markTestSkipped('The real OpenRegister subscription class is loaded; its registry is not observable here.');
		}

		ObjectEventSubscription::$recorded = [];
		$app = (new \ReflectionClass(ObjectListenerRegistrations::class))->newInstanceWithoutConstructor();
		$method = new \ReflectionMethod(ObjectListenerRegistrations::class, 'registerExpensePayrollListeners');
		$method->invoke($app, $this->createMock(IEventDispatcher::class));

		$events = [];
		foreach (ObjectEventSubscription::$recorded as $entry) {
			if ($entry['listener'] === CostAllocationGuardListener::class) {
				self::assertSame(['costallocation'], $entry['schemas']);
				$events[] = $entry['event'];
			}
		}

		self::assertContains('OCA\OpenRegister\Event\ObjectCreatingEvent', $events);
		self::assertContains('OCA\OpenRegister\Event\ObjectUpdatingEvent', $events);
	}//end testTheGuardIsSubscribedForAllocationWrites()

}//end class
