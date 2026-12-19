<?php

/**
 * The Offboarding lifecycle as the register declares it.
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
 * @spec openspec/specs/offboarding-wizard/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Standards\RuleCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the declared Offboarding lifecycle.
 *
 * @spec openspec/specs/offboarding-wizard/spec.md
 */
class OffboardingLifecycleDeclarationTest extends TestCase {

	/**
	 * The declared lifecycle block of the Offboarding schema.
	 *
	 * @return array<string, mixed>
	 */
	private function lifecycle(): array {
		$doc = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-onboarding.json'), true);
		$lifecycle = ($doc['components']['schemas']['Offboarding']['configuration']['x-openregister-lifecycle'] ?? null);
		$this->assertIsArray($lifecycle, 'the Offboarding schema declares no lifecycle');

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
	 * Plan, ready the eindafrekening, close: the case ends afgerond.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/offboarding-wizard/spec.md#scenario-case-walks-the-happy-path
	 */
	public function testTheHappyPathEndsAfgerond(): void {
		$state = (string)$this->lifecycle()['initial'];
		$this->assertSame('aangekondigd', $state);

		$visited = [];
		foreach (['afronding_plannen', 'eindafrekening_gereedmelden', 'afronden'] as $action) {
			$state = $this->step($state, $action);
			$this->assertNotNull($state, $action . ' has no edge from the state before it');
			$visited[] = $state;
		}

		$this->assertSame(['afronding_gepland', 'eindafrekening_gereed', 'afgerond'], $visited);
	}//end testTheHappyPathEndsAfgerond()

	/**
	 * Closing an announced case skips the eindafrekening: no edge allows it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/offboarding-wizard/spec.md#scenario-illegal-jump-is-rejected
	 */
	public function testNoEdgeJumpsFromAangekondigdToAfgerond(): void {
		$this->assertNull($this->step('aangekondigd', 'afronden'));

		$jumps = [];
		foreach ($this->lifecycle()['transitions'] as $action => $transition) {
			if ($transition['to'] === 'afgerond' && in_array('aangekondigd', $transition['from'], true) === true) {
				$jumps[] = $action;
			}
		}

		$this->assertSame([], $jumps);
	}//end testNoEdgeJumpsFromAangekondigdToAfgerond()

	/**
	 * Cancelling works from every open state and from no terminal one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/offboarding-wizard/spec.md#scenario-cancellation-from-any-pre-afgerond-state
	 */
	public function testCancellationFromEveryOpenStateAndNotFromATerminal(): void {
		foreach (['aangekondigd', 'afronding_gepland', 'eindafrekening_gereed'] as $open) {
			$this->assertSame('geannuleerd', $this->step($open, 'annuleren'), 'annuleren from ' . $open);
		}

		$this->assertSame(['afgerond', 'geannuleerd'], $this->lifecycle()['terminal']);
		$this->assertNull($this->step('afgerond', 'annuleren'));
		$this->assertNull($this->step('geannuleerd', 'annuleren'));
	}//end testCancellationFromEveryOpenStateAndNotFromATerminal()

	/**
	 * The checklist is audited, not guarded: no transition names a guard class.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/offboarding-wizard/spec.md#scenario-no-guard-classes-are-declared
	 */
	public function testNoTransitionDeclaresAGuard(): void {
		$transitions = $this->lifecycle()['transitions'];
		$this->assertCount(4, $transitions);

		$guarded = [];
		foreach ($transitions as $action => $transition) {
			if (array_key_exists('requires', $transition) === true) {
				$guarded[] = $action;
			}
		}

		$this->assertSame([], $guarded);
	}//end testNoTransitionDeclaresAGuard()

	/**
	 * A missing getuigschrift is a recommendation; the other three offboarding
	 * rules are mandatory.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/offboarding-wizard/spec.md#scenario-completed-case-without-getuigschrift-flagged-as-recommended
	 */
	public function testTheGetuigschriftRuleIsRecommendedNotMandatory(): void {
		$severity = [];
		foreach (RuleCatalogue::all() as $rule) {
			if (str_starts_with((string)$rule['id'], 'nl-offboarding-') === true) {
				$severity[$rule['id']] = $rule['severity'];
			}
		}

		ksort($severity);
		$this->assertSame(
			[
				'nl-offboarding-einddatum-consistentie' => 'mandatory',
				'nl-offboarding-getuigschrift' => 'recommended',
				'nl-offboarding-transitievergoeding' => 'mandatory',
				'nl-offboarding-verlofsaldo-uitbetaling' => 'mandatory',
			],
			$severity
		);
	}//end testTheGetuigschriftRuleIsRecommendedNotMandatory()

	/**
	 * A complete case validates once the schema's declared defaults are
	 * applied: status aangekondigd and the five checklist/eindafrekening
	 * booleans false.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/offboarding-wizard/spec.md
	 */
	public function testACompleteCaseValidatesWithItsDefaults(): void {
		$schema = \OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator::schema('Offboarding');
		$case = ['employeeId' => '00000000-0000-0000-0000-000000000000', 'lastWorkingDay' => '2026-09-30', 'reason' => 'opzegging-werknemer'];

		$defaults = [];
		foreach ($schema['properties'] as $name => $property) {
			if (array_key_exists('default', $property) === true) {
				$defaults[$name] = $property['default'];
			}
		}

		self::assertSame('aangekondigd', $defaults['status']);
		$booleans = ['assetsIngeleverd', 'toegangIngetrokken', 'verlofsaldoUitbetaald', 'vakantiegeldAfgerekend', 'getuigschriftVerstrekt'];
		foreach ($booleans as $flag) {
			self::assertFalse($defaults[$flag], $flag . ' defaults to false');
		}

		self::assertSame([], \OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator::errors('Offboarding', array_merge($defaults, $case)));
	}//end testACompleteCaseValidatesWithItsDefaults()

	/**
	 * An undeclared reason is an enum violation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/offboarding-wizard/spec.md
	 */
	public function testAnUnknownReasonIsRejected(): void {
		$case = ['employeeId' => '00000000-0000-0000-0000-000000000000', 'lastWorkingDay' => '2026-09-30', 'status' => 'aangekondigd'];

		self::assertNotSame([], \OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator::errors('Offboarding', array_merge($case, ['reason' => 'not-a-reason'])));
		self::assertSame([], \OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator::errors('Offboarding', array_merge($case, ['reason' => 'vso'])), 'control: a declared reason passes');
	}//end testAnUnknownReasonIsRejected()

}//end class
