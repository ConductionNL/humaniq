<?php

/**
 * Unit tests for the lifecycle guard registrations.
 *
 * Every guard the lifecycle engine can name must be registered as a service,
 * and every registered factory must build its guard.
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
 * @spec openspec/specs/leave-approval-steps/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\AppInfo;

use OCA\Humaniq\AppInfo\LifecycleGuardRegistrations;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests for LifecycleGuardRegistrations.
 *
 * @spec openspec/specs/leave-approval-steps/spec.md
 */
class LifecycleGuardRegistrationsTest extends TestCase {

	/**
	 * Run register() and collect every registerService() call, in order.
	 *
	 * A list, not a map keyed by name: a map would fold a second registration
	 * of the same guard into the first and hide it.
	 *
	 * @return array<int, array{0: string, 1: callable}>
	 */
	private function calls(): array {
		$calls = [];
		$context = $this->createStub(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory) use (&$calls, $context): IRegistrationContext {
				$calls[] = [$name, $factory];
				return $context;
			}
		);

		(new LifecycleGuardRegistrations())->register($context);

		return $calls;

	}//end calls()

	/**
	 * The service factories by class name.
	 *
	 * @return array<string, callable>
	 */
	private function registered(): array {
		$factories = [];
		foreach ($this->calls() as [$name, $factory]) {
			$factories[$name] = $factory;
		}

		return $factories;

	}//end registered()

	/**
	 * @return void
	 */
	public function testEveryGuardIsRegisteredOnce(): void {
		$names = array_column($this->calls(), 0);

		$this->assertSame(count($names), count(array_unique($names)));
		foreach ($names as $name) {
			$this->assertTrue(class_exists($name), $name . ' must resolve to a class');
		}

		foreach (
			[
				'NoSelfApprovalGuard',
				'ChangeApproverRoleGuard',
				'PayrollRunApprovedGuard',
				'TimesheetNotEmptyGuard',
				'TimesheetReopenGuard',
				'LeaveTypeConditionGuard',
				'LeaveApprovalStepGuard',
				'DecisionReasonGuard',
				'LeaveBuySellApprovalGuard',
				'LeaveSettlementPeriodGuard',
				'RightToWorkGuard',
				'RosterCompetenceGuard',
				'HandoffReleaseGuard',
			] as $guard) {
			$this->assertContains('OCA\\Humaniq\\Lifecycle\\' . $guard, $names);
		}

	}//end testEveryGuardIsRegisteredOnce()

	/**
	 * @return void
	 */
	public function testSelfContainedFactoriesBuildTheirGuard(): void {
		$container = $this->createStub(ContainerInterface::class);
		$factories = $this->registered();

		foreach (['NoSelfApprovalGuard', 'TimesheetNotEmptyGuard', 'LeaveSettlementPeriodGuard', 'CompEffectiveDateGuard', 'DecisionReasonGuard', 'HandoffReleaseGuard'] as $guard) {
			$class = 'OCA\\Humaniq\\Lifecycle\\' . $guard;
			$this->assertArrayHasKey($class, $factories);
			$this->assertInstanceOf($class, $factories[$class]($container));
		}

	}//end testSelfContainedFactoriesBuildTheirGuard()
}//end class
