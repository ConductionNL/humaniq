<?php

/**
 * Unit tests for CompApproverRoleGuard.
 *
 * Approving a CompAdjustment is the salary approval, so it needs the approver
 * role that the salary rule of the employee's administration names: an
 * accountant on an accountant rule, never an hr user there, the manager on a
 * manager rule, any second person when no rule covers the salary, and never
 * the proposer or the employee. Missing employee or unreadable rules: refused.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Lifecycle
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
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Lifecycle;

use OCA\Humaniq\Kernel\Contracts\ChangeApprovalRulesInterface;
use OCA\Humaniq\Lifecycle\ChangeApproverRoleGuard;
use OCA\Humaniq\Lifecycle\CompApproverRoleGuard;
use OCA\Humaniq\Lifecycle\NoSelfApprovalGuard;
use OCA\Humaniq\Service\AdministrationService;
use OCA\Humaniq\Service\ChangeApprovalRules;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

/**
 * Who may approve a pay change.
 */
class CompApproverRoleGuardTest extends TestCase {

	/**
	 * hr.user is hr in ADM-001, acc.user accountant in ADM-001, acc.other
	 * accountant in ADM-002; root is a Nextcloud administrator.
	 *
	 * @var array<string, list<array<string, string>>>
	 */
	private const ROLES = [
		'hr.user' => [['administrationId' => 'ADM-001', 'name' => 'Demo', 'role' => 'hr', 'mode' => 'standard']],
		'acc.user' => [['administrationId' => 'ADM-001', 'name' => 'Demo', 'role' => 'accountant', 'mode' => 'standard']],
		'acc.other' => [['administrationId' => 'ADM-002', 'name' => 'Other', 'role' => 'accountant', 'mode' => 'standard']],
	];

	/**
	 * The guard over a set of ChangeApprovalRule rows.
	 *
	 * @param list<array<string, mixed>>|null $ruleRows The rule rows, or null when reading them fails.
	 * @param array<string, mixed>|null       $employee The employee the adjustment is for.
	 *
	 * @return CompApproverRoleGuard
	 */
	private function guard(?array $ruleRows, ?array $employee = ['id' => 'emp-1', 'administrationId' => 'ADM-001']): CompApproverRoleGuard {
		$records = $this->createMock(RecordStoreInterface::class);
		$records->method('findObjectData')->willReturn($employee);
		$records->method('loadAll')->willReturnCallback(static function () use ($ruleRows): array {
			if ($ruleRows === null) {
				throw new \RuntimeException('register unavailable');
			}

			return $ruleRows;
		});

		$administrations = $this->createMock(AdministrationService::class);
		$administrations->method('accessibleAdministrations')->willReturnCallback(static fn (string $uid): array => (self::ROLES[$uid] ?? []));
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'root');

