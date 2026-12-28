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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the seeded performance reviews under the rule audit.
 */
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
