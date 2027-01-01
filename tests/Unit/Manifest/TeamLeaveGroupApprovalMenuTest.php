<?php

/**
 * The menu entry that lists the open leave requests of the teams whose approver group the user belongs to.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Manifest
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/leave-approver-group-notify/specs/leave-approval-steps/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the approver-group leave approval menu entry.
 */
class TeamLeaveGroupApprovalMenuTest extends TestCase {

	/**
	 * The entry lists the submitted requests that name the signed-in user as approver, oldest first.
	 *
	 * @return void
	 */
	public function testItListsTheSubmittedRequestsNamingTheSignedInUserAsApprover(): void {
		$entry = $this->findEntry(id: 'TeamLeaveGroupApproval');

		self::assertNotNull($entry, 'the menu has the entry');
		self::assertSame('LeaveRequests', $entry['route']);
		self::assertSame('@me', $entry['query']['approverUserIds']);
		self::assertSame('submitted', $entry['query']['status']);
		self::assertSame('[{"key":"submittedAt","order":"asc"}]', $entry['query']['_order']);
		self::assertSame(
			$this->findEntry(id: 'TeamVerlofgoedkeuring')['visibleIf'],
			$entry['visibleIf'],
			'it is hidden in the same modes as the team approval entry'
		);
	}//end testItListsTheSubmittedRequestsNamingTheSignedInUserAsApprover()

	/**
	 * A menu entry by id, or null.
	 *
	 * @param string $id The menu item id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findEntry(string $id): ?array {
		$raw  = file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		$menu = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['menu'];
		$walk = static function (array $items) use (&$walk, $id): ?array {
			foreach ($items as $item) {
				if (($item['id'] ?? null) === $id) {
					return $item;
				}

				$found = $walk($item['children'] ?? []);
				if ($found !== null) {
					return $found;
				}
			}

			return null;
		};

		return $walk($menu);
	}//end findEntry()
}//end class