		return new CompApproverRoleGuard(
			noSelf: new NoSelfApprovalGuard(),
			role: new ChangeApproverRoleGuard(administrations: $administrations, groupManager: $groups),
			rules: new ChangeApprovalRules(gateway: $records),
			records: $records
		);
	}//end guard()

	/**
	 * The shipped salary rule under one approver role.
	 *
	 * @param string $role The approver role.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function salaryRule(string $role): array {
		return [['changeKind' => 'salaris', 'fields' => ['grossMonthlySalary'], 'approverRole' => $role]];
	}//end salaryRule()

	/**
	 * A proposed adjustment by manager m.jansen for employee a.visser.
	 *
	 * @return array<string, mixed>
	 */
	private static function adjustment(): array {
		return [
			'id' => 'adj-1',
			'employeeId' => 'emp-1',
			'employeeUserId' => 'a.visser',
			'proposedBy' => 'm.jansen',
			'managerUserId' => 'm.jansen',
			'status' => 'proposed',
		];
	}//end adjustment()

	/**
	 * The accountant of the employee's administration approves; an hr user
	 * and an accountant of another administration do not.
	 *
	 * @return void
	 */
	public function testOnlyTheSalaryRulesRoleApproves(): void {
		$guard = $this->guard(self::salaryRule('accountant'));

		$this->assertTrue($guard->check(self::adjustment(), 'approve', 'acc.user')->isAllowed());
		$this->assertTrue($guard->check(self::adjustment(), 'approve', 'root')->isAllowed());

		$hr = $guard->check(self::adjustment(), 'approve', 'hr.user');
		$this->assertFalse($hr->isAllowed());
		$this->assertStringContainsString('salaris', (string)$hr->getMessage());
		$this->assertStringContainsString('accountant', (string)$hr->getMessage());
		$this->assertFalse($guard->check(self::adjustment(), 'approve', 'acc.other')->isAllowed());
	}//end testOnlyTheSalaryRulesRoleApproves()

	/**
	 * The two-person rule comes first, even for the right role.
	 *
	 * @return void
	 */
	public function testTheProposerAndTheEmployeeNeverApprove(): void {
		$guard = $this->guard(self::salaryRule('none'));

		$this->assertFalse($guard->check(self::adjustment(), 'approve', 'm.jansen')->isAllowed());
		$this->assertFalse($guard->check(self::adjustment(), 'approve', 'a.visser')->isAllowed());
		$this->assertFalse($guard->check(self::adjustment(), 'approve', '')->isAllowed());
	}//end testTheProposerAndTheEmployeeNeverApprove()

	/**
	 * Without a rule that has an approver for the salary, any second person
	 * who may run the transition approves, as before.
	 *
	 * @return void
	 */
	public function testNoSalaryApproverLeavesTheTwoPersonRule(): void {
		$this->assertTrue($this->guard(self::salaryRule('none'))->check(self::adjustment(), 'approve', 'hr.user')->isAllowed());
		$this->assertTrue($this->guard([])->check(self::adjustment(), 'approve', 'hr.user')->isAllowed());
	}//end testNoSalaryApproverLeavesTheTwoPersonRule()

	/**
	 * An administration's own rule overrides the general one.
	 *
	 * @return void
	 */
	public function testTheAdministrationsOwnRuleCounts(): void {
		$rows = array_merge(
			self::salaryRule('accountant'),
			[['changeKind' => 'salaris', 'fields' => ['grossMonthlySalary'], 'approverRole' => 'hr', 'administrationId' => 'ADM-001']]
		);
		$guard = $this->guard($rows);

		$this->assertTrue($guard->check(self::adjustment(), 'approve', 'hr.user')->isAllowed());
		$this->assertFalse($guard->check(self::adjustment(), 'approve', 'acc.user')->isAllowed());
	}//end testTheAdministrationsOwnRuleCounts()

	/**
	 * On a manager rule only the employee's manager approves; the proposer
	 * being that manager still refuses.
	 *
	 * @return void
	 */
	public function testAManagerRuleNeedsTheManager(): void {
		$guard = $this->guard(self::salaryRule('manager'));
		$adjustment = array_merge(self::adjustment(), ['proposedBy' => 'hr.user', 'managerUserId' => 'm.jansen']);

		$this->assertTrue($guard->check($adjustment, 'approve', 'm.jansen')->isAllowed());
		$denied = $guard->check($adjustment, 'approve', 'acc.user');
		$this->assertFalse($denied->isAllowed());
		$this->assertStringContainsString('leidinggevende', (string)$denied->getMessage());
	}//end testAManagerRuleNeedsTheManager()

	/**
	 * Unreadable rules or an unknown employee: refused.
	 *
	 * @return void
	 */
	public function testItFailsClosed(): void {
		$this->assertFalse($this->guard(null)->check(self::adjustment(), 'approve', 'acc.user')->isAllowed());
		$this->assertFalse($this->guard(self::salaryRule('accountant'), null)->check(self::adjustment(), 'approve', 'root')->isAllowed());
	}//end testItFailsClosed()

}//end class
