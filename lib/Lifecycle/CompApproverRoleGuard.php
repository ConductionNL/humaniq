<?php

/**
 * Humaniq CompApproverRoleGuard
 *
 * Gates the `approve` transition of a CompAdjustment: the approval of a pay
 * change counts as the salary approval itself, so it SHALL be given by the
 * approver role that the administration's ChangeApprovalRule for
 * `grossMonthlySalary` names (the `salaris` kind on a stock install). The
 * two-person rule of NoSelfApprovalGuard applies first. When no rule with an
 * approver covers the salary, any second person who may run the transition
 * approves, as before. When the employee or the rules cannot be read, the
 * approval is refused: fail closed.
 *
 * @category Lifecycle
 * @package  OCA\Humaniq\Lifecycle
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
 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Lifecycle;

use OCA\Humaniq\Kernel\Contracts\ChangeApprovalRulesInterface;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;

/**
 * Only the salary rule's approver role approves a pay change.
 *
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-004
 */
class CompApproverRoleGuard implements LifecycleGuardInterface {

	/**
	 * The Employee field a CompAdjustment changes when it takes effect.
	 *
	 * @var string
	 */
	public const SALARY_FIELD = 'grossMonthlySalary';

	/**
	 * Constructor.
	 *
	 * @param ChangeApproverRoleGuard      $role    Who holds an approver role in an administration.
	 * @param ChangeApprovalRulesInterface $rules   The rule per kind of change.
	 * @param RecordStoreInterface         $records Loads the employee the adjustment is for.
	 */
	public function __construct(
		private readonly ChangeApproverRoleGuard $role,
		private readonly ChangeApprovalRulesInterface $rules,
		private readonly RecordStoreInterface $records,
	) {

	}//end __construct()

	/**
	 * Allow the approval only for a second person holding the salary rule's
	 * approver role in the employee's administration.
	 *
	 * @param array<string, mixed> $object The CompAdjustment.
	 * @param string               $action The transition (approve).
	 * @param string               $userId The acting user.
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-004
	 */
	public function check(array $object, string $action, string $userId): GuardResult {
		$twoPerson = (new NoSelfApprovalGuard())->check($object, $action, $userId);
		if ($twoPerson->isAllowed() === false) {
			return $twoPerson;
		}

		return $this->roleDecision(object: $object, userId: $userId);
	}//end check()

	/**
	 * The salary rule's approver role decides, for a second person.
	 *
	 * @param array<string, mixed> $object The CompAdjustment.
	 * @param string               $userId The acting user.
	 *
	 * @return GuardResult
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) GuardResult exposes only the static allow()/deny() factories.
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-004
	 */
	private function roleDecision(array $object, string $userId): GuardResult {
		$employeeId = trim((string)($object['employeeId'] ?? ''));
		try {
			$employee = $employeeId === '' ? null : $this->records->findObjectData($employeeId, 'Employee');
			if ($employee === null) {
				return GuardResult::deny('De medewerker van deze salarisaanpassing kon niet worden geladen; goedkeuren is geweigerd.');
			}

			$administrationId = (string)($employee['administrationId'] ?? '');
			$rules = $this->rules->forAdministration($administrationId);
		} catch (\Throwable $e) {
			return GuardResult::deny('De goedkeuringsregels voor salariswijzigingen konden niet worden gelezen; goedkeuren is geweigerd. Probeer het later opnieuw.');
		}

		$kind = $this->rules->guardingKind(self::SALARY_FIELD, $rules);
		if ($kind === null) {
			return GuardResult::allow();
		}

		$approverRole = (string)$rules[$kind]['approverRole'];
		$decision = $this->role->check(
			[
				'approverRole' => $approverRole,
				'administrationId' => $administrationId,
				'managerUserId' => $object['managerUserId'] ?? null,
				'userId' => $object['employeeUserId'] ?? null,
				'requestedBy' => $object['proposedBy'] ?? null,
			],
			'approve',
			$userId
		);
		if ($decision->isAllowed() === true) {
			return $decision;
		}

		if ($approverRole === 'manager') {
			return GuardResult::deny(sprintf('Een wijziging van %s wordt goedgekeurd door de leidinggevende van deze medewerker.', $kind));
		}

		return GuardResult::deny(sprintf('Een wijziging van %s moet worden goedgekeurd door iemand met de rol %s in deze administratie.', $kind, $approverRole));
	}//end roleDecision()

}//end class
