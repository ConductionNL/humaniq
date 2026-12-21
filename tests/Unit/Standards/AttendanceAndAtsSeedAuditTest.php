<?php

/**
 * The attendance, recruiting and review seed rows through the real rule engine.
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
 * @spec openspec/specs/recruiting-applications/spec.md
 * @spec openspec/specs/performance-reviews/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use PHPUnit\Framework\TestCase;

/**
 * The compliant seeded working day raises no ATW finding, and the seeded
 * applications raise exactly the one expired-retention finding, and the
 * seeded reviews exactly the one dossier finding.
 */
class AttendanceAndAtsSeedAuditTest extends TestCase {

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
	 * The seeded rows of one schema, keyed by slug.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function seeded(string $schema): array {
		$seed = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-seed.json'), true);
		$rows = [];
		foreach ($seed['components']['objects'] as $object) {
			if (($object['@self']['schema'] ?? '') === $schema) {
				$rows[(string)$object['@self']['slug']] = $object;
			}
		}

		return $rows;

	}//end seeded()

	/**
	 * The seeded closed day of 8.5 hours with a 30-minute break and no
	 * neighbouring day within eleven hours raises no ATW finding.
	 *
	 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
	 *
	 * @return void
	 */
	public function testTheCompliantSeededDayPassesClean(): void {
		$records = $this->seeded('AttendanceRecord');
		$this->assertArrayHasKey('attendance-jansen-0709', $records);

		// The daily-rest index the audit builds from every AttendanceRecord.
		$index = [];
		foreach ($records as $record) {
			$index[(string)$record['employeeId']][(string)$record['date']] = ['clockIn' => $record['clockIn'] ?? null, 'clockOut' => $record['clockOut'] ?? null];
		}

		$context = ['jurisdiction' => 'NL', 'attendance' => ['clockByEmployeeDate' => $index]];
		$ruleIds = array_map(static fn ($v): string => $v->ruleId, RuleEngine::evaluate('AttendanceRecord', $records['attendance-jansen-0709'], $context));

		$this->assertSame([], array_values(array_filter($ruleIds, static fn (string $id): bool => str_starts_with($id, 'nl-atw-'))));
		$this->assertContains('nl-atw-dagelijkse-rust', RuleEngine::checkedRuleIds(), 'the ATW rules are live, so silence is a pass');

	}//end testTheCompliantSeededDayPassesClean()

	/**
	 * Of all seeded applications only the rejected one past its four-week
	 * retention is flagged, as mandatory, and no derivation is wrong.
	 *
	 * @spec openspec/specs/recruiting-applications/spec.md
	 *
	 * @return void
	 */
	public function testOnlyTheExpiredRejectedApplicationIsFlagged(): void {
		$expired = [];
		$derivation = [];
		foreach ($this->seeded('job-application') as $slug => $application) {
			foreach (RuleEngine::evaluate('job-application', $application, ['jurisdiction' => 'NL']) as $violation) {
				if ($violation->ruleId === 'nl-ats-retentie-verlopen') {
					$expired[] = [$slug, $violation->severity];
				}

				if ($violation->ruleId === 'nl-ats-retentie-derivatie') {
					$derivation[] = $slug;
				}
			}
		}

		$this->assertSame([['application-voorbeeld-afgewezen', 'mandatory']], $expired);
		$this->assertSame([], $derivation);

	}//end testOnlyTheExpiredRejectedApplicationIsFlagged()

	/**
	 * The seeded review finalised without a rating is the one dossier
	 * finding; the complete seeded review raises none.
	 *
	 * @spec openspec/specs/performance-reviews/spec.md
	 *
	 * @return void
	 */
	public function testOnlyTheReviewWithoutARatingIsFlagged(): void {
		$flagged = [];
		$reviews = $this->seeded('PerformanceReview');
		$this->assertArrayHasKey('review-jansen-2026', $reviews);
		foreach ($reviews as $slug => $review) {
			foreach (RuleEngine::evaluate('PerformanceReview', $review, ['jurisdiction' => 'NL']) as $violation) {
				if ($violation->ruleId === 'nl-performance-dossiervorming') {
					$flagged[] = $slug;
				}
			}
		}

		$this->assertSame(['review-visser-2026'], $flagged);

	}//end testOnlyTheReviewWithoutARatingIsFlagged()
}//end class
