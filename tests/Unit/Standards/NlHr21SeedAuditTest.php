<?php

/**
 * The HR21 seed through the real rule engine, and the menu placement.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Standards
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
 * @spec openspec/specs/functiehuis-hr21/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use PHPUnit\Framework\TestCase;

/**
 * Auditing the seeded contracts flags exactly the one mismatched schaal, the
 * unlinked population stays silent, and Normfuncties sits under People.
 *
 * @spec openspec/specs/functiehuis-hr21/spec.md
 */
class NlHr21SeedAuditTest extends TestCase {

	private const ROOT = __DIR__ . '/../../../';

	private const RULE = 'nl-hr21-schaal-consistentie';

	/**
	 * @return void
	 */
	protected function setUp(): void {
		RuleEngine::reset();
		RuleCatalogue::reset();

	}//end setUp()

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		RuleEngine::reset();
		RuleCatalogue::reset();

	}//end tearDown()

	/**
	 * The seeded objects of one schema, keyed by slug.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function seeded(string $schema): array {
		$objects = [];
		foreach (['register.d', 'demo.d'] as $directory) {
			$seed = json_decode((string)file_get_contents(self::ROOT . 'lib/Settings/' . $directory . '/hr-seed.json'), true);
			$objects = array_merge($objects, $seed['components']['objects']);
		}

		$rows = [];
		foreach ($objects as $object) {
			if (($object['@self']['schema'] ?? '') === $schema) {
				$rows[(string)$object['@self']['slug']] = $object;
			}
		}

		return $rows;

	}//end seeded()

	/**
	 * The slugs of the seeded contracts the schaal rule flags.
	 *
	 * @param array<string, array<string, mixed>> $contracts The contracts to audit.
	 *
	 * @return array<int, string>
	 */
	private function flagged(array $contracts): array {
		$normfuncties = [];
		foreach ($this->seeded('Normfunctie') as $slug => $row) {
			$normfuncties[$slug] = ['caoSchaal' => $row['caoSchaal'] ?? null, 'caoSchaalVerified' => $row['caoSchaalVerified'] ?? false];
		}

		$context = ['hr21' => ['normfunctiesById' => $normfuncties]];
		$flagged = [];
		foreach ($contracts as $slug => $contract) {
			if (is_string($contract['normfunctieId'] ?? null) === true) {
				$contract['normfunctieId'] = preg_replace('/^@ref:/', '', $contract['normfunctieId']);
			}

			foreach (RuleEngine::evaluate('EmploymentContract', $contract, $context) as $violation) {
				if ($violation->ruleId === self::RULE) {
					$flagged[] = $slug;
				}
			}
		}

		return $flagged;

	}//end flagged()

	/**
	 * Of the two seeded linked contracts only the mismatched one is flagged.
	 *
	 * @spec openspec/specs/functiehuis-hr21/spec.md#REQ-HR21-005
	 *
	 * @return void
	 */
	public function testTheSeedReproducesExactlyOneViolation(): void {
		$linked = array_filter($this->seeded('EmploymentContract'), static fn (array $c): bool => ($c['normfunctieId'] ?? null) !== null);

		$this->assertCount(2, $linked, 'two seeded contracts carry a normfunctie');
		$this->assertSame(['contract-hr21-jansen-schaal-mismatch'], $this->flagged($linked));

	}//end testTheSeedReproducesExactlyOneViolation()

	/**
	 * Every other seeded contract has no normfunctie and is never flagged.
	 *
	 * @spec openspec/specs/functiehuis-hr21/spec.md#REQ-HR21-005
	 *
	 * @return void
	 */
	public function testThePreExistingContractPopulationStaysSilent(): void {
		$unlinked = array_filter($this->seeded('EmploymentContract'), static fn (array $c): bool => ($c['normfunctieId'] ?? null) === null);

		$this->assertGreaterThan(5, count($unlinked));
		$this->assertSame([], $this->flagged($unlinked));

	}//end testThePreExistingContractPopulationStaysSilent()

	/**
	 * Normfuncties is a sub-page of the existing People group, not a new
	 * top-level entry.
	 *
	 * @spec openspec/specs/functiehuis-hr21/spec.md#REQ-HR21-004
	 *
	 * @return void
	 */
	public function testNormfunctiesSitUnderPeople(): void {
		$menu = json_decode((string)file_get_contents(self::ROOT . 'src/manifest.effective.json'), true)['menu'];

		$parents = [];
		foreach ($menu as $entry) {
			$this->assertNotSame('Normfuncties', $entry['id'] ?? null, 'no new top-level entry');
			foreach (($entry['children'] ?? []) as $child) {
				if (($child['id'] ?? null) === 'Normfuncties') {
					$parents[] = $entry['id'];
				}
			}
		}

		$this->assertSame(['EmployeesGroup'], $parents);

	}//end testNormfunctiesSitUnderPeople()
}//end class
