<?php

/**
 * ObjectListenerRegistrationsTest
 *
 * register() is the one entry point that subscribes both groups of
 * object-lifecycle listeners. Without this the listeners' own tests would
 * stay green while nothing ever called the group a change dropped.
 *
 * @category Tests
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
 * @spec exclude composition root; the test pins which listeners register() subscribes
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event {
	if (class_exists(ObjectEventSubscription::class) === false) {
		/**
		 * Records subscriptions with the real OpenRegister signature.
		 */
		class ObjectEventSubscription {

			/**
			 * The recorded subscriptions.
			 *
			 * @var list<array{event: string, listener: string, schemas: array<int, string>|null}>
			 */
			public static array $recorded = [];

			/**
			 * Record one subscription.
			 *
			 * @param \OCP\EventDispatcher\IEventDispatcher $dispatcher The dispatcher.
			 * @param string                                $event      The event class.
			 * @param string                                $listener   The listener class.
			 * @param array<int, string>|null               $registers  Register slugs.
			 * @param array<int, string>|null               $schemas    Schema slugs.
			 *
			 * @return void
			 */
			public static function subscribe(
				\OCP\EventDispatcher\IEventDispatcher $dispatcher,
				string $event,
				string $listener,
				?array $registers=null,
				?array $schemas=null,
			): void {
				self::$recorded[] = ['event' => $event, 'listener' => $listener, 'registers' => $registers, 'schemas' => $schemas];
			}//end subscribe()

		}//end class
	}//end if
}

namespace OCA\Humaniq\Tests\Unit\AppInfo {

	use OCA\Humaniq\AppInfo\ObjectListenerRegistrations;
	use OCA\Humaniq\Listener\ExitInterviewListener;
	use OCA\Humaniq\Listener\LeaveApprovalListener;
	use OCA\Humaniq\Listener\ReviewSignOffStampListener;
	use OCA\Humaniq\Listener\TimesheetApprovalListener;
	use OCA\OpenRegister\Event\ObjectEventSubscription;
	use OCP\EventDispatcher\IEventDispatcher;
	use PHPUnit\Framework\Attributes\CoversClass;
	use PHPUnit\Framework\Attributes\UsesClass;
	use PHPUnit\Framework\TestCase;

	/**
	 * The one entry point subscribes the work and absence listeners and the case and payroll listeners.
	 */
	#[CoversClass(ObjectListenerRegistrations::class)]
	#[UsesClass(\OCA\Humaniq\Listener\FilteredObjectSubscriptions::class)]
	#[UsesClass(\OCA\Humaniq\Listener\ManagerAccessListeners::class)]
	class ObjectListenerRegistrationsTest extends TestCase {

		/**
		 * Run register() and group what it subscribed by listener class.
		 *
		 * @return array<string, list<array<string, mixed>>>
		 */
		private function subscriptions(): array {
			if (property_exists(ObjectEventSubscription::class, 'recorded') === false) {
				self::markTestSkipped('The real OpenRegister subscription class is loaded; its registry is not observable here.');
			}

			ObjectEventSubscription::$recorded = [];
			(new ObjectListenerRegistrations())->register($this->createMock(IEventDispatcher::class));

			$byListener = [];
			foreach (ObjectEventSubscription::$recorded as $entry) {
				$byListener[$entry['listener']][] = $entry;
			}

			return $byListener;
		}//end subscriptions()

		/**
		 * A listener from the work and absence group is narrowed to its own schema.
		 *
		 * @return void
		 */
		public function testRegisterSubscribesTheWorkAndAbsenceListeners(): void {
			$byListener = $this->subscriptions();

			self::assertArrayHasKey(TimesheetApprovalListener::class, $byListener);
			self::assertSame([['timesheet']], array_column($byListener[TimesheetApprovalListener::class], 'schemas'));
			self::assertSame(
				['OCA\OpenRegister\Event\ObjectCreatedEvent', 'OCA\OpenRegister\Event\ObjectUpdatedEvent'],
				array_column($byListener[LeaveApprovalListener::class], 'event')
			);
			self::assertSame([[LeaveApprovalListener::LEAVEREQUEST_SLUG]], array_values(array_unique(array_column($byListener[LeaveApprovalListener::class], 'schemas'), SORT_REGULAR)));
		}//end testRegisterSubscribesTheWorkAndAbsenceListeners()

		/**
		 * The case and payroll group is reached from register() too, each listener narrowed to its schema.
		 *
		 * @return void
		 */
		public function testRegisterSubscribesTheCaseAndPayrollListeners(): void {
			$byListener = $this->subscriptions();

			self::assertArrayHasKey(ReviewSignOffStampListener::class, $byListener);
			self::assertSame(
				[[ReviewSignOffStampListener::SLUG]],
				array_values(array_unique(array_column($byListener[ReviewSignOffStampListener::class], 'schemas'), SORT_REGULAR))
			);
			self::assertArrayHasKey(ExitInterviewListener::class, $byListener);
			self::assertContains(
				[ExitInterviewListener::SLUG],
				array_column($byListener[ExitInterviewListener::class], 'schemas')
			);
		}//end testRegisterSubscribesTheCaseAndPayrollListeners()

	}//end class
}
