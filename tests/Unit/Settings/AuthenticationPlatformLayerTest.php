<?php

/**
 * Tests that authentication stays a Nextcloud platform layer.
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
 * @spec openspec/specs/irma-digid-auth/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the absence of a bespoke federation stack and the documentation that says so.
 */
class AuthenticationPlatformLayerTest extends TestCase {

	/**
	 * Every schema name declared in any register fragment.
	 *
	 * @return array<int, string>
	 */
	private function schemaNames(): array {
		$names = [];
		foreach (glob(dirname(__DIR__, 3) . '/lib/Settings/register.d/*.json') ?: [] as $file) {
			$decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
			foreach (array_keys($decoded['components']['schemas'] ?? []) as $name) {
				$names[] = (string) $name;
			}
		}
		return $names;
	}//end schemaNames()

	/**
	 * None of the superseded draft's federation schemas exists.
	 *
	 * @return void
	 */
	public function testTheObsoleteDraftsSchemasAreNotCarriedForward(): void {
		$names = $this->schemaNames();
		self::assertContains('Employee', $names, 'the walk must see the real schemas');

		foreach (['IdentityProvider', 'AuthenticationContext', 'Session', 'AuthEvent', 'FraudSignal', 'AttributeMapping'] as $superseded) {
			self::assertNotContains($superseded, $names, $superseded . ' belongs to the superseded draft');
		}
	}//end testTheObsoleteDraftsSchemasAreNotCarriedForward()

	/**
	 * The README names the Nextcloud apps and the broker, not a humaniq-built equivalent.
	 *
	 * @return void
	 */
	public function testTheDocumentationNamesTheRealNextcloudApps(): void {
		$readme = (string) file_get_contents(dirname(__DIR__, 3) . '/README.md');

		self::assertStringContainsString('Nextcloud **`user_saml`** app (SAML 2.0)', $readme);
		self::assertStringContainsString('Nextcloud **`user_oidc`** app (OIDC)', $readme);
		self::assertStringContainsString('Logius', $readme);
		self::assertStringContainsString('humaniq installs, configures, and ships nothing for authentication', $readme);
	}//end testTheDocumentationNamesTheRealNextcloudApps()

	/**
	 * The documented step-up trigger names both conditions, and neither holds today.
	 *
	 * @return void
	 */
	public function testTheStepUpTriggerIsTheDocumentedTwoPartCondition(): void {
		$readme = (string) file_get_contents(dirname(__DIR__, 3) . '/README.md');

		self::assertStringContainsString('only if and when** BOTH of these become', $readme);
		self::assertStringContainsString('sensitive self-service write', $readme);
		self::assertStringContainsString('concrete Nextcloud-exposed', $readme);
		self::assertStringContainsString('`MijnLoonstroken` is **read-only**', $readme);
	}//end testTheStepUpTriggerIsTheDocumentedTwoPartCondition()

	/**
	 * No step-up, assurance-level or session-tracking schema exists.
	 *
	 * @return void
	 */
	public function testNoStepUpSchemaExists(): void {
		foreach ($this->schemaNames() as $name) {
			self::assertDoesNotMatchRegularExpression('/assurance|step-?up/i', $name, $name . ' looks like an assurance mechanism');
		}
	}//end testNoStepUpSchemaExists()
}//end class
