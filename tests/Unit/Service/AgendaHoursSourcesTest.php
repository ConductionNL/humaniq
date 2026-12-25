<?php

/**
 * Unit tests for AgendaHoursSources, which blanks out people the caller may not see in the agenda's hour sources.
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
 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-008
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AgendaHoursSources;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AgendaHoursSources.
 */
class AgendaHoursSourcesTest extends TestCase {

	/**
	 * Secondments of people outside the visible set are dropped and the list is reindexed.
	 *
	 * @return void
	 */
	public function testSecondmentsOfUnseenPeopleAreDropped(): void {
		$sources = (new AgendaHoursSources(['emp-1', 'emp-3']))->trim(
			['secondments' => [['employeeId' => 'emp-2'], ['employeeId' => ' emp-3 '], ['employeeId' => 'emp-1'], []], 'other' => ['kept']]
		);

		self::assertSame([['employeeId' => ' emp-3 '], ['employeeId' => 'emp-1']], $sources['secondments']);
		self::assertSame(['kept'], $sources['other']);
		self::assertSame([], $sources['interviews']);
	}//end testSecondmentsOfUnseenPeopleAreDropped()

	/**
	 * An interview stays, but every participant the caller may not see is blanked or removed.
	 *
	 * @return void
	 */
	public function testUnseenInterviewParticipantsAreBlanked(): void {
		$sources = (new AgendaHoursSources(['emp-1']))->trim(
			[
				'interviews' => [
					['id' => 'i-1', 'employeeId' => 'emp-1', 'interviewerId' => 'emp-9', 'participantId' => 'emp-8', 'interviewerIds' => ['emp-9', 'emp-1', ' emp-1 ', 'emp-7']],
					['id' => 'i-2', 'interviewerIds' => 'not-a-list'],
				],
			]
		);

		self::assertSame(
			[
				['id' => 'i-1', 'employeeId' => 'emp-1', 'interviewerId' => '', 'participantId' => '', 'interviewerIds' => ['emp-1', ' emp-1 ']],
				['id' => 'i-2', 'interviewerIds' => 'not-a-list'],
			],
			$sources['interviews']
		);
		self::assertSame([], $sources['secondments']);
	}//end testUnseenInterviewParticipantsAreBlanked()
}//end class
