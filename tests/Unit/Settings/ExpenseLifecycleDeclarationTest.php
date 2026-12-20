<?php

/**
 * The Expense lifecycle as the register declares it.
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
 * @spec openspec/specs/humaniq-expenses/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the declared Expense lifecycle.
 *
 * @spec openspec/specs/humaniq-expenses/spec.md
 */
class ExpenseLifecycleDeclarationTest extends TestCase {

	/**
	 * The declared lifecycle block of the Expense schema.
	 *
	 * @return array<string, mixed>
	 */
	private function lifecycle(): array {
		$doc = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-expense.json'), true);
		$lifecycle = ($doc['components']['schemas']['Expense']['configuration']['x-openregister-lifecycle'] ?? null);
		$this->assertIsArray($lifecycle, 'the Expense schema declares no lifecycle');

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
	 * A draft claim is submitted, and approval then reimbursement ends in reimbursed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-expenses/spec.md#scenario-employee-submits-a-draft-expense-claim
	 */
	public function testTheClaimWalksSubmitApproveReimburse(): void {
		$this->assertSame('submitted', $this->step('draft', 'submit'));
		$this->assertSame('approved', $this->step('submitted', 'approve'));
		$this->assertSame('reimbursed', $this->step('approved', 'reimburse'));
	}//end testTheClaimWalksSubmitApproveReimburse()

	/**
	 * Reimburse is declared only from approved, so a submitted claim cannot be reimbursed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-expenses/spec.md#scenario-reimburse-is-only-reachable-from-approved
	 */
	public function testReimburseIsOnlyReachableFromApproved(): void {
		$this->assertNull($this->step('submitted', 'reimburse'));
		$this->assertNull($this->step('draft', 'reimburse'));
		$this->assertSame(['approved'], $this->lifecycle()['transitions']['reimburse']['from']);
	}//end testReimburseIsOnlyReachableFromApproved()

	/**
	 * Approve and reject both require the separation-of-duties guard.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-expenses/spec.md#scenario-an-employee-cannot-approve-their-own-expense-claim
	 */
	public function testApproveAndRejectRequireTheSeparationOfDutiesGuard(): void {
		foreach (['approve', 'reject'] as $action) {
			$this->assertSame('OCA\\Humaniq\\Lifecycle\\NoSelfApprovalGuard', $this->lifecycle()['transitions'][$action]['requires'], $action);
		}

		$this->assertTrue(class_exists('OCA\\Humaniq\\Lifecycle\\NoSelfApprovalGuard'));
	}//end testApproveAndRejectRequireTheSeparationOfDutiesGuard()
}//end class
