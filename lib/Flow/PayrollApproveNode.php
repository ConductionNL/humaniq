<?php

/**
 * Payroll Approve Node
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `humaniq.payroll-approve`: the ONE write this change adds that no service
 * performed before (payroll-run-as-a-flow design.md D2/D3). It flips a
 * `draft` PayrollRun to `approved` after the review user task decided
 * `approved`, and refuses every other starting status — approved, posted and
 * paid runs are booked truth consumed by glpost/netpay, exactly the guard
 * `PayrollRunService` applies on recalculation.
 *
 * It writes `status` and NOTHING else. The schema declares no
 * `approvedBy`/`approvedAt`, and OpenRegister silently drops undeclared
 * properties on save, so stamping them here would be a silent no-op dressed
 * as an audit trail. WHO approved and WHEN is engine state already: the task
 * row (`completedBy`, `completedAt`) and the flow run's step history carry
 * it (design.md D3).
 *
 * The acting identity is the dispatcher's concern: contributed nodes run
 * inside FlowRunAsScope, so this class neither resolves nor impersonates a
 * user (REQ-PRF-006).
 *
 * @category Flow
 * @package  OCA\Humaniq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-003
 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Flow;

use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Flips a reviewed draft payroll run to approved.
 *
 * @psalm-suppress MissingDependency IFlowNode is OpenRegister's, loaded at
 *     runtime and suppressed as an undefined class in psalm.xml, so psalm
 *     cannot verify the implements-relationship here. The declared contract
 *     is real: the vendored test stub mirrors it method-for-method and the
 *     unit suite compiles against it.
 *
 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-003
 */
class PayrollApproveNode extends PayrollFlowNodeBase {

	/**
	 * The item key the outcome lands under.
	 *
	 * @var string
	 */
	public const OUTCOME_KEY = 'approval';

	/**
	 * Constructor.
	 *
	 * @param PayrollFlowNodeServices $services Translations, icon URL, container and settings.
	 * @param LoggerInterface         $logger   Logger.
	 * @param InternalWriteMarker     $marker   The shared marker the approval is written under, so
	 *                                          the pre-save guard tells this step from a raw edit.
	 *
	 * @spec openspec/specs/payroll-run-pay-date-and-schedule/spec.md#REQ-PRD-003
	 */
	public function __construct(
		PayrollFlowNodeServices $services,
		LoggerInterface $logger,
		private readonly InternalWriteMarker $marker = new InternalWriteMarker(),
	) {
		parent::__construct($services, $logger);
	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-003
	 */
	#[Override]
	public function getId(): string {
		return 'humaniq.payroll-approve';
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-003
	 */
	#[Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Approve payroll run');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-003
	 */
	#[Override]
	public function getDescription(): string {
		return $this->l10n->t('Set a reviewed draft payroll run to approved. Refuses runs in any other status.');
	}//end getDescription()

	/**
	 * Approve the draft run each item names.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run-level metadata.
	 *
	 * @return array The items, each carrying the approval outcome.
	 *
	 * @throws RuntimeException When the run is missing, not draft, or the write fails.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-003
	 * @spec openspec/specs/payroll-run-pay-date-and-schedule/spec.md#REQ-PRD-003
	 */
	#[Override]
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		$config = $call->config;
		if ($items === []) {
			return [];
		}

		$out = [];
		foreach ($items as $item) {
			$out[] = $this->approveItem(item: (array)$item, config: $config);
		}

		return $out;
	}//end execute()

	/**
	 * Approve the run one item names and attach the outcome to the item.
	 *
	 * @param array $item   The input item.
	 * @param array $config The step configuration.
	 *
	 * @return array The item, carrying the approval outcome.
	 *
	 * @throws RuntimeException When the run is missing, not draft, or the write fails.
	 *
	 * @spec openspec/specs/payroll-run-as-a-flow/spec.md#REQ-PRF-003
	 */
	private function approveItem(array $item, array $config): array {
		$json = (array)($item['json'] ?? []);
		$run = $this->requireRun(config: $config, json: $json);
		$runId = $this->idOf($run);

		$this->requireDraft(run: $run, runId: $runId);

		$this->saveApproved(run: $run, runId: $runId);

		return $this->withOutcome(
			$item,
			self::OUTCOME_KEY,
			[
				'runId' => $runId,
				'status' => 'approved',
				'period' => (string)($run['period'] ?? ''),
				'administrationId' => (string)($run['administrationId'] ?? ''),
			]
		);
	}//end approveItem()

	/**
	 * Refuse a run that is not a draft.
	 *
	 * @param array  $run   The run.
	 * @param string $runId The run id.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the run is not a draft.
	 */
	private function requireDraft(array $run, string $runId): void {
		$status = (string)($run['status'] ?? '');
		if ($status !== 'draft') {
			throw new RuntimeException(
				'Loonrun ' . $runId . ' heeft status "' . $status
				. '" en kan niet goedgekeurd worden: alleen concept-runs zijn goed te keuren.'
			);
		}
	}//end requireDraft()

	/**
	 * Write the approved status of a run under the internal-write marker.
	 *
	 * Status-only update (the wholesale-save idiom of PayrollRunService::generate()'s
	 * totals write, @self stripped). The marker is what lets this recorded review
	 * decision past PayrollRunApprovalGuard, which refuses a raw status edit.
	 *
	 * @param array  $run   The draft run.
	 * @param string $runId The run id.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/specs/payroll-run-pay-date-and-schedule/spec.md#REQ-PRD-003
	 */
	private function saveApproved(array $run, string $runId): void {
		$runUpdate = array_merge($run, ['status' => 'approved']);
		unset($runUpdate['@self']);

		$target = new ObjectFindTarget(register: $this->register(), schema: 'PayrollRun');
		try {
			$this->marker->runInternal(
				fn () => $this->objectService()->saveObject(object: $runUpdate, options: new ObjectSaveOptions(target: $target, uuid: $runId), _rbac: false, _multitenancy: false)
			);
		} catch (\Throwable $e) {
			throw new RuntimeException('Goedkeuren van loonrun ' . $runId . ' is mislukt: ' . $e->getMessage(), 0, $e);
		}
	}//end saveApproved()

}//end class
