<?php

/**
 * LeaveAbsenceAdministrationWiringTest
 *
 * The caller side of the leave approval, frequent absence and administration
 * access listeners: Application subscribes each to the events and schemas it
 * handles. Without this their own tests would stay green while nothing ever
 * called them.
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
 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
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
	use OCA\Humaniq\Listener\ActiveAdministrationStampListener;
	use OCA\Humaniq\Listener\AdministrationAccessWriteGuard;
	use OCA\Humaniq\Listener\FrequentAbsenceListener;
	use OCA\Humaniq\Listener\LeaveApprovalListener;
	use OCA\OpenRegister\Event\ObjectEventSubscription;
	use OCP\EventDispatcher\IEventDispatcher;
	use PHPUnit\Framework\TestCase;

	/**
	 * Application subscribes the leave, absence and administration listeners.
	 */
	class LeaveAbsenceAdministrationWiringTest extends TestCase {

		/**
		 * Run one registration method and answer what it subscribed.
		 *
		 * @param string $method The private registration method.
		 *
		 * @return list<array{event: string, listener: string, schemas: array<int, string>|null}>
		 */
		private function subscriptions(string $method): array {
			if (property_exists(ObjectEventSubscription::class, 'recorded') === false) {
				self::markTestSkipped('The real OpenRegister subscription class is loaded; its registry is not observable here.');
			}

			ObjectEventSubscription::$recorded = [];
			$app = (new \ReflectionClass(ObjectListenerRegistrations::class))->newInstanceWithoutConstructor();
			$reflected = new \ReflectionMethod(ObjectListenerRegistrations::class, $method);
			$reflected->invoke($app, $this->createMock(IEventDispatcher::class));

			return ObjectEventSubscription::$recorded;
		}//end subscriptions()

		/**
		 * Run one registration method and answer what it subscribed for one listener.
		 *
		 * @param string $method   The private registration method.
		 * @param string $listener The listener class to keep.
		 *
		 * @return list<array{event: string, listener: string, schemas: array<int, string>|null}>
		 */
		private function subscriptionsOf(string $method, string $listener): array {
			return array_values(
				array_filter(
					$this->subscriptions($method),
					static fn (array $entry): bool => $entry['listener'] === $listener
				)
			);
		}//end subscriptionsOf()

		/**
		 * A leave request is approved from its created and updated events only.
		 *
		 * @return void
		 */
		public function testTheLeaveApprovalListenerIsSubscribedForLeaveRequests(): void {
			$recorded = $this->subscriptionsOf('registerWorkAndAbsenceListeners', LeaveApprovalListener::class);

			self::assertSame(
				['OCA\OpenRegister\Event\ObjectCreatedEvent', 'OCA\OpenRegister\Event\ObjectUpdatedEvent'],
				array_column($recorded, 'event')
			);
			foreach ($recorded as $entry) {
				self::assertSame(LeaveApprovalListener::class, $entry['listener']);
				self::assertSame(['leaverequest'], $entry['schemas']);
			}
		}//end testTheLeaveApprovalListenerIsSubscribedForLeaveRequests()

		/**
		 * A sick-leave case is counted against the threshold when created or updated.
		 *
		 * @return void
		 */
		public function testTheFrequentAbsenceListenerIsSubscribedForSickLeaveCases(): void {
			$recorded = $this->subscriptionsOf('registerWorkAndAbsenceListeners', FrequentAbsenceListener::class);

			self::assertSame(
				['OCA\OpenRegister\Event\ObjectCreatedEvent', 'OCA\OpenRegister\Event\ObjectUpdatedEvent'],
				array_column($recorded, 'event')
			);
			foreach ($recorded as $entry) {
				self::assertSame(FrequentAbsenceListener::class, $entry['listener']);
				self::assertSame(['sickleavecase'], $entry['schemas']);
			}
		}//end testTheFrequentAbsenceListenerIsSubscribedForSickLeaveCases()

		/**
		 * The access guard sees every pre-write event of its schema, and the active
		 * administration stamp sees creations of any schema.
		 *
		 * @return void
		 */
		public function testTheAdministrationGuardAndStampAreSubscribed(): void {
			$recorded = $this->subscriptions('registerAdministrationAccessGuard');

			self::assertCount(4, $recorded);
			self::assertSame(
				[
					'OCA\OpenRegister\Event\ObjectCreatingEvent',
					'OCA\OpenRegister\Event\ObjectUpdatingEvent',
					'OCA\OpenRegister\Event\ObjectDeletingEvent',
				],
				array_column(array_slice($recorded, 0, 3), 'event')
			);
			foreach (array_slice($recorded, 0, 3) as $entry) {
				self::assertSame(AdministrationAccessWriteGuard::class, $entry['listener']);
				self::assertSame(['administrationaccess'], $entry['schemas']);
			}

			self::assertSame('OCA\OpenRegister\Event\ObjectCreatingEvent', $recorded[3]['event']);
			self::assertSame(ActiveAdministrationStampListener::class, $recorded[3]['listener']);
			self::assertNull($recorded[3]['schemas']);
		}//end testTheAdministrationGuardAndStampAreSubscribed()

	}//end class
}
