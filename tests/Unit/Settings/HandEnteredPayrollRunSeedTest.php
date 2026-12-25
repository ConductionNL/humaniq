<?php

/**
 * The hand-entered seeded payroll runs sit outside the engine contract.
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
 * @spec openspec/specs/payroll-core-schema/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * Every seeded PayrollRun validates with no engine stamp, and no engine
 * rule raises a finding on it.
 *
 * @spec openspec/specs/payroll-core-schema/spec.md
 */
class HandEnteredPayrollRunSeedTest extends TestCase {

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		RuleEngine::reset();
		RuleCatalogue::reset();

	}//end tearDown()

	/**
	 * The seeded runs validate with a null calculatedAt and engineVersion,
	 * and the engine rules leave them alone.
	 *
	 * @return void
	 */
	public function testTheSeededRunsAreUntouchedByTheEngineContract(): void {
		$seed = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-seed.json'), true);
		$runs = array_filter($seed['components']['objects'], static fn (array $o): bool => ($o['@self']['schema'] ?? '') === 'PayrollRun');
		$this->assertNotEmpty($runs);

		foreach ($runs as $object) {
			$slug = (string)$object['@self']['slug'];
			$run = $object;
			unset($run['@self'], $run['_note']);

			$this->assertNull($run['calculatedAt'] ?? null, $slug);
			$this->assertNull($run['engineVersion'] ?? null, $slug);
			$this->assertSame([], RegisterSchemaValidator::errors('PayrollRun', $run), $slug . ' validates');

			$engine = array_filter(
				RuleEngine::evaluate('PayrollRun', $run, ['jurisdiction' => 'NL']),
				static fn ($v): bool => str_starts_with($v->ruleId, 'nl-engine-')
			);
			$this->assertSame([], array_values($engine), $slug . ' raises no engine finding');
		}

	}//end testTheSeededRunsAreUntouchedByTheEngineContract()
}//end class
