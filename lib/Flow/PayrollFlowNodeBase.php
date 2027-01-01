<?php

/**
 * Payroll Flow Node Base
 *
 * Shared shape of the four payroll orchestration nodes humaniq contributes to
 * OpenRegister's flow engine (payroll-run-as-a-flow design.md D3). A node is
 * an ADAPTER: it renders its config against the item, hands the work to the
 * existing domain service, and puts the service's outcome back on the item.
 * No node re-implements a cent of payroll computation, and none resolves an
 * acting identity — the engine's RegistryStepDispatcher executes every
 * contributed node inside FlowRunAsScope, so self-wrapping here would
 * double-scope (REQ-PRF-006, the dossiq lesson the dispatcher docblock
 * records).
 *
 * Error posture is the engine's: a failed step THROWS so the step's `onError`
 * policy decides, because a swallowed failure is a silent pass-through whose
 * output key is simply absent (the DossiqFlowNodeBase rationale). An empty
 * firing returns empty — with no items there is no work, and the outcome
 * vocabulary belongs to items, not to an empty branch.
 *
 * @category Flow
 * @package  OCA\Humaniq\Flow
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
 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-001
 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Flow;

use OCA\Humaniq\Service\SettingsService;
use Closure;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Base adapter for the humaniq payroll flow nodes.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) the base carries the collaborators every
 * payroll node shares, and phpmd counts the Override attribute as one of them.
 *
 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-001
 */
abstract class PayrollFlowNodeBase implements ICallFlowNode {

	use ConvertsRowsToArrays {
		toArray as protected;
	}

	/**
	 * Max PayrollRun objects scanned when resolving a run by id — the
	 * PayrollRunService::LIMIT convention.
	 *
	 * @var int
	 */
	protected const LIMIT = 10000;

	/**
	 * The key a node's outcome travels under on the item's record; every
	 * node names its own.
	 *
	 * @var string
	 */
	public const OUTCOME_KEY = '';

	/**
	 * The `{{ dotted.path }}` placeholder shape, mirroring OpenRegister's
	 * FlowValueTemplate. Local on purpose: the engine's renderer is not a
	 * published seam for leaf apps, and two regex lines are cheaper than a
	 * cross-app class dependency (design.md D3).
	 *
	 * @var string
	 */
	private const PLACEHOLDER = '/\{\{\s*([A-Za-z0-9_@.]+)\s*\}\}/';

	/**
	 * Localisation for palette strings.
	 *
	 * @var IL10N
	 */
	protected readonly IL10N $l10n;

	/**
	 * URL generator for the node icon.
	 *
	 * @var IURLGenerator
	 */
	protected readonly IURLGenerator $urls;

	/**
	 * DI container for lazy ObjectService resolution.
	 *
	 * @var ContainerInterface
	 */
	protected readonly ContainerInterface $container;

	/**
	 * Register slug + OpenRegister availability.
	 *
	 * @var SettingsService
	 */
	protected readonly SettingsService $settingsService;

	/**
	 * @param PayrollFlowNodeServices $services Translations, icon URL, container and settings.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		PayrollFlowNodeServices $services,
		protected readonly LoggerInterface $logger,
	) {
		$this->l10n = $services->l10n;
		$this->urls = $services->urls;
		$this->container = $services->container;
		$this->settingsService = $services->settingsService;

	}//end __construct()

	/**
	 * The node icon: humaniq's own app icon, the dossiq node convention.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-001
	 */
	#[Override]
	public function getIcon(): string {
		return $this->urls->imagePath('humaniq', 'app-dark.svg');
	}//end getIcon()

	/**
	 * Run the node over the call's items.
	 *
	 * @param FlowNodeCall $call The items, the step config and the run context.
	 *
	 * @return array<int, array<string, mixed>> The resulting items.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-001
	 */
	#[Override]
	abstract public function execute(FlowNodeCall $call): array;

