<?php

/**
 * CandidateScoring unit tests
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
use PHPUnit\Framework\TestCase;

/**
 * A candidate scoring starts with empty requirements and each one keeps its own values.
 *
 * @covers \OCA\Humaniq\Service\CandidateScoring
 */
class CandidateScoringTest extends TestCase {

	/**
	 * A new scoring has no requirements, no held and no missing competences.
	 *
	 * @return void
	 */
	public function testANewScoringIsEmpty(): void {
		$scoring = new CandidateScoring();

		$this->assertSame(['education' => null, 'experience' => null, 'required' => [], 'preferred' => []], $scoring->requirements);
		$this->assertSame([], $scoring->held);
		$this->assertSame([], $scoring->missing);
	}//end testANewScoringIsEmpty()

	/**
	 * What is set on a scoring is read back, and two scorings do not share state.
	 *
	 * @return void
	 */
	public function testEachScoringKeepsItsOwnValues(): void {
		$candidate       = new MatchCandidate();
		$candidate->kind = 'applicant';
		$candidate->id   = 'app-1';

		$scoring               = new CandidateScoring();
		$scoring->candidate    = $candidate;
		$scoring->requirements = ['education' => 5, 'experience' => 2.5, 'required' => ['php'], 'preferred' => ['vue']];
		$scoring->held         = ['php'];
		$scoring->missing[]    = 'vue';

		$other = new CandidateScoring();

		$this->assertSame($candidate, $scoring->candidate);
		$this->assertSame(['education' => 5, 'experience' => 2.5, 'required' => ['php'], 'preferred' => ['vue']], $scoring->requirements);
		$this->assertSame(['php'], $scoring->held);
		$this->assertSame(['vue'], $scoring->missing);
		$this->assertSame([], $other->held);
		$this->assertSame([], $other->missing);
		$this->assertSame([], $other->requirements['required']);
	}//end testEachScoringKeepsItsOwnValues()
}//end class
