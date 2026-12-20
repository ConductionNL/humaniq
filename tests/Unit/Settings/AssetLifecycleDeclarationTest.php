<?php

/**
 * The Asset lifecycle as the register declares it.
 *
 * OpenRegister executes exactly the transitions this block declares, so the
 * refused write-off and the re-entry are properties of the declaration: an edge
 * that is not declared is a transition OpenRegister refuses.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/asset-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the declared Asset lifecycle.
 *
 * @spec openspec/specs/asset-management/spec.md
 */
class AssetLifecycleDeclarationTest extends TestCase {

	/**
	 * The declared lifecycle block of the Asset schema.
	 *
	 * @return array<string, mixed>
	 */
	private function lifecycle(): array {
		$doc = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-assets.json'), true);
		$lifecycle = ($doc['components']['schemas']['Asset']['configuration']['x-openregister-lifecycle'] ?? null);
		$this->assertIsArray($lifecycle, 'the Asset schema declares no lifecycle');

		return $lifecycle;
	}//end lifecycle()

	/**
	 * The state an action leads to from a state, or null when no edge is declared.
	 *
	 * @param string $from   The current state.
	 * @param string $action The action.
	 *
	 * @return string|null
	 */
	private function step(string $from, string $action): ?string {
		$transition = ($this->lifecycle()['transitions'][$action] ?? null);
		if (is_array($transition) === false || in_array($from, ($transition['from'] ?? []), true) === false) {
			return null;
		}

		return (string)$transition['to'];
	}//end step()

	/**
	 * Writing off is declared only from available and checkedIn, so an issued asset cannot be written off.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/asset-management/spec.md#scenario-lifecycle-blocks-writing-off-an-issued-asset
	 */
	public function testAnIssuedAssetCannotBeWrittenOff(): void {
		$this->assertNull($this->step('issued', 'writeOff'));
		$this->assertSame('writtenOff', $this->step('available', 'writeOff'));
		$this->assertSame('writtenOff', $this->step('checkedIn', 'writeOff'));
		$this->assertSame(['available', 'checkedIn'], $this->lifecycle()['transitions']['writeOff']['from']);
	}//end testAnIssuedAssetCannotBeWrittenOff()

	/**
	 * A returned asset re-enters stock through release and is issuable again.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/asset-management/spec.md#scenario-returned-asset-can-re-enter-stock
	 */
	public function testAReturnedAssetCanReEnterStock(): void {
		$this->assertSame('available', $this->step('checkedIn', 'release'));
		$this->assertSame('issued', $this->step('available', 'issue'));
	}//end testAReturnedAssetCanReEnterStock()

	/**
	 * Written off is terminal: no declared action leaves it.
	 *
	 * @return void
	 */
	public function testWrittenOffIsTerminal(): void {
		$this->assertContains('writtenOff', $this->lifecycle()['terminal']);
		foreach (array_keys($this->lifecycle()['transitions']) as $action) {
			$this->assertNull($this->step('writtenOff', (string)$action), $action . ' must not leave writtenOff');
		}
	}//end testWrittenOffIsTerminal()
}//end class
