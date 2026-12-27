<?php

/**
 * Humaniq object-lifecycle listener registrations
 *
 * The boot()-time half of the composition root: every listener humaniq
 * subscribes to OpenRegister's object events, each narrowed to the schemas it
 * reacts to. Split out of Application so the bootstrap stays a short list of
 * registrations; the order of the subscriptions is unchanged.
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\AppInfo;

use OCA\Humaniq\Kernel\Contracts\AnnouncementServiceInterface;
use OCA\Humaniq\Kernel\Contracts\HrLifecycleEventServiceInterface;
use OCA\Humaniq\Kernel\Contracts\ManagerDeputiesInterface;
use OCA\Humaniq\Kernel\Contracts\SideActivityRegisterInterface;
use OCA\Humaniq\Kernel\Contracts\TimeEntryEventServiceInterface;
use OCA\Humaniq\Listener\ActiveAdministrationStampListener;
use OCA\Humaniq\Listener\AdministrationAccessWriteGuard;
use OCA\Humaniq\Listener\ApprovalDecisionStampListener;
use OCA\Humaniq\Listener\ChangeRequestListener;
use OCA\Humaniq\Listener\EmployeeGuardedFieldListener;
use OCA\Humaniq\Listener\FieldAccessListener;
use OCA\Humaniq\Listener\FrequentAbsenceListener;
use OCA\Humaniq\Listener\HandoffIntakeListener;
use OCA\Humaniq\Listener\HrLifecycleEventListener;
use OCA\Humaniq\Listener\LearniqCredentialListener;
use OCA\Humaniq\Listener\LeaveApprovalListener;
use OCA\Humaniq\Listener\FilteredObjectSubscriptions;
use OCA\Humaniq\Listener\ManagerDeputyListener;
use OCA\Humaniq\Listener\PayrollAdjustmentLineGuard;
use OCA\Humaniq\Listener\ResourceBookingOverlapListener;
use OCA\Humaniq\Listener\ReviewSignOffStampListener;
use OCA\Humaniq\Listener\RightToWorkCheckListener;
use OCA\Humaniq\Listener\ScenarioMutationListener;
use OCA\Humaniq\Listener\ExitInterviewListener;
use OCA\Humaniq\Listener\CandidateEvaluationStampListener;
use OCA\Humaniq\Listener\DsrDeadlineListener;
use OCA\Humaniq\Listener\ReferralListener;
use OCA\Humaniq\Listener\ExpenseCategoryGuardListener;
use OCA\Humaniq\Listener\ExpenseManagerStampListener;
use OCA\Humaniq\Listener\ExpensePayoutFieldsListener;
use OCA\Humaniq\Listener\DeploymentPlanTotalsListener;
use OCA\Humaniq\Listener\ExpenseRouteListener;
use OCA\Humaniq\Listener\PayrollRunApprovedListener;
use OCA\Humaniq\Listener\CaoComponentOverrideListener;
use OCA\Humaniq\Listener\CostAllocationGuardListener;
use OCA\Humaniq\Listener\PayrollRunFindingStampListener;
use OCA\Humaniq\Listener\PensionParticipationOverlapListener;
use OCA\Humaniq\Listener\RecurringAllowanceStampListener;
use OCA\Humaniq\Listener\RosterAssignmentProjectionListener;
use OCA\Humaniq\Listener\RelationsCaseListener;
use OCA\Humaniq\Listener\AnnouncementConfirmationListener;
use OCA\Humaniq\Listener\SideActivityListener;
use OCA\Humaniq\Listener\TimeEntryStampListener;
use OCA\Humaniq\Listener\TimeEstimateListener;
use OCA\Humaniq\Listener\TimesheetAggregateListener;
use OCA\Humaniq\Listener\TimesheetApprovalListener;
use OCA\Humaniq\Listener\TimesheetEntryStateListener;
use OCA\Humaniq\Listener\TimesheetProcessStampListener;
use OCA\Humaniq\Listener\LeaveRequestProcessStampListener;
use OCA\Humaniq\Listener\TrainingRecordListener;
use OCA\Humaniq\Listener\TravelAmountListener;
use OCA\Humaniq\Listener\WorkingPatternOverlapListener;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Subscribes humaniq's object-lifecycle listeners from Application::boot().
 *
 * @spec exclude composition root — subscribes listeners owned by many capabilities; each subscription cites its own change in the adjacent comment
 */
final class ObjectListenerRegistrations {

