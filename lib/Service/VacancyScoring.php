<?php

/**
 * Vacancy Scoring
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Scores one candidate against a vacancy's requirements, split out of
 * `VacancyMatchService`, which finds and ranks the candidates.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/candidate-assessment/spec.md#REQ-CAS-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * The match score of one candidate: education, experience and the competence pools.
 *
 * @spec openspec/specs/candidate-assessment/spec.md#REQ-CAS-002
 */
class VacancyScoring {

	private const EDUCATION_POINTS = 25.0;
	private const EXPERIENCE_POINTS = 25.0;
	private const REQUIRED_POINTS = 40.0;
	private const PREFERRED_POINTS = 10.0;

	/**
	 * The points pool of each competence part.
	 *
	 * @var array<string, float>
	 */
	private const POOLS = [
		'required' => self::REQUIRED_POINTS,
		'preferred' => self::PREFERRED_POINTS,
	];

	/**
	 * Score one candidate.
	 *
	 * @param array{education: ?int, experience: ?float, required: list<string>, preferred: list<string>} $requirements The vacancy's requirements.
	 * @param MatchCandidate                                                                                 $candidate    The candidate: education level and years (null when unknown).
	 * @param list<string>                                                                                   $held         The competence codes the candidate holds.
	 *
	 * @return array{total: int, points: array{education: float, experience: float, required: float, preferred: float}, missing: list<string>}
	 *
	 * @spec openspec/specs/candidate-assessment/spec.md#REQ-CAS-002
	 */
	public function score(array $requirements, MatchCandidate $candidate, array $held): array {
		$scoring = new CandidateScoring();
		$scoring->requirements = $requirements;
		$scoring->candidate = $candidate;
		$scoring->held = $held;
		$points = $this->points(scoring: $scoring);

		return [
			'total' => (int)round($points['education'] + $points['experience'] + $points['required'] + $points['preferred']),
			'points' => $points,
			'missing' => $scoring->missing,
		];
	}//end score()

	/**
	 * The points per part, collecting what is missing in this order:
	 * education, experience, required and preferred competences.
	 *
	 * @param CandidateScoring $scoring The candidate being scored.
	 *
	 * @return array{education: float, experience: float, required: float, preferred: float}
	 */
	private function points(CandidateScoring $scoring): array {
		return [
			'education' => ($scoring->requirements['education'] === null ? self::EDUCATION_POINTS : $this->educationPoints(scoring: $scoring)),
			'experience' => (($scoring->requirements['experience'] !== null && $scoring->requirements['experience'] > 0.0) ? $this->experiencePoints(scoring: $scoring) : self::EXPERIENCE_POINTS),
			'required' => $this->share(scoring: $scoring, part: 'required'),
			'preferred' => $this->share(scoring: $scoring, part: 'preferred'),
		];
	}//end points()

	/**
	 * Education points: all or nothing against the minimum.
	 *
	 * @param CandidateScoring $scoring The candidate being scored, against a vacancy with a minimum level; collects what is missing.
	 *
	 * @return float
	 */
	private function educationPoints(CandidateScoring $scoring): float {
		$minimum = (int)$scoring->requirements['education'];
		$level = $scoring->candidate->educationLevel;
		if ($level === null) {
			$scoring->missing[] = 'education unknown';
			return 0.0;
		}

		if ($level >= $minimum) {
			return self::EDUCATION_POINTS;
		}

		$scoring->missing[] = 'education level ' . $minimum;
		return 0.0;
	}//end educationPoints()

	/**
	 * Experience points: pro rata up to the minimum.
	 *
	 * @param CandidateScoring $scoring The candidate being scored, against a vacancy with a minimum above zero; collects what is missing.
	 *
	 * @return float
	 */
	private function experiencePoints(CandidateScoring $scoring): float {
		$minimum = (float)$scoring->requirements['experience'];
		$years = $scoring->candidate->experienceYears;
		if ($years === null) {
			$scoring->missing[] = 'experience unknown';
			return 0.0;
		}

		if ($years < $minimum) {
			$scoring->missing[] = $minimum . ' years of experience';
		}

		return round(self::EXPERIENCE_POINTS * min(1.0, $years / $minimum), 1);
	}//end experiencePoints()

	/**
	 * A pool of points shared equally over the codes a part asks for, earned
	 * per code held; in full when the part asks for none.
	 *
	 * @param CandidateScoring $scoring The candidate being scored; collects what is missing.
	 * @param string           $part    `required` or `preferred`.
	 *
	 * @return float
	 */
	private function share(CandidateScoring $scoring, string $part): float {
		if ($scoring->requirements[$part] === []) {
			return self::POOLS[$part];
		}

		return round($this->earned(scoring: $scoring, part: $part), 1);
	}//end share()

	/**
	 * The points earned of a part's pool, one equal share per code held; a
	 * code not held is missing.
	 *
	 * @param CandidateScoring $scoring The candidate being scored; collects what is missing.
	 * @param string           $part    `required` or `preferred`, asking for at least one code.
	 *
	 * @return float
	 */
	private function earned(CandidateScoring $scoring, string $part): float {
		$pool = self::POOLS[$part];
		$codes = $scoring->requirements[$part];
		$earned = 0.0;
		foreach ($codes as $code) {
			if (in_array($code, $scoring->held, true) === true) {
				$earned += ($pool / count($codes));
				continue;
			}

			$scoring->missing[] = $code;
		}

		return $earned;
	}//end earned()

}//end class
