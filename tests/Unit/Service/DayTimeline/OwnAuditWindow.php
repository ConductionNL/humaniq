<?php

/**
 * The shape of OpenRegister's audit window, for the tests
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

use DateTimeImmutable;

/**
 * Stands in for OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditWindow (openregister#21589).
 */
final class OwnAuditWindow {

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $from  First moment included.
	 * @param DateTimeImmutable $until First moment not included.
	 */
	public function __construct(
		public readonly DateTimeImmutable $from,
		public readonly DateTimeImmutable $until,
	) {

	}//end __construct()
}//end class
