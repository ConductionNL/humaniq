<?php

/**
 * Menu visibility per administration mode.
 *
 * Evaluates the `visibleIf` predicates the manifest declares on its menu
 * against each administration mode, the way the renderer does: an entry shows
 * when it and every ancestor group pass.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Manifest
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
 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-003
 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the administration-mode menu predicates.
 */
class MenuModeVisibilityTest extends TestCase {

	/**
	 * Does a predicate pass for a mode? Predicates on other keys count as passing. Supports the `eq` and `notIn` operators the menu uses.
	 *
	 * @param array<string, mixed>|null $predicate The visibleIf block.
	 * @param string                    $mode      Administration mode.
	 *
	 * @return bool
	 */
	private function passes(?array $predicate, string $mode): bool {
		if ($predicate === null) {
			return true;
		}
		foreach ($predicate as $key => $condition) {
			if ($key !== 'user.administrationMode') {
				// Other predicates (installed apps, roles) do not depend on the mode.
				continue;
			}
			foreach ($condition as $operator => $operand) {
				$ok = match ($operator) {
					'eq' => $mode === $operand,
					'notIn' => in_array($mode, $operand, true),
					default => self::fail('unsupported operator ' . $operator),
				};
				if ($operator === 'notIn') {
					$ok = $ok === false;
				}
				if ($ok === false) {
					return false;
				}
			}
		}
		return true;
	}//end passes()

	/**
	 * Ids of every menu entry visible for a mode.
	 *
	 * @param string $mode Administration mode.
	 *
	 * @return array<int, string>
	 */
	private function visibleIds(string $mode): array {
		$raw  = file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		$menu = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['menu'];
		$ids  = [];
		$walk = function (array $items) use (&$walk, &$ids, $mode): void {
			foreach ($items as $item) {
				if ($this->passes($item['visibleIf'] ?? null, $mode) === false) {
					continue;
				}
				$ids[] = $item['id'];
				$walk($item['children'] ?? []);
			}
		};
		$walk($menu);
		return $ids;
	}//end visibleIds()

	/**
	 * A dga_single_person caller loses the multi-person entries but keeps Employees and contracts.
	 *
	 * @spec openspec/specs/single-person-modes/spec.md#scenario-a-dga_single_person-caller-does-not-see-org-chart-or-team-approval-menus
	 *
	 * @return void
	 */
	public function testSinglePersonModeHidesOrgChartAndTeamApprovalMenus(): void {
		$visible = $this->visibleIds('dga_single_person');

		foreach (['OrgUnits', 'OrgAssignments', 'TimesheetApproval', 'TeamUrengoedkeuring', 'LeaveApproval', 'TeamVerlofgoedkeuring', 'TeamLeaveGroupApproval', 'ExpenseApproval', 'TeamDeclaratiegoedkeuring', 'PlanningGroup'] as $hidden) {
			self::assertNotContains($hidden, $visible, $hidden . ' must be hidden in dga_single_person');
		}
		self::assertContains('Employees', $visible);
		self::assertContains('EmploymentContracts', $visible);
	}//end testSinglePersonModeHidesOrgChartAndTeamApprovalMenus()

	/**
	 * A standard caller sees every entry; the mode-only entry stays hidden.
	 *
	 * @spec openspec/specs/single-person-modes/spec.md#scenario-a-standard-caller-sees-every-existing-menu-entry-unchanged
	 *
	 * @return void
	 */
	public function testStandardModeSeesEveryMultiPersonEntry(): void {
		$visible = $this->visibleIds('standard');

		foreach (['OrgUnits', 'OrgAssignments', 'TimesheetApproval', 'TeamUrengoedkeuring', 'LeaveApproval', 'TeamVerlofgoedkeuring', 'TeamLeaveGroupApproval', 'ExpenseApproval', 'TeamDeclaratiegoedkeuring', 'PlanningGroup', 'PayrollGroup', 'Payslips', 'PayrollRuns', 'ProformaPayslipMenu', 'Employees'] as $shown) {
			self::assertContains($shown, $visible, $shown . ' must stay visible in standard mode');
		}
	}//end testStandardModeSeesEveryMultiPersonEntry()

	/**
	 * An eenmanszaak_no_payroll caller sees no payroll group entries and no pro-forma payslip.
	 *
	 * @spec openspec/specs/single-person-modes/spec.md#scenario-an-eenmanszaak_no_payroll-caller-sees-no-payroll-menus
	 *
	 * @return void
	 */
	public function testNoPayrollModeHidesPayrollMenus(): void {
		$visible = $this->visibleIds('eenmanszaak_no_payroll');

		foreach (['PayrollGroup', 'Payslips', 'PayrollRuns', 'ProformaPayslipMenu'] as $hidden) {
			self::assertNotContains($hidden, $visible);
		}
	}//end testNoPayrollModeHidesPayrollMenus()

	/**
	 * A dga_single_person caller still sees the payroll entries.
	 *
	 * @spec openspec/specs/single-person-modes/spec.md#scenario-a-dga_single_person-caller-still-sees-salarissen
	 *
	 * @return void
	 */
	public function testSinglePersonModeStillSeesPayroll(): void {
		$visible = $this->visibleIds('dga_single_person');

		foreach (['PayrollGroup', 'Payslips', 'PayrollRuns', 'ProformaPayslipMenu'] as $shown) {
			self::assertContains($shown, $visible);
		}
	}//end testSinglePersonModeStillSeesPayroll()
}//end class