	/**
	 * Payroll steps carry no extra privilege of their own: available in both
	 * scopes, like every action-bearing node in the fleet. Authorisation is
	 * the acting identity's, applied by the dispatcher's FlowRunAsScope.
	 *
	 * @param int $scope The Nextcloud workflow scope constant.
	 *
	 * @return bool Whether the node is offered in this scope.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-001
	 */
	#[Override]
	public function isAvailableForScope(int $scope): bool {
		return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);
	}//end isAvailableForScope()

	/**
	 * Every config key of these nodes is optional with a documented default,
	 * so there is nothing to refuse at save time by default. Subclasses
	 * override when a literal value can be malformed.
	 *
	 * @param array $config The step's authored configuration.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $config is part of the
	 *     IFlowNode::validateConfig() contract; the base accepts every config.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-001
	 */
	#[Override]
	public function validateConfig(array $config): void {

	}//end validateConfig()

	/**
	 * Render one authored config value against the item's record: every
	 * `{{ dotted.path }}` is substituted from the item json, an unresolvable
	 * path becomes the empty string (the caller treats '' as "fall back to
	 * the default").
	 *
	 * @param string $value The authored value.
	 * @param array<string, mixed> $json The item's record.
	 *
	 * @return string The rendered value.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-002
	 */
	protected function render(string $value, array $json): string {
		$rendered = preg_replace_callback(
			self::PLACEHOLDER,
			static fn (array $match): string => self::valueAt(json: $json, path: $match[1]),
			$value
		);

		return trim((string)$rendered);
	}//end render()

	/**
	 * The scalar at a dotted path in the item's record, as a string, or ''
	 * when the path does not resolve or ends on something that is not scalar.
	 *
	 * @param array<string, mixed> $json The item's record.
	 * @param string               $path The dotted path.
	 *
	 * @return string The value, or ''.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-002
	 */
	private static function valueAt(array $json, string $path): string {
		$cursor = $json;
		foreach (explode('.', $path) as $segment) {
			if (is_array($cursor) === false || array_key_exists($segment, $cursor) === false) {
				return '';
			}

			$cursor = $cursor[$segment];
		}

		return (is_scalar($cursor) === true ? (string)$cursor : '');
	}//end valueAt()

	/**
	 * Resolve the run id from config (default `{{ payroll.runId }}`, the key
	 * the calculate node writes) and load that PayrollRun, refusing loudly
	 * when it cannot be found — a step acting on a run that does not exist
	 * must not report success (design.md D3).
	 *
	 * @param array $config The step configuration.
	 * @param array<string, mixed> $json The item's record.
	 *
	 * @return array<string, mixed> The PayrollRun.
	 *
	 * @throws RuntimeException When no run id resolves or no run matches it.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-003
	 */
	protected function requireRun(array $config, array $json): array {
		$runId = $this->render((string)($config['runId'] ?? '{{ payroll.runId }}'), $json);
		if ($runId === '') {
			throw new RuntimeException('Geen loonrun-id: de stap verwacht `runId` in de configuratie of `payroll.runId` op het item.');
		}

		$run = $this->findRun($runId);
		if ($run === null) {
			throw new RuntimeException('Loonrun ' . $runId . ' bestaat niet.');
		}

		return $run;
	}//end requireRun()

	/**
	 * The PayrollRun with the given id, or null (the
	 * PayrollRunService::recalculateRun scan idiom).
	 *
	 * @param string $runId The PayrollRun id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findRun(string $runId): array|null {
		foreach ($this->payrollRunRows(runId: $runId) as $row) {
			$run = $this->toArray($row);
			if ($this->idOf($run) === $runId) {
				return $run;
			}
		}

		return null;
	}//end findRun()

	/**
	 * Every PayrollRun row, refusing loudly when they cannot be loaded.
	 *
	 * @param string $runId The run id the caller looks for, for the refusal.
	 *
	 * @return array<int|string, mixed> The rows as the object service returns them.
	 *
	 * @throws RuntimeException When the rows cannot be loaded.
	 */
	private function payrollRunRows(string $runId): array {
		try {
			$rows = $this->objectService()->setRegister($this->register())->setSchema('PayrollRun')->findAll(['limit' => self::LIMIT]);
		} catch (\Throwable $e) {
			throw new RuntimeException('Loonrun ' . $runId . ' kon niet geladen worden: ' . $e->getMessage(), 0, $e);
		}

		return (is_array($rows) === true ? $rows : []);
	}//end payrollRunRows()

	/**
	 * The object id of a row, falling back to `@self.id`.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-001
	 */
	protected function idOf(array $row): string {
		return (string)($row['id'] ?? $row['@self']['id'] ?? '');
	}//end idOf()

	/**
	 * Place a service outcome on an item's record under this node's key.
	 *
	 * Into the record (`json`), not beside it: a key at the envelope level is
	 * invisible to a Switch and silently dropped by the next rebuild — the
	 * engine's own AwaitSignal node documents that trap.
	 *
	 * @param array<string, mixed> $item The item.
	 * @param string $key The outcome key.
	 * @param array<string, mixed> $outcome The service outcome.
	 *
	 * @return array<string, mixed> The item with the outcome merged in.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-002
	 */
	protected function withOutcome(array $item, string $key, array $outcome): array {
		$json = (array)($item['json'] ?? []);
		$json[$key] = $outcome;
		$item['json'] = $json;

		return $item;
	}//end withOutcome()

	/**
	 * Run a step once per item, in order, and place each outcome on its item
	 * under the node's outcome key.
	 *
	 * @param FlowNodeCall $call The input items.
	 * @param Closure      $step The step: the item's record in, the service outcome out.
	 *
	 * @return array<int, array<string, mixed>> The items, each carrying its outcome.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-002
	 */
	protected function stampEachItem(FlowNodeCall $call, Closure $step): array {
		$out = [];
		foreach ($call->items as $item) {
			$json = (array)(((array)$item)['json'] ?? []);
			$out[] = $this->withOutcome((array)$item, static::OUTCOME_KEY, $step($json));
		}

		return $out;
	}//end stampEachItem()

	/**
	 * Load each item's approved run and hand it to the step; an empty firing
	 * returns empty without loading anything.
	 *
	 * @param FlowNodeCall $call The input items and the step configuration.
	 * @param Closure      $step The step: the loaded run in, the service outcome out.
	 *
	 * @return array<int, array<string, mixed>> The items, each carrying its outcome.
	 *
	 * @throws RuntimeException When an item's run cannot be resolved.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-004
	 */
	protected function stampEachRun(FlowNodeCall $call, Closure $step): array {
		$config = $call->config;
		if ($call->items === []) {
			return [];
		}

		return $this->stampEachItem(
			$call,
			fn (array $json): array => $step($this->requireRun(config: $config, json: $json))
		);
	}//end stampEachRun()

	/**
	 * Let an outcome through when the service reported an accepted status;
	 * throw otherwise, so the step's onError policy decides.
	 *
	 * @param array<string, mixed> $outcome  The service outcome.
	 * @param ExpectedStatus       $expected The accepted statuses and the refusal's opening words.
	 *
	 * @return array<string, mixed> The outcome, unchanged.
	 *
	 * @throws RuntimeException When the status is not accepted.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-002
	 */
	protected function requireStatus(array $outcome, ExpectedStatus $expected): array {
		$status = (string)($outcome['status'] ?? '');
		if (in_array($status, $expected->accepted, true) === false) {
			throw new RuntimeException(
				$expected->refusal . ' (' . $status . '): ' . (string)($outcome['message'] ?? '')
			);
		}

		return $outcome;
	}//end requireStatus()

	/**
	 * @return mixed The OpenRegister ObjectService (ADR-083: availability
	 *               established before reaching, so the refusal names the app
	 *               to install).
	 *
	 * @throws RuntimeException When OpenRegister is not installed.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-001
	 */
	protected function objectService(): mixed {
		if ($this->settingsService->isOpenRegisterAvailable() === false) {
			throw new RuntimeException(
				'humaniq requires the OpenRegister app, which is not installed on this instance.'
			);
		}

		return $this->container->get('OCA\OpenRegister\Service\ObjectService');
	}//end objectService()

	/**
	 * @return string The configured humaniq register slug.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-001
	 */
	protected function register(): string {
		return $this->settingsService->getRegisterSlug();
	}//end register()

}//end class
