<?php

/**
 * Humaniq Application bootstrap
 *
 * Minimal IBootstrap entry point for the humaniq (HR / payroll) app. It registers the
 * two rule-engine occ commands (`humaniq:rules:audit` / `humaniq:rules:seed-testdata`)
 * and resolves OpenRegister's ObjectService for the compliance services. The app
 * stores no data of its own — all HR/labour objects live in the OpenRegister
 * `humaniq` register, imported by the InitializeRegister repair step.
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

use OCA\Humaniq\Command\RulesAuditCommand;
use OCA\Humaniq\Command\RulesSeedTestDataCommand;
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
use OCA\Humaniq\Listener\RegisterAgendaLeafListener;
use OCA\Humaniq\Listener\RegisterHoursLeafListener;
use OCA\Humaniq\Middleware\ApiContractMiddleware;
use OCA\Humaniq\Payroll\PackRepository;
use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Payroll\TaxTables;
use OCA\Humaniq\Service\ContractBindings;
use OCA\Humaniq\Service\TaxTableSetService;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\JurisdictionPackService;
use OCA\Humaniq\Service\RosterCheckService;
use OCA\Humaniq\Service\PensionMessageService;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Container\ContainerInterface;

/**
 * The humaniq application bootstrap.
 *
 * @spec exclude composition root — wires guards, services and listeners owned by many capabilities; no single requirement owns the bootstrap itself
 */
class Application extends App implements IBootstrap {

	/**
	 * The application id.
	 *
	 * @var string
	 */
	public const APP_ID = 'humaniq';

	/**
	 * Construct the application.
	 */
	public function __construct() {
		parent::__construct(appName: self::APP_ID);

	}//end __construct()

