<?php

/**
 * Each capability's new corpus rules load and are enforced by a check.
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
 * @spec openspec/specs/pension-filing-upa-mvp/spec.md
 * @spec openspec/specs/recruiting-applications/spec.md
 * @spec openspec/specs/loonbeslag/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The rule sets the "corpus stays loadable" scenarios name.
 */
class CorpusRulesEnforcedTest extends TestCase {

	/**
	 * Per capability: the corpus file and the rule ids it added.
	 *
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public static function capabilities(): array {
		return [
			'pension-filing-upa-mvp' => ['payroll.json', ['nl-upa-payrollrun-approved', 'nl-upa-monthly-completeness', 'nl-upa-deadline-alert']],
			'recruiting-applications' => ['privacy.json', ['nl-ats-retentie-derivatie', 'nl-ats-retentie-verlopen']],
			'asset-management' => ['labour.json', ['nl-asset-assignment-consistency', 'nl-asset-inname-bij-offboarding']],
			'leave-management' => ['labour.json', ['nl-verlof-saldo-niet-negatief', 'nl-verlof-vervaltermijn', 'nl-verlof-wettelijk-minimum']],
			'mss-team-scope' => ['labour.json', ['nl-mss-manager-consistency']],
			'onboarding-wizard' => ['labour.json', ['nl-onboarding-loonheffingenverklaring', 'nl-onboarding-proeftijd-bewaking', 'nl-onboarding-wid-check']],
			'org-chart-basic' => ['labour.json', ['nl-org-assignment-consistency', 'nl-org-unit-cycle']],
			'payroll-core-schema' => ['payroll.json', ['nl-engine-output-consistency', 'nl-engine-table-version']],
			'loonbeslag' => ['loonbeslag.json', ['nl-loonbeslag-beslagvrije-voet-floor', 'nl-loonbeslag-single-active']],
		];
	}//end capabilities()

	/**
	 * The corpus loads, carries every named rule from its file as a
	 * machine-checkable rule, and the engine enforces each one.
	 *
	 * @param string       $file    The corpus file under lib/Standards/rules.
	 * @param list<string> $ruleIds The rules the capability added.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pension-filing-upa-mvp/spec.md
	 * @spec openspec/specs/recruiting-applications/spec.md
	 * @spec openspec/specs/asset-management/spec.md
	 * @spec openspec/specs/leave-management/spec.md
	 * @spec openspec/specs/mss-team-scope/spec.md
	 * @spec openspec/specs/onboarding-wizard/spec.md
	 * @spec openspec/specs/org-chart-basic/spec.md
	 * @spec openspec/specs/payroll-core-schema/spec.md
	 * @spec openspec/specs/loonbeslag/spec.md
	 */
	#[DataProvider('capabilities')]
	public function testTheNamedRulesAreLoadedAndEnforced(string $file, array $ruleIds): void {
		RuleCatalogue::reset();
		RuleEngine::reset();

		$inFile = array_column(json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/lib/Standards/rules/' . $file), true, 512, JSON_THROW_ON_ERROR)['rules'], 'id');
		$loaded = array_column(RuleCatalogue::machineCheckable(), 'id');
		$enforced = RuleEngine::checkedRuleIds();

		self::assertMatchesRegularExpression('/^\d{4}-\d{2}\.\d+$/', RuleCatalogue::version(), 'the corpus reports its version');

		foreach ($ruleIds as $ruleId) {
			self::assertContains($ruleId, $inFile, $ruleId . ' is declared in ' . $file);
			self::assertContains($ruleId, $loaded, $ruleId . ' loads as machine-checkable');
			self::assertContains($ruleId, $enforced, $ruleId . ' is enforced by a registered check');
		}
	}//end testTheNamedRulesAreLoadedAndEnforced()

}//end class
