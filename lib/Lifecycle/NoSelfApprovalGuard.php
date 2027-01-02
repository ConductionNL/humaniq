<?php

/**
 * Humaniq NoSelfApprovalGuard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OpenRegister lifecycle guard shared by the Timesheet and Expense `approve`
 * and `reject` transitions, and by the PerformanceReview `vaststellen`
 * transition (performance-reviews-mvp). It enforces the one approval rule
 * that the declarative `x-openregister-lifecycle` state machine cannot
 * express on its own: separation of duties — the user approving, rejecting
 * or vaststellen a submitted timesheet / expense claim / beoordeling MUST
 * NOT be the employee who claimed it or is under review.
 *
 * The state machine (submitted → approved/rejected; besproken → vastgesteld)
 * and the field defaults are fully declarative in the register fragments;
 * this guard adds only the cross-actor check. Guards are read-only per
 * OpenRegister's contract — the approver/timestamp stamping happens through
 * the ordinary object write that carries the transition, not here.
 *
 * ⚠️ THE COMPARISON MUST STAY IN ONE IDENTIFIER NAMESPACE. This guard
 * originally compared `$object['employeeId']` (an Employee OBJECT uuid)
 * against `$userId` (a Nextcloud ACCOUNT uid such as `admin`). Those two
 * namespaces can never produce equal strings, so the guard allowed every
 * transition it was asked about: separation of duties was inert on
 * Timesheet, Expense and PerformanceReview alike, while every spec, schema
 * description and code comment asserted it was enforced. It was found by an
 * e2e that actually attempted a self-approval instead of trusting the
 * control. The claimant's ACCOUNT is `userId` — the denormalized copy of the
 * linked Employee's `nextcloudUserId` that mijn-hr-self-service already
 * requires on every approval-carrying schema (REQ-MHS-002) — so that is what
 * the acting uid is compared against.
 *
 * Referenced from the Timesheet / Expense schema
 * `x-openregister-lifecycle.transitions.{approve,reject}.requires` and from
 * the PerformanceReview schema
 * `x-openregister-lifecycle.transitions.vaststellen.requires`.
 *
 * @category Lifecycle
 * @package  OCA\Humaniq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-22-hrmq-timesheet-approval/specs/hrmq-timesheet-approval/spec.md
 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleTransitionGuardInterface;
use Override;

/**
 * Denies self-approval / self-rejection of a timesheet or expense claim.
 *
 * Fails closed: when the acting user cannot be identified, or the claiming
 * employee is unknown, the transition is denied rather than allowed on a guess.
 *
 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-002
 */
class NoSelfApprovalGuard implements LifecycleTransitionGuardInterface {

	/**
	 * The account fields that may not decide on their own object, in the order
	 * they are checked, with the refusal for each.
	 *
	 * @var array<string, string>
	 */
	private const SELF_DECISION_REFUSALS = [
		'userId'         => 'U mag uw eigen urenstaat of declaratie niet goedkeuren of afkeuren. Een andere medewerker (manager) moet dit doen.',
		'employeeUserId' => 'U mag geen besluit nemen over uw eigen salarisaanpassing.',
		'proposedBy'     => 'U heeft dit voorstel zelf gedaan en mag het niet goedkeuren of afwijzen. Een tweede persoon moet dit doen.',
	];
	use DecidesOnStoredOwnership;

	/**
	 * The fields that say whose object this is; read from the stored object, not the payload.
	 *
	 * @return array<int, string>
	 */
	#[Override]
	protected function storedOwnershipFields(): array {
		return ['employeeId', 'userId', 'employeeUserId', 'proposedBy'];
	}//end storedOwnershipFields()

	/**
	 * Authorise an approve/reject transition by enforcing separation of duties.
	 *
	 * @param array<string, mixed> $object The Timesheet/Expense payload at its current state.
	 * @param string $action The transition action ('approve' or 'reject').
	 * @param string $userId The uid of the manager performing the transition.
	 *
	 * @return GuardResult Allow when the acting user differs from the claiming
	 *                     employee; deny otherwise.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)          GuardResult exposes only the
	 *  static allow()/deny() factories mandated by OpenRegister's contract.
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $action is part of the
	 *  LifecycleGuardInterface signature; the same separation-of-duties rule
	 *  applies to both approve and reject.
	 *
	 * @spec openspec/changes/archive/2026-06-22-hrmq-timesheet-approval/specs/hrmq-timesheet-approval/spec.md
	 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-002
	 */
	#[Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		if ($userId === '') {
			return GuardResult::deny('U moet ingelogd zijn om goed te keuren of af te keuren.');
		}

		$employeeId = (string)($object['employeeId'] ?? '');
		if ($employeeId === '') {
			return GuardResult::deny('De indiener van deze declaratie/urenstaat is onbekend; goedkeuring is geweigerd.');
		}

		$refusal = $this->selfDecisionRefusal(object: $object, userId: $userId);
		if ($refusal !== null) {
			return GuardResult::deny($refusal);
		}

		// An empty `userId` on an identified claimant means that employee has
		// no Nextcloud account at all (humaniq seeds several), so the acting user
		// provably is not them — allow. This is NOT the unknown-claimant case,
		// which is denied above on the missing employeeId.
		return GuardResult::allow();
	}//end check()

	/**
	 * The refusal when the acting user is the claimant, the subject or the
	 * proposer of the object, or null.
	 *
	 * Compares ACCOUNT to ACCOUNT. `userId` is the denormalized Nextcloud uid
	 * of the claiming employee (REQ-MHS-002), stamped server-side and
	 * re-derived from employeeId on every write, so it cannot drift. A pay
	 * change (CompAdjustment) carries no `userId`: its subject's account is
	 * `employeeUserId` and its author is `proposedBy`, both Nextcloud uids.
	 * Neither may decide on it.
	 *
	 * @param array<string, mixed> $object The object being transitioned.
	 * @param string               $userId The acting user.
	 *
	 * @return string|null
	 */
	private function selfDecisionRefusal(array $object, string $userId): ?string {
		foreach (self::SELF_DECISION_REFUSALS as $field => $refusal) {
			$uid = trim((string)($object[$field] ?? ''));
			if ($uid !== '' && $uid === $userId) {
				return $refusal;
			}
		}

		return null;
	}//end selfDecisionRefusal()

}//end class
