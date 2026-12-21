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
use PHPUnit\Framework\TestCase;

/**
 * Tests for the rule corpus integrity.
 *
 * @covers \OCA\Humaniq\Standards\RuleCatalogue
 * @covers \OCA\Humaniq\Standards\RuleEngine
 *
 * @uses \OCA\Humaniq\Standards\Checks\CompChecks
 * @uses \OCA\Humaniq\Standards\Checks\EuUsPayrollChecks
 * @uses \OCA\Humaniq\Standards\Checks\FilingDates
 * @uses \OCA\Humaniq\Standards\Checks\NlAbpChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlAbsenceChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlAdministratieChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlAorChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlAssetChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlAtsChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlAttendanceChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlCaoChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlDgaChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlDocumentChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlDossierRetentionChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlEngineChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlFleetChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlFlexContractChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlGlPostChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlHr21Checks
 * @uses \OCA\Humaniq\Standards\Checks\NlLeaveChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlNetPayChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlOffboardingChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlOnboardingChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlOpeningBalanceChecks
 * @uses \OCA\Humaniq\Standards\Checks\DateWindow
 * @uses \OCA\Humaniq\Standards\Checks\SickPayFloor
 * @uses \OCA\Humaniq\Standards\Checks\EngineInputSnapshot
 * @uses \OCA\Humaniq\Standards\Checks\NlEmployeeDocumentChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlThirtyPercentRulingChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlPayslipWithholdingChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlPayslipStatementChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlOrgChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlPayrollChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlPensionFilingChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlPerformanceChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlRetroChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlRosterChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlSignalChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlSinglePersonChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlStagiairChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlThirdPartyChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlTravelExpenseChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlUitzendChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlWageGarnishmentChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlWageTaxFilingChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlWkrChecks
 * @uses \OCA\Humaniq\Standards\Checks\NlWntChecks
 * @uses \OCA\Humaniq\Standards\Checks\SickCaseClock
 * @uses \OCA\Humaniq\Standards\Checks\WorkingTimeRules
 * @uses \OCA\Humaniq\Standards\Checks\PayrollSampleFields
 * @uses \OCA\Humaniq\Standards\Checks\RetroRecompute
 * @uses \OCA\Humaniq\Standards\RuleCatalogue
 * @uses \OCA\Humaniq\Standards\TableCheckEvaluator
 * @uses \OCA\Humaniq\Standards\TableCheckRegistry
 * @uses \OCA\Humaniq\Standards\Violation
 * @uses   \OCA\Humaniq\Standards\Checks\WorkingTimeRules
 * @uses   \OCA\Humaniq\Support\RoundsToCents
 * @uses   \OCA\Humaniq\Support\ChecksFilingDeadlines
 */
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
