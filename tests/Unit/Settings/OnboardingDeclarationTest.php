<?php

/**
 * The Onboarding schema defaults and its guard declarations.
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

use OCA\Humaniq\Lifecycle\RightToWorkGuard;
use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * A new onboarding case validates with status aangenomen and every checklist
 * item unticked, and only the right-to-work guard is declared.
 *
 * @spec openspec/specs/onboarding-wizard/spec.md
 */
class OnboardingDeclarationTest extends TestCase {

	/**
	 * The case of the scenario validates; status defaults to aangenomen and
	 * every checklist boolean to false.
	 *
	 * @spec openspec/specs/onboarding-wizard/spec.md#REQ-OBW-001
	 *
	 * @return void
	 */
	public function testACompleteCaseValidatesAsAangenomen(): void {
		$schema = RegisterSchemaValidator::schema('Onboarding');
		$properties = $schema['properties'];

		$this->assertSame('aangenomen', $properties['status']['default']);
		$this->assertSame('aangenomen', $schema['configuration']['x-openregister-lifecycle']['initial']);

		$booleans = array_keys(array_filter($properties, static fn (array $property): bool => ($property['type'] ?? null) === 'boolean'));
		$this->assertGreaterThanOrEqual(6, count($booleans));
		foreach (['contractSigned', 'widCheckDone', 'bsnValidated', 'ibanVerified', 'itProvisioned'] as $name) {
			$this->assertContains($name, $booleans);
		}

		$case = ['employeeId' => '00000000-0000-0000-0000-000000000000', 'startDate' => '2026-08-01', 'status' => $properties['status']['default']];
		foreach ($booleans as $name) {
			$this->assertFalse($properties[$name]['default'], $name);
			$case[$name] = $properties[$name]['default'];
		}

		$this->assertSame([], RegisterSchemaValidator::errors('Onboarding', $case));

	}//end testACompleteCaseValidatesAsAangenomen()

	/**
	 * Gereed melden and starten require the right-to-work guard, and no other
	 * transition declares a guard.
	 *
	 * @spec openspec/specs/onboarding-wizard/spec.md#REQ-OBW-002
	 *
	 * @return void
	 */
	public function testOnlyTheRightToWorkGuardIsDeclared(): void {
		$transitions = RegisterSchemaValidator::schema('Onboarding')['configuration']['x-openregister-lifecycle']['transitions'];

		$guarded = [];
		foreach ($transitions as $name => $edge) {
			if (isset($edge['requires']) === true) {
				$guarded[$name] = ltrim((string)$edge['requires'], '\\');
			}
		}

		ksort($guarded);
		$this->assertSame(['gereed_melden' => RightToWorkGuard::class, 'starten' => RightToWorkGuard::class], $guarded);
		$this->assertTrue(class_exists(RightToWorkGuard::class));

	}//end testOnlyTheRightToWorkGuardIsDeclared()
}//end class
