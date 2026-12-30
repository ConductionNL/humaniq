<?php

/**
 * Unit tests for VacancyScoring.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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
 * @spec openspec/specs/candidate-assessment/spec.md#REQ-CAS-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CandidateScoring;
use OCA\Humaniq\Service\MatchCandidate;
use OCA\Humaniq\Service\VacancyScoring;
use PHPUnit\Framework\TestCase;

/**
 * A candidate earns points for each part of the requirements and is told what is missing.
 *
 * @spec openspec/specs/candidate-assessment/spec.md#REQ-CAS-002
 */
class VacancyScoringTest extends TestCase {

	/**
	 * With nothing required, every part scores in full.
	 *
	 * @return void
	 */
	public function testNothingRequiredScoresOneHundred(): void {
		$scoring = new CandidateScoring();
		$scoring->candidate = new MatchCandidate();
		$result = (new VacancyScoring())->score(scoring: $scoring);

		$this->assertSame(100, $result['total']);
		$this->assertSame([], $result['missing']);
	}//end testNothingRequiredScoresOneHundred()

	/**
	 * Unknown education and experience score zero and are named.
	 *
	 * @return void
	 */
	public function testUnknownEducationAndExperienceScoreZero(): void {
		$scoring = new CandidateScoring();
		$scoring->requirements = ['education' => 5, 'experience' => 3.0, 'required' => ['a'], 'preferred' => []];
		$scoring->candidate = new MatchCandidate();
		$scoring->held = ['a'];
		$result = (new VacancyScoring())->score(scoring: $scoring);

		$this->assertSame(0.0, $result['points']['education']);
		$this->assertSame(0.0, $result['points']['experience']);
		$this->assertSame(40.0, $result['points']['required']);
		$this->assertSame(['education unknown', 'experience unknown'], $result['missing']);
	}//end testUnknownEducationAndExperienceScoreZero()

}//end class
