<?php

/**
 * Humaniq TimelineSourceInterface
 *
 * One place the day timeline reads the caller's activity from: the OpenRegister
 * audit trail, Files activity, the calendar, or code activity through integriq.
 *
 * @category Kernel
 * @package  OCA\\Humaniq\\Kernel\\Contracts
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

namespace OCA\Humaniq\Kernel\Contracts;

use DateTimeImmutable;
use OCA\Humaniq\Service\DayTimeline\TimelinePart;

/**
 * A source of the caller's own activity for one day.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */
interface TimelineSourceInterface {

	/**
	 * The source's name, as the response names a missing source: for example "audit", "files" or "calendar".
	 *
	 * @return string
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function name(): string;

	/**
	 * Whether the source can be read on this instance, for example whether its app is enabled.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function isAvailable(): bool;

	/**
	 * The caller's own activity between two moments. Reads only what the given user did.
	 *
	 * @param string            $userId The caller's user id.
	 * @param DateTimeImmutable $from   The start of the day, inclusive.
	 * @param DateTimeImmutable $until  The end of the day, exclusive.
	 *
	 * @return TimelinePart
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function read(string $userId, DateTimeImmutable $from, DateTimeImmutable $until): TimelinePart;
}//end interface
