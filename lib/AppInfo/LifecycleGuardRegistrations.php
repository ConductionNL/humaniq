<?php

/**
 * Humaniq lifecycle guard registrations
 *
 * The OpenRegister lifecycle guards humaniq registers, each keyed by its FQCN
 * so OpenRegister's LifecycleGuardRegistry resolves the `requires` tags on the
 * register's transitions. Split out of Application::register() so the
 * bootstrap stays a short list of registrations.
 *
 * @category AppInfo
 * @package  OCA\Humaniq\AppInfo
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
 * @spec openspec/specs/hrm-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\AppInfo;

use OCA\Humaniq\Lifecycle\ChangeApproverRoleGuard;
use OCA\Humaniq\Lifecycle\CompApproverRoleGuard;
use OCA\Humaniq\Lifecycle\CompEffectiveDateGuard;
use OCA\Humaniq\Lifecycle\DecisionReasonGuard;
use OCA\Humaniq\Lifecycle\HandoffCloseGuard;
use OCA\Humaniq\Lifecycle\HandoffReleaseGuard;
use OCA\Humaniq\Lifecycle\HrReopenGuard;
use OCA\Humaniq\Lifecycle\IkbSpendApprovalGuard;
use OCA\Humaniq\Lifecycle\LeaveBuySellApprovalGuard;
use OCA\Humaniq\Lifecycle\LoonaangifteMessageGuard;
use OCA\Humaniq\Lifecycle\LeaveApprovalStepGuard;
use OCA\Humaniq\Lifecycle\LeaveTypeConditionGuard;
use OCA\Humaniq\Lifecycle\LeaveWithdrawGuard;
use OCA\Humaniq\Lifecycle\LeaveSettlementPeriodGuard;
use OCA\Humaniq\Lifecycle\NoSelfApprovalGuard;
use OCA\Humaniq\Lifecycle\PayrollRunApprovedGuard;
use OCA\Humaniq\Lifecycle\PensionMessageGuard;
use OCA\Humaniq\Lifecycle\ReviewSignOffGuard;
use OCA\Humaniq\Lifecycle\RightToWorkGuard;
use OCA\Humaniq\Lifecycle\RosterCompetenceGuard;
use OCA\Humaniq\Lifecycle\SurveyOpenGuard;
use OCA\Humaniq\Lifecycle\TimesheetNotEmptyGuard;
use OCA\Humaniq\Lifecycle\TimesheetReopenGuard;
use OCA\Humaniq\Lifecycle\UbdReportReadyGuard;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\RosterCheckService;
use OCA\Humaniq\Service\PensionMessageService;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers humaniq's OpenRegister lifecycle guards from Application::register().
 *
 * @spec exclude composition root — registers guards owned by many capabilities; each registration cites its own change in the adjacent comment
 */
final class LifecycleGuardRegistrations {

	/**
	 * Register every lifecycle guard.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — registers guards owned by many capabilities; each registration cites its own change in the adjacent comment
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerSeparationOfDutyGuards(context: $context);
		$this->registerTimesheetGuards(context: $context);
		$this->registerLeaveRequestGuards(context: $context);
		$this->registerDecisionGuards(context: $context);
		$this->registerLeaveSettlementGuards(context: $context);
		$this->registerRightToWorkGuard(context: $context);
		$this->registerWorkflowGuards(context: $context);

	}//end register()

	/**
	 * Separation of duties, the record-store guards and the change approver role.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — registers guards owned by many capabilities; each cites its own change in the adjacent comment
	 */
	private function registerSeparationOfDutyGuards(IRegistrationContext $context): void {
		// OpenRegister lifecycle guard for the Timesheet/Expense approve+reject
		// transitions (separation of duties — no self-approval). Registered keyed
		// by its FQCN so OpenRegister's LifecycleGuardRegistry resolves the
		// `requires` tag declared on the transitions. The guard has no app
		// dependencies, so a plain construction closure suffices.
		$context->registerService(NoSelfApprovalGuard::class, static fn ($c): NoSelfApprovalGuard => new NoSelfApprovalGuard());
		$this->registerRecordStoreGuards(context: $context);

		// people-record-change-approval D2: only the approver role of a change
		// request's kind decides on it. Keyed by its FQCN for the `requires`
		// tag on EmployeeChangeRequest's goedkeuren and afwijzen.
		$context->registerService(
			ChangeApproverRoleGuard::class,
			static function ($c): ChangeApproverRoleGuard {
				return new ChangeApproverRoleGuard(
					administrations: $c->get(\OCA\Humaniq\Service\AdministrationService::class),
					groupManager: $c->get(\OCP\IGroupManager::class)
				);
			}
		);

	}//end registerSeparationOfDutyGuards()

