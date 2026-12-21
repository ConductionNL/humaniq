<?php

/**
 * Declaration tests for the Onboarding status enum and its detail page.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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
 * @spec openspec/specs/onboarding-wizard/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the onboarding status enum and the detail page's lifecycle actions.
 */
class OnboardingDetailDeclarationTest extends TestCase {

	/**
	 * Decode a JSON file relative to the app root.
	 *
	 * @param string $relative Path under the app root.
	 *
	 * @return array<string, mixed>
	 */
	private function load(string $relative): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/' . $relative);
		self::assertNotFalse($raw);
		return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
	}//end load()

	/**
	 * The Onboarding schema.
	 *
	 * @return array<string, mixed>
	 */
	private function onboarding(): array {
		return $this->load('lib/Settings/register.d/hr-onboarding.json')['components']['schemas']['Onboarding'];
	}//end onboarding()

	/**
	 * The status is a closed enum that defaults to aangenomen and does not list an unknown value.
	 *
	 * @return void
	 */
	public function testTheStatusIsAClosedEnumDefaultingToAangenomen(): void {
		$status = $this->onboarding()['properties']['status'];

		self::assertSame('aangenomen', $status['default']);
		self::assertContains('aangenomen', $status['enum']);
		self::assertNotContains('not-a-status', $status['enum']);
	}//end testTheStatusIsAClosedEnumDefaultingToAangenomen()

	/**
	 * The detail page offers Contract bevestigen on a new case, whose target state offers Gegevens valideren.
	 *
	 * @return void
	 */
	public function testTheDetailPageDrivesTheLifecycleFromAangenomen(): void {
		$actions = null;
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] === 'OnboardingDetail') {
				$actions = $page['config']['lifecycleActions']['transitions'];
			}
		}
		self::assertNotNull($actions);

		$byAction = array_column($actions, null, 'action');
		self::assertSame(['aangenomen'], $byAction['contract_bevestigen']['from']);
		self::assertSame('contract_getekend', $byAction['contract_bevestigen']['to']);
		self::assertSame(['contract_getekend'], $byAction['gegevens_valideren']['from']);

		$edges = $this->onboarding()['configuration']['x-openregister-lifecycle']['transitions'];
		self::assertEqualsCanonicalizing(array_keys($edges), array_keys($byAction));
		foreach ($byAction as $name => $action) {
			self::assertSame($edges[$name]['from'], $action['from']);
			self::assertSame($edges[$name]['to'], $action['to']);
		}
	}//end testTheDetailPageDrivesTheLifecycleFromAangenomen()
}//end class
