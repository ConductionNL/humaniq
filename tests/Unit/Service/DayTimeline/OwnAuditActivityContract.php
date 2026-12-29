<?php

/**
 * The shape of OpenRegister's own-audit-activity contract, for the tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service\DayTimeline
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
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service\DayTimeline;

/**
 * Stands in for OCA\OpenRegister\Kernel\Contracts\Core\Audit\OwnAuditActivityInterface (openregister#21589).
 */
interface OwnAuditActivityContract {

	/**
	 * Whether the audit trail is switched on.
	 *
	 * @return bool
	 */
	public function isEnabled(): bool;

	/**
	 * The user's own entries in the window.
	 *
	 * @param string          $userId The user.
	 * @param OwnAuditWindow $window The stretch of time: from included, until not.
	 *
	 * @return list<array<string, string>>
	 */
	public function entriesOf(string $userId, OwnAuditWindow $window): array;
}//end interface