	/**
	 * The approved-run, timesheet and review sign-off guards.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — registers guards owned by many capabilities; each cites its own change in the adjacent comment
	 */
	private function registerTimesheetGuards(IRegistrationContext $context): void {
		// OpenRegister lifecycle guard for the PensionFiling `controleren` transition
		// (pension-filing-upa-mvp) — denies review unless the referenced PayrollRun is
		// approved/posted/paid. Unlike NoSelfApprovalGuard this guard loads the
		// referenced run, so it needs the container (lazy ObjectService resolution)
		// and IAppConfig (register slug), both autowired here.
		$context->registerService(
			PayrollRunApprovedGuard::class,
			static function ($c): PayrollRunApprovedGuard {
				return new PayrollRunApprovedGuard(
					container: $c,
					appConfig: $c->get(\OCP\IAppConfig::class)
				);
			}
		);

		// OpenRegister lifecycle guard for the Timesheet `submit` transition
		// (hours-process-redesign): an empty timesheet — no bookings, or zero
		// hours — cannot be submitted. Stateless (reads only the payload passed
		// to check()), constructed exactly like NoSelfApprovalGuard, keyed by
		// its FQCN so OpenRegister's LifecycleGuardRegistry resolves the
		// `requires` tag declared on the `submit` transition.
		$context->registerService(TimesheetNotEmptyGuard::class, static fn ($c): TimesheetNotEmptyGuard => new TimesheetNotEmptyGuard());
		$context->registerService(TimesheetReopenGuard::class, static fn ($c): TimesheetReopenGuard => new TimesheetReopenGuard($c->get(\OCA\Humaniq\Service\RecordStoreInterface::class)));

		// matrix-rows-without-a-requirement REQ-PRV-007: only the reviewed employee
		// signs their review (`ondertekenen` on PerformanceReview), keyed by its FQCN.
		$context->registerService(ReviewSignOffGuard::class, static fn ($c): ReviewSignOffGuard => new ReviewSignOffGuard());

	}//end registerTimesheetGuards()

	/**
	 * The leave request guards: the leave type's conditions and the approval step.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — registers guards owned by many capabilities; each cites its own change in the adjacent comment
	 */
	private function registerLeaveRequestGuards(IRegistrationContext $context): void {
		// OpenRegister lifecycle guard for the LeaveRequest `submit` transition
		// (leave-against-a-department-schedule REQ-LVM-T02): a type that needs a
		// reason, a document or a shorter notice refuses the submit and names the
		// condition. It loads the administered LeaveTypes, so it takes the shared
		// register gateway; keyed by its FQCN so OpenRegister's
		// LifecycleGuardRegistry resolves the `requires` tag on that transition.
		$context->registerService(LeaveTypeConditionGuard::class, static fn ($c): LeaveTypeConditionGuard => new LeaveTypeConditionGuard(gateway: $c->get(\OCA\Humaniq\Service\HoursRegisterGateway::class)));

		// leave-approval-steps-and-history D2: the guard on approve-manager,
		// approve and reject of a LeaveRequest; keyed by its FQCN for the
		// LifecycleGuardRegistry, like the guard above.
		$context->registerService(LeaveApprovalStepGuard::class, static fn ($c): LeaveApprovalStepGuard => new LeaveApprovalStepGuard(gateway: $c->get(\OCA\Humaniq\Service\HoursRegisterGateway::class), groupManager: $c->get(\OCP\IGroupManager::class)));

		// The guard on withdraw of a LeaveRequest: only the employee, and approved
		// leave only until its first day; keyed by its FQCN like the guards above.
		$context->registerService(LeaveWithdrawGuard::class, static fn ($c): LeaveWithdrawGuard => new LeaveWithdrawGuard());

	}//end registerLeaveRequestGuards()

