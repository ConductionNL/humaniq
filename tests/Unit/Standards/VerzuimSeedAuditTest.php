<?php

/**
 * The seeded sick-leave cases through the real rule engine.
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
 * @spec openspec/specs/verzuim-wvp/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use DateTimeImmutable;
use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use PHPUnit\Framework\TestCase;

/**
 * Of the seeded sick-leave cases, as audited on 2026-07-12, only the Devries
 * and Bakker cases raise a milestone-overdue finding, and no case raises a
 * derivation or loondoorbetaling-minimum finding.
 */
class VerzuimSeedAuditTest extends TestCase {

	private const AUDIT_DAY = '2026-07-12';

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
	 * The seeded cases, optionally with every date moved by the distance
	 * between the audit day and today. The overdue check reads the real clock,
	 * so the move puts the cases exactly where they sat on the audit day. The
	 * derivation check recomputes dates from calendar arithmetic and must see
	 * the cases as seeded.
	 *
	 * @param bool $asOfTheAuditDay Whether to move the dates.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function seededCases(bool $asOfTheAuditDay): array {
		$seed = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-seed.json'), true);
		$diff = (new DateTimeImmutable('today'))->diff(new DateTimeImmutable(self::AUDIT_DAY));
		// A date keeps its distance from the clock when it moves the way the clock moved.
		$move = ($diff->invert === 1 ? '+' : '-') . $diff->days . ' days';

		$cases = [];
		foreach ($seed['components']['objects'] as $object) {
			if (($object['@self']['schema'] ?? '') !== 'SickLeaveCase') {
				continue;
			}

			foreach ($object as $field => $value) {
				if ($asOfTheAuditDay === true && is_string($value) === true && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
					$object[$field] = (new DateTimeImmutable($value))->modify($move)->format('Y-m-d');
				}
			}

			$cases[(string)$object['@self']['slug']] = $object;
		}

		return $cases;

	}//end seededCases()

	/**
	 * Only the Devries and Bakker cases are flagged overdue, each once, and no
	 * case trips the derivation or the loondoorbetaling-minimum rule.
	 *
	 * @spec openspec/specs/verzuim-wvp/spec.md
	 *
	 * @return void
	 */
	public function testTheSeededAuditFlagsExactlyTheIntendedVerzuimCases(): void {
		$cases = $this->seededCases(true);
		$this->assertArrayHasKey('sickcase-devries-week7', $cases);
		$this->assertContains('nl-wvp-milestone-overdue', RuleEngine::checkedRuleIds(), 'the rule is live, so silence is a pass');

		$overdue = [];
		foreach ($cases as $slug => $case) {
			foreach (RuleEngine::evaluate('SickLeaveCase', $case, ['jurisdiction' => 'NL']) as $violation) {
				if ($violation->ruleId === 'nl-wvp-milestone-overdue') {
					$overdue[$slug][] = $violation->severity;
				}
			}
		}

		ksort($overdue);
		$this->assertSame(['sickcase-bakker-longterm', 'sickcase-devries-week7'], array_keys($overdue));
		$this->assertCount(1, $overdue['sickcase-devries-week7']);
		$this->assertCount(1, $overdue['sickcase-bakker-longterm']);

		$other = [];
		foreach ($this->seededCases(false) as $slug => $case) {
			foreach (RuleEngine::evaluate('SickLeaveCase', $case, ['jurisdiction' => 'NL']) as $violation) {
				if ($violation->ruleId === 'nl-wvp-milestone-derivation' || $violation->ruleId === 'nl-loondoorbetaling-minimum') {
					$other[] = $slug . ':' . $violation->ruleId;
				}
			}
		}

		$this->assertSame([], $other);

	}//end testTheSeededAuditFlagsExactlyTheIntendedVerzuimCases()

}//end class
