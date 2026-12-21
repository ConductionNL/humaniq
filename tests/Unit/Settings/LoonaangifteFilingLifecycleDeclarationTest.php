<?php

/**
 * The LoonaangifteFiling lifecycle as the register declares it.
 *
 * OpenRegister executes exactly the transitions this block declares, so the
 * happy path and the refused jump are properties of the declaration: an edge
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
 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the declared LoonaangifteFiling lifecycle.
 *
 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md
 */
class LoonaangifteFilingLifecycleDeclarationTest extends TestCase {

	/**
	 * The declared lifecycle block of the LoonaangifteFiling schema.
	 *
	 * @return array<string, mixed>
	 */
	private function lifecycle(): array {
		$doc = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-objects.json'), true);
		$lifecycle = ($doc['components']['schemas']['LoonaangifteFiling']['configuration']['x-openregister-lifecycle'] ?? null);
		$this->assertIsArray($lifecycle, 'the LoonaangifteFiling schema declares no lifecycle');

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
	 * A filing starts as a concept and walks klaarzetten, bevestigen, verzenden to verzonden.
	 *
	 * @return void
	 */
	public function testTheHappyPathEndsVerzonden(): void {
		$state = (string)$this->lifecycle()['initial'];
		$this->assertSame('concept', $state);

		$visited = [];
		foreach (['klaarzetten', 'bevestigen', 'verzenden'] as $action) {
			$state = $this->step($state, $action);
			$this->assertNotNull($state, $action . ' has no edge from the state before it');
			$visited[] = $state;
		}

		$this->assertSame(['klaargezet', 'bevestigd', 'verzonden'], $visited);
	}//end testTheHappyPathEndsVerzonden()

	/**
	 * Sending a concept is refused: no edge leaves concept for verzonden, and
	 * verzenden is declared only from bevestigd.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md#scenario-illegal-jump-is-rejected
	 */
	public function testSendingAConceptIsRefused(): void {
		$this->assertNull($this->step('concept', 'verzenden'));
		$this->assertNull($this->step('concept', 'bevestigen'));
		$this->assertNull($this->step('klaargezet', 'verzenden'));
		$this->assertSame(['bevestigd'], $this->lifecycle()['transitions']['verzenden']['from']);
	}//end testSendingAConceptIsRefused()

	/**
	 * A sent filing is never reopened: no declared action leaves verzonden.
	 *
	 * @return void
	 */
	public function testASentFilingHasNoWayBack(): void {
		foreach (array_keys($this->lifecycle()['transitions']) as $action) {
			$this->assertNull($this->step('verzonden', (string)$action), $action . ' must not leave verzonden');
		}
	}//end testASentFilingHasNoWayBack()
}//end class
