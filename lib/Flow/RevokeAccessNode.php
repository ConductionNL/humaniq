<?php

/**
 * Humaniq RevokeAccessNode
 *
 * The `humaniq.revoke-access` flow step (hiring-offboarding-completion). Disable the Nextcloud account of every leaver whose last working day has passed and whose case is still open, and tick Access revoked on the case.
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
 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Flow;

use OCA\Humaniq\Kernel\Contracts\AccessRevocationServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use Override;

/**
 * A scheduled step over every due record.
 *
 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-003
 */
class RevokeAccessNode extends AdminSweepNode implements ICallFlowNode {

	public const OUTCOME_KEY = 'revoked';

	/**
	 * Constructor.
	 *
	 * @param IL10N          $l10n  Translations.
	 * @param IURLGenerator  $urls  The icon.
	 * @param AccessRevocationServiceInterface $revocation The work.
	 * @param string|null    $today The day to run on; null is today.
	 *
	 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-003
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urls,
		private readonly AccessRevocationServiceInterface $revocation,
		private readonly ?string $today=null,
	) {

	}//end __construct()

	/**
	 * The node id.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-003
	 */
	#[Override]
	public function getId(): string {
		return 'humaniq.revoke-access';
	}//end getId()

	/**
	 * The name in the flow editor.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-003
	 */
	#[Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Revoke the access of leavers');
	}//end getDisplayName()

	/**
	 * The icon.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-003
	 */
	#[Override]
	public function getIcon(): string {
		return $this->urls->imagePath('humaniq', 'app-dark.svg');
	}//end getIcon()

	/**
	 * What the step does.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-003
	 */
	#[Override]
	public function getDescription(): string {
		return $this->l10n->t('Disable the Nextcloud account of every leaver whose last working day has passed and whose case is still open, and tick Access revoked on the case.');
	}//end getDescription()

	/**
	 * Run the step once and pass the outcome on.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run-level metadata.
	 *
	 * @return array<int, mixed> The items out, each carrying the outcome.
	 *
	 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-003
	 */
	#[Override]
	public function execute(FlowNodeCall $call): array {
		$today = ($this->today ?? gmdate('Y-m-d'));
		$now = ($today === gmdate('Y-m-d') ? gmdate('c') : $today . 'T00:00:00+00:00');
		$done = $this->revocation->revokeDue(today: $today, now: $now);

		$flowItems = new FlowItems();

		return $flowItems->stampEach($call->items, [self::OUTCOME_KEY => $flowItems->idsAndCount($done)]);
	}//end execute()
}//end class
