<?php

/**
 * Humaniq DayTimelineOffException
 *
 * Thrown when the day timeline is asked for while it is switched off.
 *
 * @category Service
 * @package  OCA\\Humaniq\\Service\\DayTimeline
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
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-off-until-an-administrator-switches-it-on-req-dtl-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\DayTimeline;

use RuntimeException;

/**
 * The day timeline is switched off; an administrator can switch it on.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-off-until-an-administrator-switches-it-on-req-dtl-004
 */
final class DayTimelineOffException extends RuntimeException {
}//end class