	/**
	 * The compensation effective-date and decision-reason guards.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — registers guards owned by many capabilities; each cites its own change in the adjacent comment
	 */
	private function registerDecisionGuards(IRegistrationContext $context): void {
		// OpenRegister lifecycle guard for the CompAdjustment `effectuate` transition
		// (comp-cycles) — fail-closed on the adjustment's own effectiveDate. Stateless
		// (reads only the payload passed to check()), so it is constructed exactly
		// like NoSelfApprovalGuard, keyed by its FQCN so OpenRegister's
		// LifecycleGuardRegistry resolves the `requires` tag declared on the
		// `effectuate` transition.
		$context->registerService(
			CompEffectiveDateGuard::class,
			static function (): CompEffectiveDateGuard {
				return new CompEffectiveDateGuard();
			}
		);

		// OpenRegister lifecycle guard for the CompAdjustment `refuse` transition
		// (comp-collective-raise-and-step-increase D6): a refusal needs a reason
		// and a decider who did not propose it. Stateless, so it is built like
		// NoSelfApprovalGuard, which it chains.
		$context->registerService(
			DecisionReasonGuard::class,
			static function (): DecisionReasonGuard {
				return new DecisionReasonGuard(new NoSelfApprovalGuard());
			}
		);

	}//end registerDecisionGuards()

	/**
	 * The buy/sell leave approval and settlement-period guards.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — registers guards owned by many capabilities; each cites its own change in the adjacent comment
	 */
	private function registerLeaveSettlementGuards(IRegistrationContext $context): void {
		// OpenRegister lifecycle guard for the LeaveTransaction `approve` transition
		// (leave-buy-sell) — delegates to NoSelfApprovalGuard, then for a sell
		// resolves the referenced LeaveBalance and denies on insufficient
		// bovenwettelijkHours. Loads a cross-object balance, so it needs the
		// container (lazy ObjectService resolution) and IAppConfig (register slug),
		// the same shape as PayrollRunApprovedGuard.
		$context->registerService(
			LeaveBuySellApprovalGuard::class,
			static function ($c): LeaveBuySellApprovalGuard {
				return new LeaveBuySellApprovalGuard(
					container: $c,
					appConfig: $c->get(\OCP\IAppConfig::class)
				);
			}
		);

		// OpenRegister lifecycle guard for the LeaveTransaction `settle` transition
		// (leave-buy-sell) — fail-closed on the transaction's own settlementPeriod.
		// Stateless (reads only the payload passed to check()), constructed exactly
		// like CompEffectiveDateGuard, keyed by its FQCN so OpenRegister's
		// LifecycleGuardRegistry resolves the `requires` tag declared on the
		// `settle` transition.
		$context->registerService(LeaveSettlementPeriodGuard::class, static fn ($c): LeaveSettlementPeriodGuard => new LeaveSettlementPeriodGuard());

	}//end registerLeaveSettlementGuards()

	/**
	 * The right-to-work guard.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — registers guards owned by many capabilities; each cites its own change in the adjacent comment
	 */
	private function registerRightToWorkGuard(IRegistrationContext $context): void {
		// people-dossier-completeness D5: an onboarding case does not reach the
		// first working day (gereed_melden, starten) without a passing
		// right-to-work check dated on or before its start date. Keyed by its
		// FQCN for the `requires` tag on those Onboarding transitions.
		$context->registerService(
			RightToWorkGuard::class,
			static function ($c): RightToWorkGuard {
				return new RightToWorkGuard(
					gateway: $c->get(\OCA\Humaniq\Service\HoursRegisterGateway::class),
					rule: $c->get(\OCA\Humaniq\Kernel\Contracts\RightToWorkServiceInterface::class)
				);
			}
		);

	}//end registerRightToWorkGuard()

