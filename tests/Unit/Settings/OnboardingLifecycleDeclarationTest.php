<?php

/**
 * The Onboarding lifecycle as the register declares it.
 *
 * OpenRegister executes exactly the transitions this block declares, so the
 * happy path, the refused jump and the cancellation edges are properties of
 * the declaration: an edge that is not declared is a transition OpenRegister
 * refuses.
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
 * @spec openspec/specs/onboarding-wizard/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the declared Onboarding lifecycle.
 *
 * @spec openspec/specs/onboarding-wizard/spec.md
 */
class OnboardingLifecycleDeclarationTest extends TestCase {

	/**
	 * The declared lifecycle block of the Onboarding schema.
	 *
	 * @return array<string, mixed>
	 */
	private function lifecycle(): array {
		$doc = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-onboarding.json'), true);
		$lifecycle = ($doc['components']['schemas']['Onboarding']['configuration']['x-openregister-lifecycle'] ?? null);
		$this->assertIsArray($lifecycle, 'the Onboarding schema declares no lifecycle');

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
	 * Confirm, validate, report ready, start, close: the case ends afgerond.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/onboarding-wizard/spec.md#scenario-case-walks-the-happy-path
	 */
	public function testTheHappyPathEndsAfgerond(): void {
		$state = (string)$this->lifecycle()['initial'];
		$this->assertSame('aangenomen', $state);

		$visited = [];
		foreach (['contract_bevestigen', 'gegevens_valideren', 'gereed_melden', 'starten', 'afronden'] as $action) {
			$state = $this->step($state, $action);
			$this->assertNotNull($state, $action . ' has no edge from the state before it');
			$visited[] = $state;
		}

		$this->assertSame(['contract_getekend', 'gegevens_gevalideerd', 'gereed_eerste_werkdag', 'proeftijd_lopend', 'afgerond'], $visited);
	}//end testTheHappyPathEndsAfgerond()

	/**
	 * Starting a just-hired case skips the contract and the checks: no edge allows it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/onboarding-wizard/spec.md#scenario-illegal-jump-is-rejected
	 */
	public function testNoEdgeJumpsFromAangenomenToProeftijdLopend(): void {
		$this->assertNull($this->step('aangenomen', 'starten'));

		$jumps = [];
		foreach ($this->lifecycle()['transitions'] as $action => $transition) {
			if ($transition['to'] === 'proeftijd_lopend' && in_array('aangenomen', $transition['from'], true) === true) {
				$jumps[] = $action;
			}
		}

		$this->assertSame([], $jumps);
	}//end testNoEdgeJumpsFromAangenomenToProeftijdLopend()

	/**
	 * Cancelling works from every open state and from no terminal one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/onboarding-wizard/spec.md#scenario-cancellation-from-any-pre-afgerond-state
	 */
	public function testCancellationFromEveryOpenStateAndNotFromATerminal(): void {
		foreach (['aangenomen', 'contract_getekend', 'gegevens_gevalideerd', 'gereed_eerste_werkdag', 'proeftijd_lopend'] as $open) {
			$this->assertSame('geannuleerd', $this->step($open, 'annuleren'), 'annuleren from ' . $open);
		}

		$this->assertSame(['afgerond', 'geannuleerd'], $this->lifecycle()['terminal']);
		$this->assertNull($this->step('afgerond', 'annuleren'));
		$this->assertNull($this->step('geannuleerd', 'annuleren'));
	}//end testCancellationFromEveryOpenStateAndNotFromATerminal()
}//end class
