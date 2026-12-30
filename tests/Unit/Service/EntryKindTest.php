<?php

/**
 * EntryKind unit tests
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
 * @spec openspec/specs/time-activities/spec.md#requirement-non-project-work-shall-be-bookable-as-an-activity-req-tac-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\EntryKind;
use OCA\Humaniq\Service\TimeActivityCatalog;
use PHPUnit\Framework\TestCase;

/**
 * A time entry counts as the kind of its known activity, else as project or non-project work.
 *
 * @covers \OCA\Humaniq\Service\EntryKind
 */
class EntryKindTest extends TestCase {

	/**
	 * The kinds of the known activities, by code.
	 *
	 * @return EntryKind
	 */
	private function entryKind(): EntryKind {
		return new EntryKind(
			kinds: [
				'SICK'  => TimeActivityCatalog::KIND_ABSENCE,
				'TRAIN' => TimeActivityCatalog::KIND_NON_PROJECT,
			]
		);
	}//end entryKind()

	/**
	 * A known activity code decides the kind, also on an entry with a project.
	 *
	 * @return void
	 */
	public function testAKnownActivityDecidesTheKind(): void {
		$kind = $this->entryKind();

		$this->assertSame(TimeActivityCatalog::KIND_ABSENCE, $kind->kindOf(['activityCode' => 'SICK']));
		$this->assertSame(
			TimeActivityCatalog::KIND_NON_PROJECT,
			$kind->kindOf(['activityCode' => 'TRAIN', 'projectId' => 'p-1'])
		);
	}//end testAKnownActivityDecidesTheKind()

	/**
	 * The activity code is trimmed before it is looked up.
	 *
	 * @return void
	 */
	public function testTheActivityCodeIsTrimmed(): void {
		$this->assertSame(TimeActivityCatalog::KIND_ABSENCE, $this->entryKind()->kindOf(['activityCode' => '  SICK ']));
	}//end testTheActivityCodeIsTrimmed()

	/**
	 * Without a known activity, an entry with a project is project work.
	 *
	 * @return void
	 */
	public function testAnEntryWithAProjectIsProjectWork(): void {
		$kind = $this->entryKind();

		$this->assertSame(TimeActivityCatalog::KIND_PROJECT, $kind->kindOf(['projectId' => 'p-1']));
		$this->assertSame(
			TimeActivityCatalog::KIND_PROJECT,
			$kind->kindOf(['activityCode' => 'UNKNOWN', 'projectId' => 'p-1'])
		);
	}//end testAnEntryWithAProjectIsProjectWork()

	/**
	 * Without a known activity or a project, an entry is non-project work.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutProjectIsNonProjectWork(): void {
		$kind = $this->entryKind();

		$this->assertSame(TimeActivityCatalog::KIND_NON_PROJECT, $kind->kindOf([]));
		$this->assertSame(TimeActivityCatalog::KIND_NON_PROJECT, $kind->kindOf(['projectId' => '   ', 'activityCode' => '']));
		$this->assertSame(TimeActivityCatalog::KIND_NON_PROJECT, $kind->kindOf(['activityCode' => 'UNKNOWN']));
	}//end testAnEntryWithoutProjectIsNonProjectWork()

	/**
	 * With no known activities, only the project decides.
	 *
	 * @return void
	 */
	public function testNoKnownActivitiesLeavesOnlyTheProject(): void {
		$kind = new EntryKind(kinds: []);

		$this->assertSame(TimeActivityCatalog::KIND_NON_PROJECT, $kind->kindOf(['activityCode' => 'SICK']));
		$this->assertSame(TimeActivityCatalog::KIND_PROJECT, $kind->kindOf(['activityCode' => 'SICK', 'projectId' => 'p-2']));
	}//end testNoKnownActivitiesLeavesOnlyTheProject()
}//end class