	/**
	 * The roster, handoff, report, filing message and survey guards.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — registers guards owned by many capabilities; each cites its own change in the adjacent comment
	 */
	private function registerWorkflowGuards(IRegistrationContext $context): void {
		// OpenRegister lifecycle guard for the Roster `publiceren` transition
		// (REQ-ROST-C02, humaniq#512): a roster that puts someone on a shift
		// they are not qualified for on that date does not publish. It reuses
		// RosterCheckService's competence cross-check, so the refusal and
		// `occ humaniq:roster:check` read the same findings. Keyed by its FQCN
		// so OpenRegister's LifecycleGuardRegistry resolves the `requires` tag.
		$context->registerService(
			RosterCompetenceGuard::class,
			static function ($c): RosterCompetenceGuard {
				return new RosterCompetenceGuard(
					rosterCheck: $c->get(RosterCheckService::class)
				);
			}
		);

		$this->registerHandoffAndFilingGuards(context: $context);
	}//end registerWorkflowGuards()

	/**
	 * Register the payroll handoff, filing and survey guards, which need no services beyond the internal-write marker.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerHandoffAndFilingGuards(IRegistrationContext $context): void {
		// payroll-external-bureau-handoff D3, D4 (four eyes, no afsluiten over blocking findings); filings-ib47 D2 (UBD report ready only when valid).
		$context->registerService(HandoffReleaseGuard::class, static fn ($c): HandoffReleaseGuard => new HandoffReleaseGuard());
		$context->registerService(HandoffCloseGuard::class, static fn ($c): HandoffCloseGuard => new HandoffCloseGuard());
		$context->registerService(UbdReportReadyGuard::class, static fn ($c): UbdReportReadyGuard => new UbdReportReadyGuard());
		$context->registerService(LoonaangifteMessageGuard::class, static fn ($c): LoonaangifteMessageGuard => new LoonaangifteMessageGuard());
		$context->registerService(SurveyOpenGuard::class, static fn ($c): SurveyOpenGuard => new SurveyOpenGuard($c->get(InternalWriteMarker::class)));
	}//end registerHandoffAndFilingGuards()

	/**
	 * Register the lifecycle guards that read the register through the record store.
	 *
	 * hr-reopens-an-approved-claim: only HR outside the claim reopens an approved Expense.
	 * payroll-reservation-payouts D8: an individual choice budget spend is approved by
	 * someone other than the requester and never above the balance.
	 * filings-pension-upa-message D3: a PensionFiling is checked only on an approved
	 * run and with every employee in the fund's scheme reportable.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerRecordStoreGuards(IRegistrationContext $context): void {
		$context->registerService(HrReopenGuard::class, static fn ($c): HrReopenGuard => new HrReopenGuard($c->get(\OCA\Humaniq\Service\HumaniqRoles::class), $c->get(\OCA\Humaniq\Service\RecordStoreInterface::class)));
		$context->registerService(IkbSpendApprovalGuard::class, static fn ($c): IkbSpendApprovalGuard => new IkbSpendApprovalGuard(records: $c->get(\OCA\Humaniq\Service\RecordStoreInterface::class)));

		// An approved CompAdjustment counts as the salary approval, so its
		// approve transition needs the salary rule's approver role (decision
		// 29 Nov 2026 option c, comp-cycles REQ-COMP-004).
		$context->registerService(CompApproverRoleGuard::class, static fn ($c): CompApproverRoleGuard => new CompApproverRoleGuard(role: $c->get(ChangeApproverRoleGuard::class), rules: $c->get(\OCA\Humaniq\Kernel\Contracts\ChangeApprovalRulesInterface::class), records: $c->get(RecordStoreInterface::class)));
		$context->registerService(PensionMessageGuard::class, static fn ($c): PensionMessageGuard => new PensionMessageGuard(runApproved: $c->get(PayrollRunApprovedGuard::class), messages: new PensionMessageService(gateway: $c->get(RecordStoreInterface::class))));
	}//end registerRecordStoreGuards()
}//end class
