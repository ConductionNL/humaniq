<?php

/**
 * Humaniq Leave Approval Step Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lifecycle guard on `approve-manager`, `approve` and `reject` of a leave
 * request. It first asks NoSelfApprovalGuard (nobody decides on their own
 * request), then decides which step applies:
 *
 * - a leave type that needs HR (`requiresHrApproval`, or more hours than its
 *   `hrApprovalAboveHours`) goes `submitted -> manager-approved -> approved`,
 *   so a direct `approve` from `submitted` is refused;
 * - a type that needs no HR goes straight to `approved`, so
 *   `approve-manager` is refused;
 * - from `manager-approved`, `approve` and `reject` need HR rights (a member
 *   of `humaniq-hr` or a Nextcloud administrator) and a different person than
 *   the manager who approved.
 *
 * Fails closed: when the leave types cannot be read, nothing is approved.
 *
 * @category Lifecycle
 * @package  OCA\Humaniq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leave-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Lifecycle;

use OCA\Humaniq\Service\HumaniqRoles;
use OCA\Humaniq\Service\LeaveTypeResolver;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use OCA\OpenRegister\Lifecycle\LifecycleTransitionGuardInterface;
use OCP\IGroupManager;
use Override;

/**
 * Which approval step a leave request is at, and who may take it.
 *
 * @spec openspec/specs/leave-management/spec.md
 */
final class LeaveApprovalStepGuard implements LifecycleTransitionGuardInterface {

	public const ACTION_APPROVE_MANAGER = 'approve-manager';
	public const STATUS_MANAGER_APPROVED = 'manager-approved';

	/**
	 * Matches a request to its leave type.
	 *
	 * @var LeaveTypeResolver
	 */
	private readonly LeaveTypeResolver $resolver;

