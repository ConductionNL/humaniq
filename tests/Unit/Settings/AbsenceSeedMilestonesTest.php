<?php

/**
 * The absence seed objects keep their milestones consistent with the WVP rules.
 *
 * The long-term sick case and the July leave request feed the absence widgets
 * and the open-cases werkvoorraad. The audit finds no violation on them as long
 * as the due dates follow the first sick day and every milestone is done before
 * it is due, so this reads the seed and checks exactly that.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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
 * @spec openspec/specs/verzuim-analytics-widgets/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the seeded long-term sick case and the approved leave request.
 */
class AbsenceSeedMilestonesTest extends TestCase {

	/**
	 * One seed object by its slug, from the register fragments.
	 *
	 * @param string $slug The seed object's slug.
	 *
	 * @return array<string, mixed>
	 */
	private function seed(string $slug): array {
		foreach (glob(dirname(__DIR__, 3) . '/lib/Settings/{register.d,demo.d}/*.json', GLOB_BRACE) ?: [] as $file) {
			$fragment = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
			foreach (($fragment['components']['objects'] ?? []) as $object) {
				if (($object['@self']['slug'] ?? null) === $slug) {
					return $object;
				}
			}
		}

		self::fail('The seed object ' . $slug . ' is missing.');
	}//end seed()

	/**
	 * The date a number of weeks after the first sick day.
	 *
	 * @param string $firstSickDay The first sick day, Y-m-d.
	 * @param int    $weeks        The number of weeks to add.
	 *
	 * @return string Y-m-d
	 */
	private function weeksAfter(string $firstSickDay, int $weeks): string {
		return (new DateTimeImmutable($firstSickDay))->modify('+' . $weeks . ' weeks')->format('Y-m-d');
	}//end weeksAfter()

	/**
	 * Verzuim-analytics-widgets "No new audit violations from the seeds": the degroot case's due dates are
	 * the first sick day plus 6, 8, 42 and 52 weeks, and each milestone is done before it is due.
	 *
	 * @spec openspec/specs/verzuim-analytics-widgets/spec.md
	 *
	 * @return void
	 */
	public function testTheLongTermCaseDerivesAndMeetsEveryMilestone(): void {
		$case = $this->seed('sickcase-degroot-wvp42');

		self::assertSame('gemeld', $case['status']);
		$weeks = [
			'probleemanalyse'     => 6,
			'planVanAanpak'       => 8,
			'uwv42WeekMelding'    => 42,
			'eerstejaarsevaluatie' => 52,
		];
		foreach ($weeks as $milestone => $offset) {
			$due  = (string) $case[$milestone . 'Due'];
			$done = (string) $case[$milestone . 'Done'];
			self::assertSame($this->weeksAfter((string) $case['firstSickDay'], $offset), $due, $milestone . ' is due ' . $offset . ' weeks after the first sick day');
			self::assertLessThanOrEqual($due, $done, $milestone . ' is done before it is due');
		}
	}//end testTheLongTermCaseDerivesAndMeetsEveryMilestone()

	/**
	 * The long-term case is the only seeded open case past the 42-week horizon: a case that
	 * first reported sick 294 days before a mid-2026 date has crossed it, the recent one has not.
	 *
	 * @spec openspec/specs/verzuim-analytics-widgets/spec.md
	 *
	 * @return void
	 */
	public function testOnlyTheLongTermCaseIsPastTheHorizon(): void {
		$cutoff = new DateTimeImmutable('2026-06-01');
		$cutoff = $cutoff->modify('-294 days');

		self::assertLessThanOrEqual($cutoff->format('Y-m-d'), (string) $this->seed('sickcase-degroot-wvp42')['firstSickDay']);
		self::assertGreaterThan($cutoff->format('Y-m-d'), (string) $this->seed('sickcase-devries-week7')['firstSickDay']);
	}//end testOnlyTheLongTermCaseIsPastTheHorizon()

	/**
	 * The July leave request is approved, carries its hours and its approver, and has no manager scope
	 * stamped on it, so no leave or organisation check has anything to fire on.
	 *
	 * @spec openspec/specs/verzuim-analytics-widgets/spec.md
	 *
	 * @return void
	 */
	public function testTheJulyLeaveRequestIsApprovedWithHours(): void {
		$leave = $this->seed('leave-jansen-juli');

		self::assertSame('approved', $leave['status']);
		self::assertSame(16, $leave['hours']);
		self::assertSame('2026-07-16', $leave['startDate']);
		self::assertNotEmpty($leave['approvedBy']);
		self::assertNotEmpty($leave['approvedAt']);
		self::assertArrayNotHasKey('managerUserId', $leave);

		$submitted = $this->seed('leave-jansen-zomer');
		self::assertSame('submitted', $submitted['status']);
		self::assertSame(80, $submitted['hours']);
	}//end testTheJulyLeaveRequestIsApprovedWithHours()
}//end class
