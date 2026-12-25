<?php

/**
 * The LoonaangifteFiling schema, its lifecycle edges and its three audit rules.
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
 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * A complete Dutch filing validates and starts as concept, a malformed
 * tijdvakcode is refused, the lifecycle has no shortcut to verzonden, and an
 * overdue unfiled filing is a mandatory finding.
 *
 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md
 */
class LoonaangifteFilingDeclarationTest extends TestCase {

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		RuleEngine::reset();
		RuleCatalogue::reset();

	}//end tearDown()

	/**
	 * The June 2026 monthly filing of the scenario.
	 *
	 * @return array<string, mixed>
	 */
	private function juneFiling(): array {
		return ['period' => '2026-06', 'jurisdiction' => 'NL', 'filingType' => 'loonaangifte', 'tijdvak' => 'maand', 'tijdvakcode' => '6060', 'deadline' => '2026-07-31'];

	}//end juneFiling()

	/**
	 * The declared lifecycle transitions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function transitions(): array {
		$lifecycle = RegisterSchemaValidator::schema('LoonaangifteFiling')['configuration']['x-openregister-lifecycle'];
		$this->assertSame('concept', $lifecycle['initial']);

		return $lifecycle['transitions'];

	}//end transitions()

	/**
	 * The complete filing validates and its status and response default to
	 * concept and geen.
	 *
	 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md#REQ-LFL-002
	 *
	 * @return void
	 */
	public function testACompleteDutchFilingValidatesAsConcept(): void {
		$properties = RegisterSchemaValidator::schema('LoonaangifteFiling')['properties'];

		$this->assertSame('concept', $properties['status']['default']);
		$this->assertSame('geen', $properties['responseStatus']['default']);

		$filing = array_merge($this->juneFiling(), ['status' => $properties['status']['default'], 'responseStatus' => $properties['responseStatus']['default']]);
		$this->assertSame([], RegisterSchemaValidator::errors('LoonaangifteFiling', $filing));

	}//end testACompleteDutchFilingValidatesAsConcept()

	/**
	 * A tijdvakcode that is not four digits starting with 6 or 7 is refused.
	 *
	 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md#REQ-LFL-002
	 *
	 * @return void
	 */
	public function testAMalformedTijdvakcodeIsRefused(): void {
		$this->assertNotSame([], RegisterSchemaValidator::errors('LoonaangifteFiling', array_merge($this->juneFiling(), ['tijdvakcode' => 'ABC1'])));

	}//end testAMalformedTijdvakcodeIsRefused()

	/**
	 * Verzenden only leaves bevestigd, so concept cannot jump to verzonden.
	 *
	 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md#REQ-LFL-001
	 *
	 * @return void
	 */
	public function testConceptCannotJumpToVerzonden(): void {
		$transitions = $this->transitions();

		$this->assertSame(['bevestigd'], $transitions['verzenden']['from']);
		foreach ($transitions as $name => $edge) {
			if ($edge['to'] === 'verzonden') {
				$this->assertNotContains('concept', $edge['from'], $name);
			}
		}

	}//end testConceptCannotJumpToVerzonden()

	/**
	 * A sent filing is final: no edge leaves verzonden (a correction opens a linked
	 * filing instead), so neither heropenen nor a corrigeren edge reopens it.
	 *
	 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md#REQ-LFL-001
	 *
	 * @return void
	 */
	public function testASentFilingIsNeverReopened(): void {
		$transitions = $this->transitions();

		$this->assertArrayNotHasKey('corrigeren', $transitions);
		foreach ($transitions as $name => $edge) {
			$this->assertNotContains('verzonden', $edge['from'], $name);
		}

	}//end testASentFilingIsNeverReopened()

	/**
	 * Walking the declared edges from the initial status in order lands on
	 * verzonden, and the verzenden edge documents the submittedDate stamp.
	 *
	 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md#REQ-LFL-001
	 *
	 * @return void
	 */
	public function testTheHappyPathWalksConceptToVerzondenAndStampsSubmittedDate(): void {
		$transitions = $this->transitions();
		$status      = 'concept';

		foreach (['klaarzetten', 'bevestigen', 'verzenden'] as $action) {
			$this->assertArrayHasKey($action, $transitions);
			$this->assertContains($status, $transitions[$action]['from'], $action);
			$status = $transitions[$action]['to'];
		}

		$this->assertSame('verzonden', $status);
		$this->assertStringContainsString('submittedDate', $transitions['verzenden']['description']);
		$this->assertArrayHasKey('submittedDate', RegisterSchemaValidator::schema('LoonaangifteFiling')['properties']);

	}//end testTheHappyPathWalksConceptToVerzondenAndStampsSubmittedDate()

	/**
	 * The three filing rules are enforced by the engine, and an unfiled
	 * filing past its deadline is a mandatory finding.
	 *
	 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md#REQ-LFL-004
	 *
	 * @return void
	 */
	public function testTheRulesAreEnforcedAndAnOverdueFilingIsMandatory(): void {
		foreach (['nl-loonaangifte-tijdvakcode', 'nl-loonaangifte-deadline-derivation', 'nl-loonaangifte-deadline-alert'] as $ruleId) {
			$this->assertContains($ruleId, RuleEngine::checkedRuleIds());
		}

		$overdue = ['filingType' => 'loonaangifte', 'jurisdiction' => 'NL', 'tijdvak' => 'maand', 'period' => '2026-03', 'tijdvakcode' => '6030', 'deadline' => '2026-04-30', 'status' => 'concept'];
		$alerts = array_values(array_filter(RuleEngine::evaluate('LoonaangifteFiling', $overdue, ['jurisdiction' => 'NL']), static fn ($v): bool => $v->ruleId === 'nl-loonaangifte-deadline-alert'));

		$this->assertCount(1, $alerts);
		$this->assertSame('mandatory', $alerts[0]->severity);

	}//end testTheRulesAreEnforcedAndAnOverdueFilingIsMandatory()
}//end class