	/**
	 * Register services and commands.
	 *
	 * The two occ commands are registered here so the DI container can resolve
	 * them; their constructor dependencies (the compliance services) are
	 * autowired. OpenRegister's ObjectService is exposed under its fully-qualified
	 * class-string so the compliance services can `get()` it across the app
	 * boundary.
	 *
	 * @param IRegistrationContext $context Registration context.
	 *
	 * @return void
	 *
	 * @spec exclude composition root — registers services owned by many capabilities (rule engine, lifecycle guards, jurisdiction packs, hours process); each registration cites its own change in the adjacent comment
	 */
	public function register(IRegistrationContext $context): void {
		// The API contract (version header, deprecation of unversioned paths,
		// problem details). Registered first: Nextcloud runs afterController in
		// reverse order, so it sees the final response of every other middleware.
		$context->registerMiddleware(class: ApiContractMiddleware::class);

		// first-time-setup and configuration-store D1: the setup-status carry and
		// the store controller behind the Marketplace and the Sjablonen step.
		(new ShellRegistrations())->register(context: $context);

		// Cross-app commands: the Hermiq template offer and the time-entry seams.
		(new CommandRegistrations())->register(context: $context);
		$context->registerService(RulesAuditCommand::class, static fn ($c): RulesAuditCommand => new RulesAuditCommand($c->get(\OCA\Humaniq\Kernel\Contracts\RuleAuditServiceInterface::class)));
		$context->registerService(RulesSeedTestDataCommand::class, static fn ($c): RulesSeedTestDataCommand => new RulesSeedTestDataCommand($c->get(\OCA\Humaniq\Service\RuleTestDataSeeder::class)));
		(new ContractBindings())->register(context: $context);
		$context->registerServiceAlias(\OCA\Humaniq\Service\RecordStoreInterface::class, \OCA\Humaniq\Service\HoursRegisterGateway::class);
		$context->registerServiceAlias(\OCA\Humaniq\Service\OrgLookupInterface::class, \OCA\Humaniq\Service\HoursRegisterGateway::class);

		// OpenRegister lifecycle guard for the Timesheet/Expense approve+reject
		// transitions (separation of duties — no self-approval). Registered keyed
		// by its FQCN so OpenRegister's LifecycleGuardRegistry resolves the
		// `requires` tag declared on the transitions. The guard has no app
		// dependencies, so a plain construction closure suffices.
		$context->registerService(NoSelfApprovalGuard::class, static fn ($c): NoSelfApprovalGuard => new NoSelfApprovalGuard());

		$this->registerRecordStoreGuards(context: $context);

		// OpenRegister lifecycle guard for the PensionFiling `controleren` transition
		// (pension-filing-upa-mvp) — denies review unless the referenced PayrollRun is
		// approved/posted/paid. Unlike NoSelfApprovalGuard this guard loads the
		// referenced run, so it needs the container (lazy ObjectService resolution)
		// and IAppConfig (register slug), both autowired here.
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

		// hours-process-redesign: the request-scoped internal-writer marker MUST
		// be shared — the aggregation service / repair step set it and the
		// pre-save listeners read it, so they have to see the same instance.
		// registerService() registers shared by default; the explicit
		// registration makes that load-bearing property visible.
		$context->registerService(
			InternalWriteMarker::class,
			static function ($c): InternalWriteMarker {
				return new InternalWriteMarker();
			}
		);

		// OpenRegister lifecycle guard for the CompAdjustment `effectuate` transition
		// (comp-cycles) — fail-closed on the adjustment's own effectiveDate. Stateless
		// (reads only the payload passed to check()), so it is constructed exactly
		// like NoSelfApprovalGuard, keyed by its FQCN so OpenRegister's
		// LifecycleGuardRegistry resolves the `requires` tag declared on the
		// `effectuate` transition.
		$context->registerService(
			CompEffectiveDateGuard::class,
			static function ($c): CompEffectiveDateGuard {
				return new CompEffectiveDateGuard();
			}
		);

		// OpenRegister lifecycle guard for the CompAdjustment `refuse` transition
		// (comp-collective-raise-and-step-increase D6): a refusal needs a reason
		// and a decider who did not propose it. Stateless, so it is built like
		// NoSelfApprovalGuard, which it chains.
		$context->registerService(
			DecisionReasonGuard::class,
			static function ($c): DecisionReasonGuard {
				return new DecisionReasonGuard(new NoSelfApprovalGuard());
			}
		);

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
		$context->registerService(
			LeaveSettlementPeriodGuard::class,
			static function ($c): LeaveSettlementPeriodGuard {
				return new LeaveSettlementPeriodGuard();
			}
		);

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

		// payroll-external-bureau-handoff D3, D4 (four eyes, no afsluiten over blocking findings); filings-ib47 D2 (UBD report ready only when valid).
		$context->registerService(HandoffReleaseGuard::class, static fn ($c): HandoffReleaseGuard => new HandoffReleaseGuard());
		$context->registerService(HandoffCloseGuard::class, static fn ($c): HandoffCloseGuard => new HandoffCloseGuard());
		$context->registerService(UbdReportReadyGuard::class, static fn ($c): UbdReportReadyGuard => new UbdReportReadyGuard());
		$context->registerService(LoonaangifteMessageGuard::class, static fn ($c): LoonaangifteMessageGuard => new LoonaangifteMessageGuard());
		$context->registerService(SurveyOpenGuard::class, static fn ($c): SurveyOpenGuard => new SurveyOpenGuard($c->get(InternalWriteMarker::class)));

		// jurisdiction-packs (design.md D7): the pack resolver spans two homes —
		// bundled packs in lib/Standards/packs/ (universal facts live in code)
		// and uploaded packs as OpenRegister objects. lib/Payroll/ carries zero
		// Nextcloud dependencies by design, so the OpenRegister-backed source is
		// injected here through the pure PackSourceInterface seam. Without this
		// wiring an uploaded pack would validate and store but never resolve —
		// an orphaned capability.
		$context->registerService(
			PackRepository::class,
			static function ($c): PackRepository {
				return new PackRepository($c->get(JurisdictionPackService::class));
			}
		);

		// The façade must resolve through the SAME two-home repository, or the
		// engine and the upload surface would disagree about which pack is live.
		$context->registerService(
			PayrollCalculator::class,
			static function ($c): PayrollCalculator {
				return new PayrollCalculator($c->get(PackRepository::class));
			}
		);

		// OpenRegister's ObjectService is registered in the server container and the
		// compliance services resolve it lazily via $container->get('OCA\\OpenRegister
		// \\Service\\ObjectService'); no app-level alias is needed (a self-alias would
		// recurse). When OpenRegister is absent the lazy get() throws and fails soft.

	}//end register()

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

