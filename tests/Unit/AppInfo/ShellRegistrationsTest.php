<?php

/**
 * Unit tests for ShellRegistrations (configuration-store, REQ-FTS-006).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-store-page-shall-install-published-configuration-sets-through-openregister-req-fts-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\AppInfo;

use OCA\Humaniq\AppInfo\ShellRegistrations;
use OCA\Humaniq\Listener\SetupStatusInitialStateListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The setup-status carry and the store binding.
 */
#[CoversClass(\OCA\Humaniq\AppInfo\ShellRegistrations::class)]
final class ShellRegistrationsTest extends TestCase {

	/**
	 * The setup-status carry (REQ-FTS-012) is registered,
	 * and without a reachable OpenRegister the store stays unbound instead of
	 * aborting the app's registration.
	 *
	 * @return void
	 */
	public function testRegistersTheSetupStatusAndSurvivesAMissingOpenRegister(): void {
		$listeners = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$listeners): void {
				$listeners[] = [$event, $listener];
			}
		);
		// With OpenRegister installed next to humaniq (the CI PHPUnit job) the store
		// binds and registers exactly the StoreController; without it nothing is
		// bound. Either way the registration must not abort, and nothing else is
		// registered as a service.
		$services = [];
		$context->method('registerService')->willReturnCallback(
			static function (string $name) use (&$services): void {
				$services[] = $name;
			}
		);

		(new ShellRegistrations())->register($context);

		self::assertSame(
			[
				[BeforeTemplateRenderedEvent::class, SetupStatusInitialStateListener::class],
			],
			$listeners
		);
		self::assertContains(
			$services,
			[[], ['OCA\\Humaniq\\Controller\\StoreController']],
			'only the store controller may be bound, and only when OpenRegister is reachable'
		);
	}
}