	/**
	 * Who holds the HR role.
	 *
	 * @var HumaniqRoles
	 */
	private readonly HumaniqRoles $roles;

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $gateway      Reads the leave types.
	 * @param IGroupManager        $groupManager The HR check: the humaniq-hr group or an administrator.
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
		IGroupManager $groupManager,
	) {
		$this->resolver = new LeaveTypeResolver();
		$this->roles    = new HumaniqRoles(groupManager: $groupManager);
	}//end __construct()

	/**
	 * Allow or refuse one step on a leave request, judged on its stored status.
	 *
	 * OpenRegister hands a guard the incoming data, whose status is already the
	 * transition's target, so the step is read from the stored object: its
	 * status and its earlier decisions. The rest (leave type, hours) is the
	 * stored request with the incoming data over it, except who the request
	 * belongs to and who proposed it, which also come from the stored request.
	 *
	 * @param LifecycleGuardContext $context The incoming data, the stored request, the action and the caller.
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/specs/leave-management/spec.md
	 */
	#[Override]
	public function checkTransition(LifecycleGuardContext $context): GuardResult {
		$stored  = $context->storedData();
		$request = array_merge($stored, $context->object);
		$request['status']    = ($stored['status'] ?? '');
		$request['decisions'] = ($stored['decisions'] ?? []);
		foreach (['employeeId', 'userId', 'employeeUserId', 'proposedBy'] as $field) {
			unset($request[$field]);
			if (array_key_exists($field, $stored) === true) {
				$request[$field] = $stored[$field];
			}
		}

		return $this->check(object: $request, action: $context->action, userId: $context->userId);
	}//end checkTransition()

	/**
	 * Allow or refuse one step on a leave request.
	 *
	 * Callers that only have one array must pass the request at its current
	 * (stored) status; OpenRegister itself calls checkTransition().
	 *
	 * @param array<string, mixed> $object The leave request as stored, at its current status.
	 * @param string               $action approve-manager, approve or reject.
	 * @param string               $userId The acting user.
	 *
	 * @return GuardResult
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) GuardResult exposes only the static
	 *  allow()/deny() factories mandated by OpenRegister's contract.
	 *
	 * @spec openspec/specs/leave-management/spec.md
	 */
	#[Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		$selfApproval = (new NoSelfApprovalGuard())->check($object, $action, $userId);
		if ($selfApproval->isAllowed() === false) {
			return $selfApproval;
		}

		if ((string)($object['status'] ?? '') === self::STATUS_MANAGER_APPROVED) {
			if ($action === self::ACTION_APPROVE_MANAGER) {
				return GuardResult::deny('De manager heeft deze aanvraag al goedgekeurd; HR beslist nu.');
			}

			return $this->hrStep(object: $object, userId: $userId);
		}

		return $this->managerStep(object: $object, action: $action);
	}//end check()

	/**
	 * The manager's step, from `submitted`.
	 *
	 * @param array<string, mixed> $object The leave request.
	 * @param string               $action The action.
	 *
	 * @return GuardResult
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) GuardResult exposes only the static
	 *  allow()/deny() factories mandated by OpenRegister's contract.
	 */
	private function managerStep(array $object, string $action): GuardResult {
		if ($action === 'reject') {
			return GuardResult::allow();
		}

		$needsHr = $this->needsHr(object: $object);
		if ($needsHr === null) {
			return GuardResult::deny('De verlofsoorten konden niet worden gelezen, dus de goedkeuringsstap is niet bepaald. Probeer het later opnieuw.');
		}

		$wrongRoute = $this->wrongRoute(action: $action, needsHr: $needsHr);
		return ($wrongRoute === null) ? GuardResult::allow() : GuardResult::deny($wrongRoute);
	}//end managerStep()

	/**
	 * Why an approval action does not fit the leave type's routing, or null when it does.
	 *
	 * @param string $action  The action.
	 * @param bool   $needsHr Whether the leave type needs HR's approval after the manager's.
	 *
	 * @return string|null The refusal.
	 */
	private function wrongRoute(string $action, bool $needsHr): ?string {
		if ($action === self::ACTION_APPROVE_MANAGER && $needsHr === false) {
			return 'Deze verlofsoort heeft geen goedkeuring door HR nodig; keur de aanvraag direct goed.';
		}

		if ($action === 'approve' && $needsHr === true) {
			return 'Deze aanvraag moet na de manager ook door HR worden goedgekeurd; gebruik "Goedkeuren als manager".';
		}

		return null;
	}//end wrongRoute()

	/**
	 * HR's step, from `manager-approved`: HR rights (the humaniq-hr group or an
	 * administrator), and not the manager who approved.
	 *
	 * @param array<string, mixed> $object The leave request, waiting for HR.
	 * @param string               $userId The acting user.
	 *
	 * @return GuardResult
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) GuardResult exposes only the static
	 *  allow()/deny() factories mandated by OpenRegister's contract.
	 */
	private function hrStep(array $object, string $userId): GuardResult {
		if ($this->roles->isHr($userId) === false) {
			return GuardResult::deny('Alleen HR mag deze stap nemen.');
		}

		if (in_array($userId, self::managerApprovers(object: $object), true) === true) {
			return GuardResult::deny('U heeft deze aanvraag al als manager goedgekeurd; iemand anders van HR moet beslissen.');
		}

		return GuardResult::allow();
	}//end hrStep()

	/**
	 * Whether the request's leave type needs HR after the manager, or null when
	 * the types cannot be read.
	 *
	 * @param array<string, mixed> $object The leave request.
	 *
	 * @return bool|null
	 */
	private function needsHr(array $object): ?bool {
		try {
			$types = $this->gateway->loadAll('LeaveType');
		} catch (\Throwable $e) {
			return null;
		}

		$type = $this->resolver->resolve(request: $object, types: $types);
		if ($type === null) {
			return false;
		}

		if (($type['requiresHrApproval'] ?? false) === true) {
			return true;
		}

		return $this->aboveHrThreshold(type: $type, object: $object);
	}//end needsHr()

	/**
	 * Whether the request's hours exceed the type's HR-approval threshold.
	 *
	 * @param array<string, mixed> $type   The leave type.
	 * @param array<string, mixed> $object The leave request.
	 *
	 * @return bool
	 */
	private function aboveHrThreshold(array $type, array $object): bool {
		$above = ($type['hrApprovalAboveHours'] ?? null);
		$hours = ($object['hours'] ?? null);

		return is_numeric($above) === true && is_numeric($hours) === true && (float)$hours > (float)$above;
	}//end aboveHrThreshold()

	/**
	 * Who approved this request at the manager step.
	 *
	 * @param array<string, mixed> $object The leave request.
	 *
	 * @return list<string>
	 */
	private static function managerApprovers(array $object): array {
		$approvers = [];
		$decisions = ($object['decisions'] ?? []);
		if (is_array($decisions) === false) {
			return $approvers;
		}

		foreach ($decisions as $decision) {
			if (self::isManagerApproval($decision) === true) {
				$approvers[] = (string)($decision['by'] ?? '');
			}
		}

		return $approvers;
	}//end managerApprovers()

	/**
	 * Whether a decision is an approval at the manager step.
	 *
	 * @param mixed $decision The decision entry.
	 *
	 * @return bool
	 */
	private static function isManagerApproval(mixed $decision): bool {
		return is_array($decision) === true && ($decision['step'] ?? '') === 'manager' && ($decision['decision'] ?? '') === 'approved';
	}//end isManagerApproval()
}//end class
