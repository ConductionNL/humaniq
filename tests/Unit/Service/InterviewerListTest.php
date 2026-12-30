<?php

/**
 * Unit tests for InterviewerList, the stored interviewers read as user ids or as text.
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
 * @spec openspec/changes/interview-in-the-interviewers-calendars/specs/interview-scheduling/spec.md#requirement-an-interview-shall-be-a-calendar-event-with-the-interviewers-as-attendees-req-intv-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\InterviewerList;
use PHPUnit\Framework\TestCase;

/**
 * Tests for InterviewerList.
 */
class InterviewerListTest extends TestCase {

	/**
	 * The ids are trimmed and named once each; a value stored as text names no ids.
	 *
	 * @return void
	 */
	public function testIdsAreTrimmedAndUnique(): void {
		$list = new InterviewerList();

		$this->assertSame(['els', 'jan'], $list->ids(interviewers: [' els', 'jan', '', 'els', 7 => 'jan']));
		$this->assertSame([], $list->ids(interviewers: 'Els en Jan'));
		$this->assertSame([], $list->ids(interviewers: null));
	}//end testIdsAreTrimmedAndUnique()

	/**
	 * As text the ids are joined with commas, and legacy text is trimmed.
	 *
	 * @return void
	 */
	public function testTheInterviewersAsText(): void {
		$list = new InterviewerList();

		$this->assertSame('els, jan', $list->text(interviewers: [' els', 'jan', '', 'els']));
		$this->assertSame('Els en Jan', $list->text(interviewers: '  Els en Jan '));
		$this->assertSame('', $list->text(interviewers: ''));
	}//end testTheInterviewersAsText()
}//end class
