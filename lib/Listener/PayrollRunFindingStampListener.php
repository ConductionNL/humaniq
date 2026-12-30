<?php

/**
 * Stamps the reviewer who acknowledges a payroll run finding.
 *
 * The acknowledge transition moves a finding from open to acknowledged with
 * the reviewer's note. This listener writes the signed-in user as
 * acknowledgedBy at that moment, and keeps that reviewer on every later
 * write, including the run check that refreshes a recurring finding's values
 * (payroll-run-checks D5).
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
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
 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IUserSession;
use Override;

/**
 * Writes and keeps acknowledgedBy on a payroll run finding.
 *
 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-001
 */
class PayrollRunFindingStampListener extends ObjectUpdatingListener {

	/**
	 * Lower-cased slug of the finding schema.
	 */
	public const SLUG = 'payrollrunfinding';

	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession The signed-in user.
	 *
	 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-001
	 */
	public function __construct(
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Stamp the reviewer on the acknowledgement, keep them afterwards.
	 *
	 * @param ObjectUpdatingEvent $event The pre-save event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-001
	 */
	#[Override]
	protected function onUpdating(ObjectUpdatingEvent $event): void {
		$finding = ($event->getNewObject()->getObject() ?? []);
		$old = ($event->getOldObject()?->getObject() ?? []);
		$reviewer = $this->reviewerOf(finding: $finding, old: $old);
		if ($reviewer !== '' && $reviewer !== ($finding['acknowledgedBy'] ?? null)) {
			$event->setModifiedData(['acknowledgedBy' => $reviewer]);
		}
	}//end onUpdating()

	/**
	 * The reviewer a finding carries: the acting user when this write
	 * acknowledges it, else the reviewer it already had.
	 *
	 * @param array<string, mixed> $finding The finding as written.
	 * @param array<string, mixed> $old     The finding as stored.
	 *
	 * @return string The reviewer's uid, '' when there is none.
	 *
	 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-001
	 */
	private function reviewerOf(array $finding, array $old): string {
		if (self::becomesAcknowledged(finding: $finding, old: $old) === true) {
			return (string)($this->userSession->getUser()?->getUID() ?? '');
		}

		return (string)($old['acknowledgedBy'] ?? '');
	}//end reviewerOf()

	/**
	 * Whether this write moves the finding into acknowledged.
	 *
	 * @param array<string, mixed> $finding The finding as written.
	 * @param array<string, mixed> $old     The finding as stored.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-001
	 */
	private static function becomesAcknowledged(array $finding, array $old): bool {
		return ($old['status'] ?? '') !== 'acknowledged' && ($finding['status'] ?? '') === 'acknowledged';
	}//end becomesAcknowledged()

}//end class
