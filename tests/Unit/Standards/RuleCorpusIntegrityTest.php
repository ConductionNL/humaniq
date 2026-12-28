<?php

/**
 * Unit tests for the rule corpus: it loads whole, carries a well-formed version
 * and enforces the Arbeidstijdenwet and offboarding rules with data-only formula
 * constants.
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
 * @spec openspec/specs/time-attendance/spec.md
 * @spec openspec/specs/offboarding-wizard/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the rule corpus integrity.
 */
#[CoversClass(\OCA\Humaniq\Standards\RuleCatalogue::class)]
#[CoversClass(\OCA\Humaniq\Standards\RuleEngine::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\CompChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\EuUsPayrollChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\FilingDates::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAbpChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAbsenceChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAdministratieChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAorChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAssetChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAtsChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAttendanceChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlCaoChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlDgaChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlDocumentChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlDossierRetentionChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlEngineChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlFleetChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlFlexContractChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlGlPostChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlHr21Checks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlLeaveChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlNetPayChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlOffboardingChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlOnboardingChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlOpeningBalanceChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\DateWindow::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\SickPayFloor::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\EngineInputSnapshot::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlEmployeeDocumentChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlThirtyPercentRulingChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlPayslipWithholdingChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlPayslipStatementChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlOrgChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlPayrollChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlPensionFilingChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlPerformanceChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlRetroChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlRosterChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlSignalChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlSinglePersonChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlStagiairChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlThirdPartyChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlTravelExpenseChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlUitzendChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlWageGarnishmentChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlWageTaxFilingChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlWkrChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlWntChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\SickCaseClock::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\WorkingTimeRules::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\PayrollSampleFields::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\RetroRecompute::class)]
#[UsesClass(\OCA\Humaniq\Standards\RuleCatalogue::class)]
#[UsesClass(\OCA\Humaniq\Standards\TableCheckEvaluator::class)]
#[UsesClass(\OCA\Humaniq\Standards\TableCheckRegistry::class)]
#[UsesClass(\OCA\Humaniq\Standards\Violation::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\WorkingTimeRules::class)]
#[UsesClass(\OCA\Humaniq\Support\RoundsToCents::class)]
#[UsesClass(\OCA\Humaniq\Support\ChecksFilingDeadlines::class)]
final class RuleCorpusIntegrityTest extends TestCase {

	/**
	 * Every rule entry in every corpus file survives the loader.
	 *
	 * @return void
	 */
	public function testEveryCorpusEntryLoadsWithoutBeingSkipped(): void {
		$raw = 0;
		foreach (glob(__DIR__ . '/../../../lib/Standards/rules/*.json') ?: [] as $file) {
			$decoded = json_decode((string)file_get_contents($file), true);
			$this->assertIsArray($decoded, basename($file) . ' is valid JSON');
			$raw += count($decoded['rules'] ?? []);
		}

		$this->assertGreaterThan(0, $raw);
		$this->assertSame($raw, RuleCatalogue::count());
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}\.\d+$/', RuleCatalogue::version());
	}//end testEveryCorpusEntryLoadsWithoutBeingSkipped()

	/**
	 * The three Arbeidstijdenwet rules and the four offboarding rules are enforced.
	 *
	 * @return void
	 */
	public function testTheAtwAndOffboardingRulesAreEnforced(): void {
		$ids = [
			'nl-atw-dagelijkse-rust',
			'nl-atw-max-werkdag',
			'nl-atw-pauze',
			'nl-offboarding-transitievergoeding',
			'nl-offboarding-verlofsaldo-uitbetaling',
			'nl-offboarding-getuigschrift',
			'nl-offboarding-einddatum-consistentie',
		];
		$catalogue = array_column(RuleCatalogue::all(), 'id');
		$enforced  = RuleEngine::checkedRuleIds();
		foreach ($ids as $id) {
			$this->assertContains($id, $catalogue, $id . ' is in the corpus');
			$this->assertContains($id, $enforced, $id . ' has a check provider predicate');
		}
	}//end testTheAtwAndOffboardingRulesAreEnforced()

	/**
	 * The transitievergoeding formula constants are corpus data.
	 *
	 * @return void
	 */
	public function testTransitievergoedingConstantsAreCorpusData(): void {
		$rule = null;
		foreach (RuleCatalogue::all() as $candidate) {
			if ($candidate['id'] === 'nl-offboarding-transitievergoeding') {
				$rule = $candidate;
			}
		}

		$this->assertNotNull($rule);
		$params = $rule['parameters'];
		$this->assertSame('1/3', $params['wageFractionPerServiceYear']);
		$this->assertIsInt($params['capEur']);
		$this->assertNotSame('', $params['capAlternative']);
		$this->assertSame(['opzegging-werkgever', 'einde-contract'], $params['dismissalInitiatedReasons']);
		// The cap is read from the corpus, never hardcoded in PHP.
		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../../lib')) as $file) {
			if ($file->getExtension() === 'php') {
				$this->assertStringNotContainsString((string)$params['capEur'], (string)file_get_contents($file->getPathname()), $file->getFilename());
			}
		}
	}//end testTransitievergoedingConstantsAreCorpusData()

}//end class
