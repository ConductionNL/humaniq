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
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use Override;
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
	#[Override]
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

		$this->registerOpenRegisterControllers(context: $context);
		$context->registerServiceAlias(\OCA\Humaniq\Service\RecordStoreInterface::class, \OCA\Humaniq\Service\HoursRegisterGateway::class);
		$context->registerServiceAlias(\OCA\Humaniq\Service\OrgLookupInterface::class, \OCA\Humaniq\Service\HoursRegisterGateway::class);

		$this->registerPayrollServices(context: $context);

		// OpenRegister's ObjectService is registered in the server container and the
		// compliance services resolve it lazily via $container->get('OCA\\OpenRegister
		// \\Service\\ObjectService'); no app-level alias is needed (a self-alias would
		// recurse). When OpenRegister is absent the lazy get() throws and fails soft.

	}//end register()

	/**
	 * Registers the controllers OpenRegister serves under humaniq's app id.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#REQ-FTS-013
	 */
	private function registerOpenRegisterControllers(IRegistrationContext $context): void {
		// feature-toggle-surface: the settings API CnFeatureToggles reads and saves,
		// served by OpenRegister's settings plane for this app.
		$context->registerService(
			'OCA\\Humaniq\\Controller\\SettingsController',
			static fn (ContainerInterface $c): object => (new SettingsControllerFactory())->build(c: $c, appId: self::APP_ID)
		);
		// The preferences API nextcloud-vue reads and writes, served by OpenRegister for this app.
		$context->registerService(
			'OCA\\Humaniq\\Controller\\PreferencesController',
			static fn (ContainerInterface $c): object => (new PreferencesControllerFactory())->build(c: $c, appId: self::APP_ID)
		);
	}//end registerOpenRegisterControllers()

	/**
	 * Registers the writer marker, the lifecycle guards and the payroll pack services.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerPayrollServices(IRegistrationContext $context): void {
		// hours-process-redesign: the request-scoped internal-writer marker MUST
		// be shared — the aggregation service / repair step set it and the
		// pre-save listeners read it, so they have to see the same instance.
		// registerService() registers shared by default; the explicit
		// registration makes that load-bearing property visible.
		$context->registerService(
			InternalWriteMarker::class,
			static function (): InternalWriteMarker {
				return new InternalWriteMarker();
			}
		);

		// Every OpenRegister lifecycle guard, keyed by its FQCN for the `requires` tags.
		(new LifecycleGuardRegistrations())->register(context: $context);

		$this->registerPackServices(context: $context);
	}//end registerPayrollServices()

	/**
	 * Registers the two-home pack repository and the payroll calculator that resolves through it.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerPackServices(IRegistrationContext $context): void {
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
	}//end registerPackServices()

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
	#[Override]
	public function boot(IBootContext $context): void {
		$dispatcher = $context->getServerContainer()->get(IEventDispatcher::class);

		// payroll-pack-and-cao-updates D1: tables uploaded with a pack are the
		// second home TaxTables::load() consults for an id no bundled file owns.
		$this->registerTaxTableSource($context->getAppContainer());
		$this->registerLeafListeners(dispatcher: $dispatcher);
		$this->registerFlowListeners(dispatcher: $dispatcher);

		// Every object-lifecycle subscription, in its original order.
		(new ObjectListenerRegistrations())->register(dispatcher: $dispatcher);

	}//end boot()

	/**
	 * Registers the server half of the humaniq leaves with OpenRegister.
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 *
	 * @return void
	 */
	private function registerLeafListeners(IEventDispatcher $dispatcher): void {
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
	}//end registerLeafListeners()

	/**
	 * The OpenRegister provider events humaniq answers, each with its listener, in registration order.
	 *
	 * - Working patterns (openregister working-calendar-admin REQ-WCA-006, decision D19): a
	 *   person's working hours and absence are humaniq's, so OpenRegister's term engine reads
	 *   them from this provider.
	 * - Principals (openregister flow-typed-principals 8.1): job functions are humaniq's, so
	 *   the flow engine's `function` principal type resolves here.
	 * - Flow nodes (payroll-run-as-a-flow REQ-PRF-001): the four payroll orchestration nodes
	 *   join OpenRegister's flow catalogue.
	 *
	 * @var array<class-string, class-string>
	 */
	private const FLOW_LISTENERS = [
		\OCA\OpenRegister\Service\Flow\Timer\RegisterWorkingPatternProvidersEvent::class => \OCA\Humaniq\Listener\RegisterWorkingPatternProviderListener::class,
		\OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent::class    => \OCA\Humaniq\Listener\RegisterPrincipalResolverListener::class,
		\OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent::class                       => \OCA\Humaniq\Flow\HumaniqFlowNodeListener::class,
	];

	/**
	 * Registers the working-pattern, principal and flow-node providers with OpenRegister.
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 *
	 * @return void
	 */
	private function registerFlowListeners(IEventDispatcher $dispatcher): void {
		foreach (self::FLOW_LISTENERS as $event => $listener) {
			// Registered in boot(), never register(): during register() OpenRegister's
			// classes are only autoloadable to apps that register after it, so the
			// class_exists() guard would resolve false purely because of this app's
			// position in the enabled-app list (see
			// ObjectListenerRegistrations::registerFilteredObjectListener()).
			if (class_exists($event) === true) {
				$dispatcher->addServiceListener($event, $listener);
			}
		}
	}//end registerFlowListeners()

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