	/**
	 * Boot the application — declare the filtered object-event subscriptions.
	 *
	 * @param IBootContext $context Boot context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-002
	 * @spec openspec/specs/humaniq-timesheet-approval/spec.md#Requirement:-Process-fields-are-server-stamped-and-inert-to-client-input
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
	 */
	public function boot(IBootContext $context): void {
		$dispatcher = $context->getServerContainer()->get(IEventDispatcher::class);

		// payroll-pack-and-cao-updates D1: tables uploaded with a pack are the
		// second home TaxTables::load() consults for an id no bundled file owns.
		$this->registerTaxTableSource($context->getAppContainer());

		// The SERVER half of the `humaniq-hours` leaf (ADR-066). Its client half
		// is src/integrations/registerHoursLeaf.js, bound by the shared id.
		// Registering only the client half renders the surface but leaves it
		// invisible to every server-side consumer — an orphan registration
		// gate-24 R2 refuses. Registered by class name so the leaf is contributed
		// whenever OpenRegister asks, and skipped (with a warning) when
		// OpenRegister is absent and the event never fires.
		if (class_exists(\OCA\OpenRegister\Event\RegisterLeafProvidersEvent::class) === true) {
			$dispatcher->addServiceListener(
				\OCA\OpenRegister\Event\RegisterLeafProvidersEvent::class,
				RegisterHoursLeafListener::class
			);

			// The SERVER half of the `humaniq-agenda` leaf
			// (agenda-rostering-and-resource-booking REQ-AGD-006). Its client
			// half is src/integrations/registerAgendaLeaf.js, bound by the
			// shared id, and shipped in the `humaniq-leaves` bundle so the
			// surface is not dark on a consuming page. Inside the same
			// class_exists() guard on purpose: when humaniq's host has no
			// OpenRegister the leaf is not registered at all, so a host renders
			// no agenda panel rather than an empty one.
			$dispatcher->addServiceListener(
				\OCA\OpenRegister\Event\RegisterLeafProvidersEvent::class,
				RegisterAgendaLeafListener::class
			);
		}

		// openregister working-calendar-admin REQ-WCA-006 (decision D19): a
		// person's working hours and absence are humaniq's, so OpenRegister's
		// term engine reads them from this provider. Same boot()-time guard as
		// the flow nodes below, for the same autoloader-ordering reason.
		if (class_exists(\OCA\OpenRegister\Service\Flow\Timer\RegisterWorkingPatternProvidersEvent::class) === true) {
			$dispatcher->addServiceListener(
				\OCA\OpenRegister\Service\Flow\Timer\RegisterWorkingPatternProvidersEvent::class,
				\OCA\Humaniq\Listener\RegisterWorkingPatternProviderListener::class
			);
		}

		// openregister flow-typed-principals 8.1: job functions are humaniq's,
		// so the flow engine's `function` principal type resolves here. Same
		// boot()-time guard as the working-pattern provider above.
		if (class_exists(\OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent::class) === true) {
			$dispatcher->addServiceListener(
				\OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent::class,
				\OCA\Humaniq\Listener\RegisterPrincipalResolverListener::class
			);
		}

		// payroll-run-as-a-flow (REQ-PRF-001): contribute the four payroll
		// orchestration nodes to OpenRegister's flow catalogue. Registered
		// here in boot() — never register() — for the same autoloader-ordering
		// reason ObjectListenerRegistrations::registerFilteredObjectListener()
		// documents: during register()
		// OpenRegister's classes are only autoloadable to apps that register
		// after it, so the class_exists() guard would silently resolve false
		// purely because of this app's position in the enabled-app list.
		if (class_exists(\OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent::class) === true) {
			$dispatcher->addServiceListener(
				\OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent::class,
				\OCA\Humaniq\Flow\HumaniqFlowNodeListener::class
			);
		}

		// Every object-lifecycle subscription, in its original order.
		(new ObjectListenerRegistrations())->register(dispatcher: $dispatcher);

	}//end boot()

	/**
	 * payroll-pack-and-cao-updates D1: install the uploaded tax tables as the
	 * source TaxTables::load() asks for an id no bundled file owns. A factory,
	 * so booting never constructs the service or reaches OpenRegister.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-pack-and-table-updates/spec.md#REQ-PKU-001
	 * @SuppressWarnings(PHPMD.StaticAccess) TaxTables is a pure value-object factory with static load/fromDocument/isBundled, the precedent PayrollRunService and NlPayrollChecks already use.
	 */
	private function registerTaxTableSource(ContainerInterface $container): void {
		TaxTables::useSource(
			static function () use ($container): TaxTableSetService {
				return $container->get(TaxTableSetService::class);
			}
		);

	}//end registerTaxTableSource()

}//end class
