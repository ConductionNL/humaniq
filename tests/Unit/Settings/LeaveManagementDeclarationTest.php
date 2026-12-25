<?php

/**
 * Declaration tests for leave requests, balances and the approval queue.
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
 * @spec openspec/specs/leave-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the leave register and manifest declarations.
 */
class LeaveManagementDeclarationTest extends TestCase {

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
	 * A schema from the leave fragment.
	 *
	 * @param string $name Schema name.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(string $name): array {
		return $this->load('lib/Settings/register.d/hr-leave.json')['components']['schemas'][$name];
	}//end schema()

	/**
	 * A balance without entitledHours is incomplete.
	 *
	 * @return void
	 */
	public function testABalanceNeedsItsEntitlement(): void {
		self::assertContains('entitledHours', $this->schema('LeaveBalance')['required']);
		self::assertContains('employeeId', $this->schema('LeaveBalance')['required']);
	}//end testABalanceNeedsItsEntitlement()

	/**
	 * The approval queue is the request list narrowed to submitted, oldest submission first.
	 *
	 * @return void
	 */
	public function testTheApprovalQueueShowsOnlySubmittedRequestsOldestFirst(): void {
		$entry = null;
		$walk  = function (array $items) use (&$walk, &$entry): void {
			foreach ($items as $item) {
				if ($item['id'] === 'LeaveApproval') {
					$entry = $item;
				}
				$walk($item['children'] ?? []);
			}
		};
		$walk($this->load('src/manifest.effective.json')['menu']);

		self::assertNotNull($entry);
		self::assertSame('LeaveRequests', $entry['route']);
		self::assertSame('submitted', $entry['query']['status']);
		self::assertSame([['key' => 'submittedAt', 'order' => 'asc']], json_decode($entry['query']['_order'], true, 512, JSON_THROW_ON_ERROR));
	}//end testTheApprovalQueueShowsOnlySubmittedRequestsOldestFirst()

	/**
	 * Submitting a draft leads to submitted, from where Approve and Reject are offered.
	 *
	 * @return void
	 */
	public function testTheDetailPageWalksSubmitThenOffersApproveAndReject(): void {
		$actions = null;
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] === 'LeaveRequestDetail') {
				$actions = $page['config']['lifecycleActions']['transitions'];
			}
		}
		self::assertNotNull($actions);

		$byAction = array_column($actions, null, 'action');
		self::assertContains('draft', $byAction['submit']['from']);
		self::assertSame('submitted', $byAction['submit']['to']);
		self::assertContains('submitted', $byAction['approve']['from']);
		self::assertContains('submitted', $byAction['reject']['from']);

		$edges = $this->schema('LeaveRequest')['configuration']['x-openregister-lifecycle']['transitions'];
		self::assertEqualsCanonicalizing(array_keys($edges), array_keys($byAction), 'the page offers no edge the lifecycle does not declare');
	}//end testTheDetailPageWalksSubmitThenOffersApproveAndReject()
}//end class
