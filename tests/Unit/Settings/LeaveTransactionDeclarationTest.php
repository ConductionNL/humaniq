<?php

/**
 * The LeaveTransaction lifecycle, its detail page buttons and the self-service page.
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
 * @spec openspec/specs/leave-buy-sell/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * A rejected buy/sell request can be submitted again, the detail page offers
 * no settle button of its own, and the self-service page lists only the
 * caller's transactions under Mijn HR.
 *
 * @spec openspec/specs/leave-buy-sell/spec.md
 */
class LeaveTransactionDeclarationTest extends TestCase {

	/**
	 * The effective manifest.
	 *
	 * @return array<string, mixed>
	 */
	private function manifest(): array {
		return json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json'), true, 512, JSON_THROW_ON_ERROR);

	}//end manifest()

	/**
	 * One page of the effective manifest.
	 *
	 * @param string $pageId The page id.
	 *
	 * @return array<string, mixed>
	 */
	private function page(string $pageId): array {
		foreach ($this->manifest()['pages'] as $page) {
			if (($page['id'] ?? null) === $pageId) {
				return $page;
			}
		}

		$this->fail($pageId . ' is not in the effective manifest');

	}//end page()

	/**
	 * Submit leaves rejected as well as draft, and lands on submitted, where
	 * approve and reject decide again.
	 *
	 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-001
	 *
	 * @return void
	 */
	public function testARejectedRequestCanBeSubmittedAgain(): void {
		$transitions = RegisterSchemaValidator::schema('LeaveTransaction')['configuration']['x-openregister-lifecycle']['transitions'];

		$this->assertContains('rejected', $transitions['submit']['from']);
		$this->assertSame('submitted', $transitions['submit']['to']);
		$this->assertSame(['submitted'], $transitions['approve']['from']);
		$this->assertSame(['submitted'], $transitions['reject']['from']);

	}//end testARejectedRequestCanBeSubmittedAgain()

	/**
	 * The detail page's lifecycle buttons are exactly submit, approve and
	 * reject; settle is reached only through the Verrekenen api-call.
	 *
	 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-006
	 *
	 * @return void
	 */
	public function testSettleIsOnlyTheVerrekenenApiCall(): void {
		$config = $this->page('LeaveTransactionDetail')['config'];
		$declared = RegisterSchemaValidator::schema('LeaveTransaction')['configuration']['x-openregister-lifecycle']['transitions'];

		$actions = array_column($config['lifecycleActions']['transitions'], 'action');
		sort($actions);
		$this->assertSame(['approve', 'reject', 'submit'], $actions);
		$this->assertArrayHasKey('settle', $declared);

		$settle = array_values(array_filter($config['headerActions'], static fn (array $action): bool => ($action['id'] ?? null) === 'verrekenen'));
		$this->assertCount(1, $settle);
		$this->assertSame('api-call', $settle[0]['type']);
		$this->assertSame('/apps/humaniq/api/leave/settle', $settle[0]['url']);

	}//end testSettleIsOnlyTheVerrekenenApiCall()

	/**
	 * The self-service page filters on the caller and sits only under the
	 * existing Mijn HR group, never at the top level.
	 *
	 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-006
	 *
	 * @return void
	 */
	public function testTheSelfServicePageIsScopedToTheCallerUnderMijnHr(): void {
		$page = $this->page('MijnVerlofKopenVerkopen');
		$this->assertSame('LeaveTransaction', $page['config']['schema']);
		$this->assertSame(['userId' => '@me'], $page['config']['filter']);

		$menu = $this->manifest()['menu'];
		$this->assertNotContains('MijnVerlofKopenVerkopen', array_column($menu, 'id'));
		$this->assertNotContains('MijnVerlofKopenVerkopen', array_column($menu, 'route'));

		$parents = [];
		foreach ($menu as $group) {
			foreach (($group['children'] ?? []) as $child) {
				if (($child['route'] ?? null) === 'MijnVerlofKopenVerkopen') {
					$parents[] = $group['id'];
				}
			}
		}

		$this->assertSame(['MijnHrGroup'], $parents);

	}//end testTheSelfServicePageIsScopedToTheCallerUnderMijnHr()
}//end class
