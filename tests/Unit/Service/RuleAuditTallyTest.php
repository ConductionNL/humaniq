<?php

/**
 * Unit tests for RuleAuditTally, the counters behind the rule-audit report.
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
 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RuleAuditTally;
use OCA\Humaniq\Standards\Violation;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RuleAuditTally.
 */
class RuleAuditTallyTest extends TestCase {

	/**
	 * A violation of a rule.
	 *
	 * @param string $ruleId   The rule id.
	 * @param string $severity The severity.
	 *
	 * @return Violation
	 */
	private static function violation(string $ruleId, string $severity='mandatory'): Violation {
		return new Violation($ruleId, $severity, 'source', 'statement');
	}//end violation()

	/**
	 * The header is kept and an empty audit reports zeros.
	 *
	 * @return void
	 */
	public function testAnEmptyAuditKeepsTheHeader(): void {
		self::assertSame(
			[
				'version' => '2026-07.9',
				'types' => [],
				'objectsChecked' => 0,
				'objectsCompliant' => 0,
				'objectsWithViolations' => 0,
				'violationsBySeverity' => ['mandatory' => 0, 'conditional' => 0, 'recommended' => 0],
				'topViolatedRules' => [],
			],
			(new RuleAuditTally(['version' => '2026-07.9']))->report()
		);
	}//end testAnEmptyAuditKeepsTheHeader()

	/**
	 * Objects are counted per type and overall, compliant or with violations.
	 *
	 * @return void
	 */
	public function testObjectsAreCountedPerTypeAndOverall(): void {
		$tally = new RuleAuditTally([]);
		$tally->startType('Employee');
		$tally->record('Employee', []);
		$tally->record('Employee', [self::violation('nl-a'), self::violation('nl-b', 'recommended')]);
		$tally->startType('Payslip');
		$tally->record('Payslip', [self::violation('nl-a', 'conditional')]);

		$report = $tally->report();
		self::assertSame(['checked' => 2, 'compliant' => 1, 'withViolations' => 1, 'violations' => 2], $report['types']['Employee']);
		self::assertSame(['checked' => 1, 'compliant' => 0, 'withViolations' => 1, 'violations' => 1], $report['types']['Payslip']);
		self::assertSame(3, $report['objectsChecked']);
		self::assertSame(1, $report['objectsCompliant']);
		self::assertSame(2, $report['objectsWithViolations']);
		self::assertSame(['mandatory' => 1, 'conditional' => 1, 'recommended' => 1], $report['violationsBySeverity']);
	}//end testObjectsAreCountedPerTypeAndOverall()

	/**
	 * The top list is sorted by count, highest first, and holds at most fifteen rules.
	 *
	 * @return void
	 */
	public function testTheTopListIsSortedAndCappedAtFifteen(): void {
		$tally = new RuleAuditTally([]);
		$tally->startType('Employee');
		$violations = [];
		for ($i = 1; $i <= 17; $i++) {
			$violations[] = self::violation('rule-' . $i);
		}

		$violations[] = self::violation('rule-9');
		$violations[] = self::violation('rule-9');
		$violations[] = self::violation('rule-4');
		$tally->record('Employee', $violations);

		$top = $tally->report()['topViolatedRules'];
		self::assertCount(15, $top);
		self::assertSame(['ruleId' => 'rule-9', 'count' => 3], $top[0]);
		self::assertSame(['ruleId' => 'rule-4', 'count' => 2], $top[1]);
		self::assertSame(1, $top[14]['count']);
	}//end testTheTopListIsSortedAndCappedAtFifteen()
}//end class
