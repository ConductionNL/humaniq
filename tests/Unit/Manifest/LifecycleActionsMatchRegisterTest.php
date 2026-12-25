<?php

/**
 * Every lifecycle action a detail page offers is an edge the register declares.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Manifest
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leave-buy-sell/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * The effective manifest never invents a lifecycle edge.
 *
 * @spec openspec/specs/leave-buy-sell/spec.md
 */
class LifecycleActionsMatchRegisterTest extends TestCase {

	/**
	 * Decode a JSON file under the app root.
	 *
	 * @param string $relative Path from the app root.
	 *
	 * @return array<string, mixed>
	 */
	private function load(string $relative): array {
		$decoded = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/' . $relative), true);
		$this->assertIsArray($decoded, $relative . ' is not valid JSON');

		return $decoded;
	}//end load()

	/**
	 * Every declared lifecycle by schema name, from the register and its fragments.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function lifecycles(): array {
		$files = array_merge(['lib/Settings/humaniq_register.json'], array_map(static fn (string $path): string => 'lib/Settings/register.d/' . basename($path), glob(dirname(__DIR__, 3) . '/lib/Settings/register.d/*.json') ?: []));
		$lifecycles = [];
		foreach ($files as $file) {
			foreach (($this->load($file)['components']['schemas'] ?? []) as $name => $schema) {
				$lifecycle = ($schema['configuration']['x-openregister-lifecycle'] ?? ($schema['x-openregister-lifecycle'] ?? null));
				if (is_array($lifecycle) === true && isset($lifecycles[$name]) === false) {
					$lifecycles[$name] = $lifecycle;
				}
			}
		}

		return $lifecycles;
	}//end lifecycles()

	/**
	 * Every action on every page matches a declared transition, from and to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-buy-sell/spec.md#scenario-no-invented-settle-button
	 */
	public function testNoPageOffersAnEdgeTheRegisterDoesNotDeclare(): void {
		$lifecycles = $this->lifecycles();
		$checked = 0;
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			$actions = ($page['config']['lifecycleActions']['transitions'] ?? []);
			if ($actions === []) {
				continue;
			}

			$schema = (string)($page['config']['schema'] ?? '');
			$this->assertArrayHasKey($schema, $lifecycles, $page['id'] . ' offers lifecycle actions but ' . $schema . ' declares no lifecycle');
			foreach ($actions as $action) {
				$edge = ($lifecycles[$schema]['transitions'][$action['action']] ?? null);
				$this->assertNotNull($edge, $page['id'] . ' offers ' . $action['action'] . ', which ' . $schema . ' does not declare');
				$from = $action['from'];
				$declared = $edge['from'];
				sort($from);
				sort($declared);
				$this->assertSame($declared, $from, $page['id'] . ' ' . $action['action'] . ' starts from other states than the register declares');
				$this->assertSame($edge['to'], $action['to'], $page['id'] . ' ' . $action['action'] . ' ends in another state than the register declares');
				$checked++;
			}
		}

		$this->assertGreaterThan(50, $checked, 'the scan found too few lifecycle actions to mean anything');
	}//end testNoPageOffersAnEdgeTheRegisterDoesNotDeclare()

	/**
	 * The leave transaction page offers submit, approve and reject only; settle is not a lifecycle action.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-buy-sell/spec.md#scenario-no-invented-settle-button
	 */
	public function testTheLeaveTransactionPageOffersNoSettleEdge(): void {
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] !== 'LeaveTransactionDetail') {
				continue;
			}

			$actions = array_column($page['config']['lifecycleActions']['transitions'], 'action');
			$this->assertSame(['submit', 'approve', 'reject'], $actions);

			return;
		}

		$this->fail('LeaveTransactionDetail is not in the effective manifest');
	}//end testTheLeaveTransactionPageOffersNoSettleEdge()
}//end class
