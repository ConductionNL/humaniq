<?php

/**
 * Unit tests for the seeded performance reviews run through the rule audit: the
 * one review without a rating carries exactly one dossier finding, the complete
 * one carries none, and no other rule fires on either.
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
 * @spec openspec/specs/performance-reviews/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Standards\RuleEngine;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the seeded performance reviews under the rule audit.
 *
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
final class PerformanceReviewSeedAuditTest extends TestCase {

	/**
	 * Visser carries exactly the dossier finding, Jansen carries nothing.
	 *
	 * @return void
	 */
	public function testEachSeededReviewCarriesExactlyTheIntendedViolations(): void {
		$seed = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-seed.json'), true);
		$byReview = [];
		foreach ($seed['components']['objects'] as $object) {
			if (($object['@self']['schema'] ?? '') !== 'PerformanceReview') {
				continue;
			}

			$ids = array_map(
				static fn ($violation): string => $violation->ruleId,
				RuleEngine::evaluate('PerformanceReview', $object, ['jurisdiction' => 'NL'])
			);
			$byReview[(string)$object['@self']['slug']] = array_values($ids);
		}

		$this->assertSame(['nl-performance-dossiervorming'], $byReview['review-visser-2026']);
		$this->assertSame([], $byReview['review-jansen-2026']);
		foreach ($byReview as $slug => $ids) {
			$this->assertSame([], array_values(array_diff($ids, ['nl-performance-dossiervorming'])), $slug . ' raises no other rule');
		}
	}//end testEachSeededReviewCarriesExactlyTheIntendedViolations()

}//end class
