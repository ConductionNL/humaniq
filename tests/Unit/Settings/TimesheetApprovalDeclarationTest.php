<?php

/**
 * Declaration tests for the Timesheet approval lifecycle and its pages.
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
 * @spec openspec/specs/humaniq-timesheet-approval/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Lifecycle\NoSelfApprovalGuard;
use OCA\Humaniq\Lifecycle\TimesheetNotEmptyGuard;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the timesheet lifecycle, the approval queue and the booking form.
 */
class TimesheetApprovalDeclarationTest extends TestCase {

	/**
	 * Decode a JSON file relative to the app root.
	 *
	 * @param string $relative Path under the app root.
	 *
	 * @return array<string, mixed>
	 */
	private function load(string $relative): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/' . $relative);
		self::assertNotFalse($raw);
		return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
	}//end load()

	/**
	 * The Timesheet lifecycle transitions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function edges(): array {
		return $this->load('lib/Settings/register.d/hr-timesheet.json')['components']['schemas']['Timesheet']['configuration']['x-openregister-lifecycle']['transitions'];
	}//end edges()

	/**
	 * A page config from the effective manifest.
	 *
	 * @param string $id Page id.
	 *
	 * @return array<string, mixed>
	 */
	private function pageConfig(string $id): array {
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] === $id) {
				return $page['config'];
			}
		}
		self::fail('page ' . $id . ' is not in the manifest');
	}//end pageConfig()

	/**
	 * A draft submits to submitted, behind the not-empty guard.
	 *
	 * @return void
	 */
	public function testADraftSubmitsBehindTheNotEmptyGuard(): void {
		$submit = $this->edges()['submit'];

		self::assertContains('draft', $submit['from']);
		self::assertSame('submitted', $submit['to']);
		self::assertSame(TimesheetNotEmptyGuard::class, $submit['requires']);
	}//end testADraftSubmitsBehindTheNotEmptyGuard()

	/**
	 * A rejected timesheet is re-submitted through the same submit transition.
	 *
	 * @return void
	 */
	public function testARejectedTimesheetResubmitsThroughSubmit(): void {
		$edges = $this->edges();

		self::assertContains('rejected', $edges['submit']['from']);
		self::assertSame('rejected', $edges['reject']['to']);
	}//end testARejectedTimesheetResubmitsThroughSubmit()

	/**
	 * Approve is only reachable from submitted, so approving a draft is refused.
	 *
	 * @return void
	 */
	public function testApproveIsOnlyReachableFromSubmitted(): void {
		$edges = $this->edges();

		self::assertSame(['submitted'], $edges['approve']['from']);
		self::assertSame(['submitted'], $edges['reject']['from']);
		self::assertNotContains('draft', $edges['approve']['from']);
	}//end testApproveIsOnlyReachableFromSubmitted()

	/**
	 * Approve and reject both run the separation-of-duties guard.
	 *
	 * @return void
	 */
	public function testApproveAndRejectRequireTheNoSelfApprovalGuard(): void {
		$edges = $this->edges();

		self::assertSame(NoSelfApprovalGuard::class, $edges['approve']['requires']);
		self::assertSame(NoSelfApprovalGuard::class, $edges['reject']['requires']);
		self::assertSame('approved', $edges['approve']['to']);
	}//end testApproveAndRejectRequireTheNoSelfApprovalGuard()

	/**
	 * The approval queue defaults to submitted, is read-only and lists generically from the schema.
	 *
	 * @return void
	 */
	public function testTheApprovalQueueListsSubmittedTimesheetsReadOnly(): void {
		$config = $this->pageConfig('TimesheetApproval');

		self::assertSame(['status' => 'submitted'], $config['defaultFilters']);
		self::assertSame('Timesheet', $config['schema']);
		self::assertFalse($config['actionToggles']['showAdd']);
		self::assertFalse($config['actionToggles']['showEditAction']);
		self::assertFalse($config['actionToggles']['showDeleteAction']);
	}//end testTheApprovalQueueListsSubmittedTimesheetsReadOnly()

	/**
	 * The booking form shows exactly the allowlisted fields and none of the process fields.
	 *
	 * @return void
	 */
	public function testTheBookingFormIsAnAllowlist(): void {
		$config = $this->pageConfig('MijnUren');

		self::assertSame(
			['startedAt', 'endedAt', 'breakMinutes', 'description', 'activityCode', 'projectId', 'billable'],
			$config['includeFields']
		);
		foreach (['status', 'submittedAt', 'approvedBy', 'approvedAt', 'rejectionReason', 'employeeId', 'userId', 'managerUserId', 'administrationId', 'costCenter', 'hours', 'allocationKey'] as $hidden) {
			self::assertNotContains($hidden, $config['includeFields']);
		}
	}//end testTheBookingFormIsAnAllowlist()
}//end class
