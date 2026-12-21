<?php

/**
 * The ABP seed audited through the real context indexer and rule engine.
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
 * @spec openspec/specs/abp-aansluiting/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Service\RelatedContextIndexer;
use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * The seeded ADM-003 run is the only ABP finding, the fund-blind UPA rule
 * stays silent on it, and the obligation is a plain stored flag.
 *
 * @spec openspec/specs/abp-aansluiting/spec.md
 */
class NlAbpSeedAuditTest extends TestCase {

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
	 * The seeded rows of one schema.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function seeded(string $schema): array {
		$seed = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-seed.json'), true);

		return array_values(array_filter($seed['components']['objects'], static fn (array $o): bool => ($o['@self']['schema'] ?? '') === $schema));

	}//end seeded()

	/**
	 * Rule ids raised per seeded PayrollRun slug, with the related context
	 * built from the seed the way the audit builds it from the register.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function auditSeededRuns(): array {
		$related = (new RelatedContextIndexer(static fn (string $schema): array => self::seeded($schema)))->build();
		$context = ['jurisdiction' => 'NL', 'related' => $related];

		$raised = [];
		foreach (self::seeded('PayrollRun') as $run) {
			$raised[(string)$run['@self']['slug']] = array_map(static fn ($v): string => $v->ruleId, RuleEngine::evaluate('PayrollRun', $run, $context));
		}

		return $raised;

	}//end auditSeededRuns()

	/**
	 * The ADM-003 run without its own ABP filing is flagged, and the two
	 * ADM-001 runs that have one are not. (The later-seeded posted
	 * 2026-01 ADM-001 run has no ABP filing and is flagged too; that is
	 * reported as spec drift, not pinned here.)
	 *
	 * @spec openspec/specs/abp-aansluiting/spec.md#REQ-ABP-004
	 *
	 * @return void
	 */
	public function testTheSeedReproducesBothBranches(): void {
		$raised = $this->auditSeededRuns();

		$this->assertContains('nl-abp-fund-required', $raised['example-payrollrun-adm003-2026-06']);
		$this->assertNotContains('nl-abp-fund-required', $raised['payrollrun-2026-05']);
		$this->assertNotContains('nl-abp-fund-required', $raised['payrollrun-2026-06']);

	}//end testTheSeedReproducesBothBranches()

	/**
	 * ADM-001's June filing makes the period globally filed, so the
	 * fund-blind UPA rule is silent on the ADM-003 run the ABP rule flags.
	 *
	 * @spec openspec/specs/abp-aansluiting/spec.md#REQ-ABP-003
	 *
	 * @return void
	 */
	public function testTheFundBlindRuleStaysSilentWhereTheAbpRuleFlags(): void {
		$raised = $this->auditSeededRuns()['example-payrollrun-adm003-2026-06'];

		$this->assertContains('nl-abp-fund-required', $raised);
		$this->assertNotContains('nl-upa-monthly-completeness', $raised);

	}//end testTheFundBlindRuleStaysSilentWhereTheAbpRuleFlags()

	/**
	 * The obligation is a boolean the administrator sets, false by default.
	 *
	 * @spec openspec/specs/abp-aansluiting/spec.md#REQ-ABP-001
	 *
	 * @return void
	 */
	public function testTheObligationIsAStoredFlag(): void {
		$property = RegisterSchemaValidator::schema('hrAdministration')['properties']['abpAansluitingsplichtig'];

		$this->assertSame('boolean', $property['type']);
		$this->assertFalse($property['default']);
		$this->assertSame([], RegisterSchemaValidator::errors('hrAdministration', ['administrationId' => 'ADM-009', 'name' => 'Gemeente Test', 'abpAansluitingsplichtig' => true]));
		$this->assertNotSame([], RegisterSchemaValidator::errors('hrAdministration', ['administrationId' => 'ADM-009', 'name' => 'Gemeente Test', 'abpAansluitingsplichtig' => 'ja']));

	}//end testTheObligationIsAStoredFlag()
}//end class