	/**
	 * Subscribe every object-lifecycle listener, in the order boot() always used.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-002
	 * @spec openspec/specs/humaniq-timesheet-approval/spec.md#Requirement:-Process-fields-are-server-stamped-and-inert-to-client-input
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
	 */
	public function register(IEventDispatcher $dispatcher): void {
		$this->registerWorkAndAbsenceListeners(dispatcher: $dispatcher);
		$this->registerCaseAndPayrollListeners(dispatcher: $dispatcher);
		$this->registerDsrListeners(dispatcher: $dispatcher);

	}//end register()

	/**
	 * Data-subject-rights requests: the deadline is one calendar month after the request came in.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#requirement-a-dsrrequest-schema-shall-model-the-avg-data-subject-rights-request-lifecycle-req-dsr-001
	 */
	private function registerDsrListeners(IEventDispatcher $dispatcher): void {
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => DsrDeadlineListener::class, 'schemas' => [DsrDeadlineListener::SLUG]]);

	}//end registerDsrListeners()

	/**
	 * Timesheets, hours, leave, absence, travel, training, dossiers, side activities and relations cases.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — subscribes listeners owned by many capabilities; each cites its own change in the adjacent comment
	 */
	private function registerWorkAndAbsenceListeners(IEventDispatcher $dispatcher): void {
		// Time-entry capture (time-entry-capture): on a Timesheet crossing into
		// `approved`, emit the `nl.conduction.hrmq.timeentry.approved` CloudEvent so a
		// finance app (shillinq) can consume the approved hours for invoice-from-time /
		// WBSO. The listener is a thin OR adapter over TimeEntryEventService; it filters
		// to the Timesheet schema and the approval edge, and is fire-and-forget so a
		// missing consumer never fails the approval write (REQ-TEC-002).
		//
		// That Timesheet-schema filter is now also declared at REGISTRATION
		// time (TimeEntryEventService::TIMESHEET_SLUG, shipped by humaniq's own
		// register fragment lib/Settings/register.d/hr-timesheet.json as slug
		// `Timesheet`), so an unrelated app's object update no longer
		// constructs the listener — nor performs the SchemaMapper lookup
		// resolveSchemaSlug() needs to reject it. OpenRegister matches declared
		// slugs case-insensitively, and the listener's own strtolower() guard
		// stays in place as defence in depth. No register is declared: the
		// listener never inspects one.
		$this->registerFilteredObjectListener(dispatcher: $dispatcher, event: ObjectUpdatedEvent::class, listener: TimesheetApprovalListener::class, registers: null, schemas: [TimeEntryEventServiceInterface::TIMESHEET_SLUG]);
		$this->registerHoursListeners($dispatcher);
		$this->registerLeaveListeners($dispatcher);
		$this->registerAbsenceListeners($dispatcher);
		$this->registerTravelListeners($dispatcher);
		$this->registerTrainingListeners($dispatcher);
		$this->registerDossierListeners($dispatcher);
		$this->registerSideActivityListeners($dispatcher);
		$this->registerRelationsCaseListeners($dispatcher);

	}//end registerWorkAndAbsenceListeners()

	/**
	 * Cases, interviews, reviews, announcements, change requests, approvals, expenses, payroll and access.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — subscribes listeners owned by many capabilities; each cites its own change in the adjacent comment
	 */
	private function registerCaseAndPayrollListeners(IEventDispatcher $dispatcher): void {
		$this->registerExitInterviewListeners($dispatcher);
		$this->registerCandidateAssessmentListeners($dispatcher);

		// matrix-rows-without-a-requirement REQ-PRV-007: the reviewer's and the
		// employee's sign-off on a performance review, stamped by the server.
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => ReviewSignOffStampListener::class, 'schemas' => [ReviewSignOffStampListener::SLUG]]);
		$this->registerAnnouncementListener($dispatcher);
		$this->registerScenarioMutationListener($dispatcher);
		$this->registerChangeRequestListeners($dispatcher);
		$this->registerFieldAccessListener($dispatcher);
		$this->registerApprovalsInboxListeners($dispatcher);
		(new FilteredObjectSubscriptions())->register(fn (array $on) => $this->registerFilteredObjectListener(dispatcher: $dispatcher, event: $on['event'], listener: $on['listener'], registers: null, schemas: $on['schemas']));
		$this->registerOvertimeCreditListener($dispatcher);
		$this->registerExpensePayrollListeners($dispatcher);
		$this->registerHrLifecycleEventListener($dispatcher);
		$this->registerAdministrationAccessGuard($dispatcher);

	}//end registerCaseAndPayrollListeners()

	/**
	 * Register an object-lifecycle listener that declares its interest up front.
	 *
	 * OpenRegister's `ObjectEventSubscription` records the register/schema slugs
	 * a listener reacts to and routes dispatches through a single shared proxy,
	 * so an uninterested listener is neither constructed nor invoked. When
	 * OpenRegister is absent — humaniq carries no hard dependency on it — this
	 * degrades to the plain global registration it replaced, which is exactly
	 * the behaviour every listener had before.
	 *
	 * This MUST be called from boot(), never from register(). Nextcloud enables
	 * each app's autoloader immediately before calling that app's own
	 * register(), so during register() OpenRegister's classes are only
	 * autoloadable to apps that register after it — the class_exists() guard
	 * below would silently resolve to false purely because of this app's
	 * position in the enabled-app list, and the unfiltered fallback would look
	 * identical to a working narrowing. boot() runs only after every app's
	 * register() has completed, so the guard resolves regardless of ordering.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 * @param string $event OpenRegister event class name.
	 * @param string $listener Listener class name.
	 * @param array<int,string>|null $registers Register slugs, or null for all.
	 * @param array<int,string>|null $schemas Schema slugs, or null for all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-002
	 */
	private function registerFilteredObjectListener(
		IEventDispatcher $dispatcher,
		string $event,
		string $listener,
		?array $registers,
		?array $schemas,
	): void {
		$subscription = '\\OCA\\OpenRegister\\Event\\ObjectEventSubscription';
		if (class_exists($subscription) === true) {
			$subscription::subscribe(
				dispatcher: $dispatcher,
				event: $event,
				listener: $listener,
				registers: $registers,
				schemas: $schemas
			);
			return;
		}

		// Loud on purpose. This fallback is correct but UNFILTERED, and while it
		// was silent it was indistinguishable from a working narrowing.
		\OCP\Server::get(\Psr\Log\LoggerInterface::class)->warning(
			'OpenRegister ObjectEventSubscription unavailable: ' . $listener
			. ' fell back to an UNFILTERED registration for ' . $event
			. ' and will be invoked on every object write instance-wide.',
			['app' => Application::APP_ID]
		);

		$dispatcher->addServiceListener($event, $listener);

	}//end registerFilteredObjectListener()

	/**
	 * Subscribe a pre-save listener to both object-creating and
	 * object-updating events of the given schemas, in that order.
	 *
	 * @param IEventDispatcher                                $dispatcher The live event dispatcher.
	 * @param array{listener: string, schemas: array<int,string>} $on      The listener class and its schema slugs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-002
	 */
	private function subscribeBeforeSave(IEventDispatcher $dispatcher, array $on): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$this->registerFilteredObjectListener(dispatcher: $dispatcher, event: $event, listener: $on['listener'], registers: null, schemas: $on['schemas']);
		}

	}//end subscribeBeforeSave()

	/**
	 * Register the hours-process listeners (hours-process-redesign).
	 *
	 * Decisions 5, 4 and 3 in one place: pre-save stamping and the mutability
	 * guard for TimeEntry writes, pre-save process-field inertness and
	 * lifecycle-edge stamping for Timesheet writes, and the post-save aggregate
	 * recompute of the parent Timesheet.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — registers three listeners each citing its own decision in the adjacent comment
	 */
	private function registerHoursListeners(IEventDispatcher $dispatcher): void {
		// hours-process-redesign Decision 5 + 3: pre-save stamping + mutability
		// guard for TimeEntry writes (employeeId/userId/administrationId/
		// costCenter stamps, hours derivation, timesheet find-or-create, and
		// the refusal of writes whose parent timesheet is not draft/rejected —
		// the delete guard included). A move out of the schema is asked like a
		// delete; the event is named as a string, so an OpenRegister without
		// moves never dispatches it.
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class, ObjectDeletingEvent::class, 'OCA\\OpenRegister\\Event\\ObjectLeavingEvent'] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: TimeEntryStampListener::class,
				registers: null,
				schemas: [TimeEntryStampListener::TIMEENTRY_SLUG]
			);
		}

		// matrix-rows-without-a-requirement REQ-TEC-009: a billable booking takes
		// its project's rate. Registered after the stamp listener above, whose
		// modified data it merges into rather than replaces.
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => \OCA\Humaniq\Listener\TimeEntryRateListener::class, 'schemas' => [TimeEntryStampListener::TIMEENTRY_SLUG]]);

		// hours-process-redesign Decision 4: pre-save process-field inertness +
		// lifecycle-edge stamping for Timesheet writes. Because the stamp lands
		// INSIDE the carrying write, the post-save ObjectUpdatedEvent that
		// TimesheetApprovalListener (above) consumes carries real provenance.
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => TimesheetProcessStampListener::class, 'schemas' => [TimesheetProcessStampListener::TIMESHEET_SLUG]]);

		// leave-approval-steps-and-history D1: pre-save stamping of who decided
		// a leave request and when, with each step kept in `decisions`.
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => LeaveRequestProcessStampListener::class, 'schemas' => [LeaveRequestProcessStampListener::LEAVE_REQUEST_SLUG]]);

		// hours-process-redesign Decision 3: post-save aggregate recompute of
		// the parent Timesheet on every TimeEntry create/update/delete (both
		// parents on a reparent). Reacts only to timeentry events and writes
		// only Timesheet objects — no cycle.
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: TimesheetAggregateListener::class,
				registers: null,
				schemas: [TimesheetAggregateListener::TIMEENTRY_SLUG]
			);
		}

		// time-entry-approval-state D3: carry every Timesheet status edge
		// (submit, approve, reject, reopen) down to its entries as
		// approvalState/approvedAt. Edge-triggered and fire-and-forget; writes
		// only TimeEntry objects under the internal-write marker, so neither
		// the entry guard nor the aggregate recompute runs for them.
		$this->registerFilteredObjectListener($dispatcher, ObjectUpdatedEvent::class, TimesheetEntryStateListener::class, null, [TimesheetEntryStateListener::TIMESHEET_SLUG]);

		$this->registerHoursPlanningListeners(dispatcher: $dispatcher);

	}//end registerHoursListeners()

	/**
	 * The hours listeners that guard and stamp the plan around the bookings:
	 * working patterns and the records registered after them, in the order
	 * registerHoursListeners() always used.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — registers listeners each citing its own change in the adjacent comment
	 */
	private function registerHoursPlanningListeners(IEventDispatcher $dispatcher): void {
		// working-hours-per-person REQ-WHP-001: refuse a WorkingPattern whose
		// period overlaps one the same employee already has. Two patterns give
		// two answers to "how many hours on this Tuesday", and the resolution
		// query would take whichever the store returned first — a number that
		// moves with query ordering and never looks wrong.
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => WorkingPatternOverlapListener::class, 'schemas' => [WorkingPatternOverlapListener::WORKINGPATTERN_SLUG]]);

		// agenda-rostering-and-resource-booking REQ-AGD-004: refuse a
		// ResourceBooking that would take a resource past its quantity over an
		// overlapping period, or that books a resource out of service. In the
		// write path rather than in a later report, because a room booked twice
		// for one hoorzitting is a person standing in a corridor.
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => ResourceBookingOverlapListener::class, 'schemas' => [ResourceBookingOverlapListener::RESOURCEBOOKING_SLUG]]);

		// payroll-mutation-lineage D4: a retro correction may name the payslip
		// line it corrects, and only a line of its own original payslip.
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => PayrollAdjustmentLineGuard::class, 'schemas' => [PayrollAdjustmentLineGuard::PAYROLLADJUSTMENT_SLUG]]);

		// estimate-spent-and-remaining-on-an-hours-leaf REQ-HL-EST-001/-004:
		// refuse a second estimate for one object and role, and refuse a
		// booking that would carry an ENFORCED estimate past its ceiling. In
		// the write path because the leaf and the consuming app's own screen
		// both book through OpenRegister's object API, and the refusal has to
		// read the same from either.
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => TimeEstimateListener::class, 'schemas' => [TimeEstimateListener::TIMEESTIMATE_SLUG, TimeEstimateListener::TIMEENTRY_SLUG]]);

	}//end registerHoursPlanningListeners()

	/**
	 * Register the leave-balance projection listeners.
	 *
	 * leave-approval-posts-to-the-balance: post-save recompute of
	 * `LeaveBalance.usedHours` from the approved LeaveRequests behind it. Before
	 * this, usedHours had no writer at all. LeaveAccrualJob seeds it to 0.0 on
	 * create and LeaveBuySellSettlementService writes only bovenwettelijkHours,
	 * so the calculated `remainingHours` reported the full entitlement forever
	 * and three labour rule checks could never fire (REQ-LEAVE-POST-001).
	 *
	 * Registered on EVERY leaverequest create and update rather than the
	 * approval edge alone: the projection is a recompute, so leaving `approved`
	 * has to restate the balance just as entering it does. Reacts only to
	 * leaverequest events and writes only LeaveBalance objects, so there is no
	 * cycle.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
	 */
	private function registerLeaveListeners(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: LeaveApprovalListener::class,
				registers: null,
				schemas: [LeaveApprovalListener::LEAVEREQUEST_SLUG]
			);
		}

	}//end registerLeaveListeners()

	/**
	 * Register the frequent-absence listener (absence-deadlines-and-signals
	 * D4): a created or reopened SickLeaveCase is counted against the
	 * administration's threshold. It writes only the case it was given, under
	 * InternalWriteMarker, so its own update is not counted again.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/absence-deadlines-and-signals/spec.md#REQ-ADS-003
	 */
	private function registerAbsenceListeners(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: FrequentAbsenceListener::class,
				registers: null,
				schemas: [FrequentAbsenceListener::SICKLEAVECASE_SLUG]
			);
		}

	}//end registerAbsenceListeners()

	/**
	 * expenses-travel-calculation D1 and D2: a travel claim gets its amount
	 * from the distance and a commuting arrangement its monthly allowance,
	 * stamped before the write is saved.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/expenses-travel-calculation/spec.md#REQ-TRV-001
	 */
	private function registerTravelListeners(IEventDispatcher $dispatcher): void {
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => TravelAmountListener::class, 'schemas' => [TravelAmountListener::EXPENSE_SLUG, TravelAmountListener::COMMUTE_SLUG]]);

	}//end registerTravelListeners()

	/**
	 * talent-training-and-lms D1, D2 and D4: an attended training gets its
	 * dates and administration before it is saved and grants its competence
	 * after, and a learniq credential becomes a training record.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/training-and-lms-sync/spec.md#REQ-TRN-001
	 */
	private function registerTrainingListeners(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class, ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: TrainingRecordListener::class,
				registers: null,
				schemas: [TrainingRecordListener::TRAINING_SLUG]
			);
		}

		// D4: a credential learniq issues comes back as a training record.
		// Scoped to learniq's register, so humaniq never hears another app's
		// credentials, and a no-op on an instance without learniq.
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: LearniqCredentialListener::class,
			registers: LearniqCredentialListener::LEARNIQ_REGISTERS,
			schemas: [LearniqCredentialListener::CREDENTIAL_SLUG]
		);

	}//end registerTrainingListeners()

	/**
	 * people-dossier-completeness D4: a right-to-work check is decided by the
	 * stated rule before it is saved, and a pass ticks the onboarding case's
	 * WID check after.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-completeness/spec.md#REQ-DCP-003
	 */
	private function registerDossierListeners(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class, ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: RightToWorkCheckListener::class,
				registers: null,
				schemas: [RightToWorkCheckListener::CHECK_SLUG]
			);
		}

	}//end registerDossierListeners()

	/**
	 * people-secondment-and-side-activities D3 and D4: a side activity report
	 * is placed on its employee before it is saved, every change keeps the
	 * employee's attestation in step with the register, and a hand edit of
	 * that attestation is put back.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/secondment-and-side-activities/spec.md#REQ-SEC-003
	 */
	private function registerSideActivityListeners(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatingEvent::class, ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: SideActivityListener::class,
				registers: null,
				schemas: [SideActivityRegisterInterface::ACTIVITY_SLUG]
			);
		}

		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectUpdatingEvent::class,
			listener: SideActivityListener::class,
			registers: null,
			schemas: [SideActivityRegisterInterface::EMPLOYEE_SLUG]
		);

	}//end registerSideActivityListeners()

	/**
	 * people-employee-relations-cases D2 and D3: a relations case carries the
	 * accounts its authorization matches on, and a closed one its retention
	 * date, stamped before the write is saved.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/employee-relations-cases/spec.md#REQ-ERC-002
	 */
	private function registerRelationsCaseListeners(IEventDispatcher $dispatcher): void {
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => RelationsCaseListener::class, 'schemas' => [RelationsCaseListener::CASE_SLUG]]);

	}//end registerRelationsCaseListeners()

	/**
	 * hiring-offboarding-completion D1: an exit interview takes its leaver,
	 * administration and department from its case before it is created, and
	 * stamps the case's exit interview date after.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-001
	 */
	private function registerExitInterviewListeners(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatingEvent::class, ObjectCreatedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: ExitInterviewListener::class,
				registers: null,
				schemas: [ExitInterviewListener::SLUG]
			);
		}

	}//end registerExitInterviewListeners()

	/**
	 * hiring-candidate-assessment D1, D4: the evaluator stamp on a candidate
	 * evaluation, and a referral's checks, the application it creates and the
	 * status it follows.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/candidate-assessment/spec.md#REQ-CAS-001
	 * @spec openspec/specs/candidate-assessment/spec.md#REQ-CAS-003
	 */
	private function registerCandidateAssessmentListeners(IEventDispatcher $dispatcher): void {
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => CandidateEvaluationStampListener::class, 'schemas' => [CandidateEvaluationStampListener::SLUG]]);

		foreach ([ObjectCreatingEvent::class, ObjectCreatedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: ReferralListener::class,
				registers: null,
				schemas: [ReferralListener::SLUG]
			);
		}

		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: ReferralListener::class,
			registers: null,
			schemas: [ReferralListener::APPLICATION_SLUG]
		);

	}//end registerCandidateAssessmentListeners()

	/**
	 * self-service-announcements-and-digest D1: one confirmation per employee
	 * per announcement, placed on the employee before it is saved.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/announcements-and-digest/spec.md#REQ-AND-002
	 */
	private function registerAnnouncementListener(IEventDispatcher $dispatcher): void {
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatingEvent::class,
			listener: AnnouncementConfirmationListener::class,
			registers: null,
			schemas: [AnnouncementServiceInterface::CONFIRMATION_SLUG]
		);

	}//end registerAnnouncementListener()

	/**
	 * time-hours-and-overtime-to-payroll D5: when a payroll run moves from
	 * draft to approved, the overtime it settled as time off is credited to
	 * the time-off-in-lieu balance.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-003
	 */
	private function registerOvertimeCreditListener(IEventDispatcher $dispatcher): void {
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectUpdatedEvent::class,
			listener: PayrollRunApprovedListener::class,
			registers: null,
			schemas: ['payrollrun']
		);
	}//end registerOvertimeCreditListener()

	/**
	 * payroll-expenses-and-allowances D1, D3: the claim route and the allowance drafter, before save;
	 * payroll-run-checks D5: the reviewer who acknowledges a finding; payroll-cao-components D2: a
	 * contract's CAO component overrides; payroll-cost-allocation D1: a cost allocation's splits
	 * and overlap; payroll-external-bureau-handoff D4: the intake check when a handoff is received.
	 * allowed-expense-categories: a claim in a switched-off category is refused. The expense
	 * approver stamp and then the payout fields come last of every Expense pre-save listener,
	 * so the modified data they merge into is complete and a decided claim's amounts win.
	 * payroll-engine-port-from-shillinq REQ-PPP-002: a pension participation that overlaps
	 * another of the same employee is refused.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 */
	private function registerExpensePayrollListeners(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			foreach ([ExpenseRouteListener::class => ExpenseRouteListener::SLUG, RecurringAllowanceStampListener::class => RecurringAllowanceStampListener::SLUG, RosterAssignmentProjectionListener::class => RosterAssignmentProjectionListener::SLUG, PayrollRunFindingStampListener::class => PayrollRunFindingStampListener::SLUG, CaoComponentOverrideListener::class => CaoComponentOverrideListener::SLUG, CostAllocationGuardListener::class => CostAllocationGuardListener::COSTALLOCATION_SLUG, ExpenseCategoryGuardListener::class => ExpenseCategoryGuardListener::SLUG, ExpenseManagerStampListener::class => ExpenseManagerStampListener::SLUG, ExpensePayoutFieldsListener::class => ExpensePayoutFieldsListener::SLUG, DeploymentPlanTotalsListener::class => DeploymentPlanTotalsListener::SLUG, PensionParticipationOverlapListener::class => PensionParticipationOverlapListener::SLUG] as $listener => $slug) {
				$this->registerFilteredObjectListener(dispatcher: $dispatcher, event: $event, listener: $listener, registers: null, schemas: [$slug]);
			}
		}
		$this->registerFilteredObjectListener(dispatcher: $dispatcher, event: ObjectUpdatedEvent::class, listener: HandoffIntakeListener::class, registers: null, schemas: [HandoffIntakeListener::SLUG]);
	}//end registerExpensePayrollListeners()

	/**
	 * self-service-approvals-inbox D1 and D2: a deputy record is judged before
	 * it is saved, and a leave request, expense claim or leave trade is
	 * stamped with its submit and decision moments so the inbox can show
	 * what a manager decided.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approvals-inbox/spec.md#REQ-API-001
	 * @spec openspec/specs/approvals-inbox/spec.md#REQ-API-002
	 */
	private function registerApprovalsInboxListeners(IEventDispatcher $dispatcher): void {
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => ManagerDeputyListener::class, 'schemas' => [ManagerDeputiesInterface::SLUG]]);

		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectUpdatingEvent::class,
			listener: ApprovalDecisionStampListener::class,
			registers: null,
			schemas: ApprovalDecisionStampListener::SLUGS
		);

	}//end registerApprovalsInboxListeners()

	/**
	 * multi-administratie REQ-MULTI-003: an access row is written or removed
	 * only by an administrator or HR of its administration. REQ-MULTI-021: a
	 * new scoped record without an administrationId gets the creating user's
	 * active administratie.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/multi-administratie/specs/multi-administratie/spec.md#REQ-MULTI-003
	 * @spec openspec/specs/multi-administratie/spec.md#requirement-a-created-record-lands-in-the-active-administratie-req-multi-021
	 */
	private function registerAdministrationAccessGuard(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class, ObjectDeletingEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: AdministrationAccessWriteGuard::class,
				registers: null,
				schemas: [AdministrationAccessWriteGuard::SLUG]
			);
		}

		// REQ-MULTI-021: a record created without an administrationId lands in
		// the creating user's active administratie. The listener checks the
		// register and the schema itself, so it is not narrowed here.
		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectCreatingEvent::class,
			listener: ActiveAdministrationStampListener::class,
			registers: null,
			schemas: null
		);

	}//end registerAdministrationAccessGuard()

	/**
	 * platform-hr-lifecycle-events D1: after a contract, onboarding or
	 * offboarding case, placement, leave request or sickness case is saved,
	 * the HR moments it marks are sent as CloudEvents and typed events.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hr-lifecycle-events/spec.md#REQ-HLE-001
	 */
	private function registerHrLifecycleEventListener(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: HrLifecycleEventListener::class,
				registers: null,
				schemas: HrLifecycleEventServiceInterface::SLUGS
			);
		}

	}//end registerHrLifecycleEventListener()

	/**
	 * reporting-personnel-budget-and-scenarios D4: a fixed formation scenario
	 * accepts no new or changed mutations.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-002
	 */
	private function registerScenarioMutationListener(IEventDispatcher $dispatcher): void {
		$this->subscribeBeforeSave(dispatcher: $dispatcher, on: ['listener' => ScenarioMutationListener::class, 'schemas' => [ScenarioMutationListener::MUTATION_SLUG]]);

	}//end registerScenarioMutationListener()

	/**
	 * people-record-change-approval D1, D3 and D4: a change request is placed,
	 * decided and applied on its own object events, and a direct update of a
	 * guarded employee field is refused.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-002
	 */
	private function registerChangeRequestListeners(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class, ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: ChangeRequestListener::class,
				registers: null,
				schemas: [ChangeRequestListener::REQUEST_SLUG]
			);
		}

		$this->registerFilteredObjectListener(
			dispatcher: $dispatcher,
			event: ObjectUpdatingEvent::class,
			listener: EmployeeGuardedFieldListener::class,
			registers: null,
			schemas: [EmployeeGuardedFieldListener::EMPLOYEE_SLUG]
		);

	}//end registerChangeRequestListeners()

	/**
	 * Register the field access listener (compliance-roles-and-field-access
	 * D3 to D5): before every create and update of the four schemas with
	 * field-level authorization it stamps the account uids the rules match on
	 * and keeps a protected value that the save would otherwise wipe.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-roles-and-field-access/spec.md#REQ-RFA-002
	 */
	private function registerFieldAccessListener(IEventDispatcher $dispatcher): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$this->registerFilteredObjectListener(
				dispatcher: $dispatcher,
				event: $event,
				listener: FieldAccessListener::class,
				registers: null,
				schemas: FieldAccessListener::SLUGS
			);
		}

	}//end registerFieldAccessListener()

}//end class
