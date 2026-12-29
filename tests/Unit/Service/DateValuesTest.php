<?php

/**
 * Tests for DateValues::leadingDate.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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
 * @spec openspec/specs/flex-contract-rules/spec.md#REQ-FLX-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\DateValues;
use PHPUnit\Framework\TestCase;

/**
 * The leading date of a stored value.
 */
final class DateValuesTest extends TestCase {

	/**
	 * A timestamp gives its day; a value shaped like a date that is not one,
	 * or a value that does not start with a date, gives null.
	 *
	 * @return void
	 */
	public function testTheLeadingDateOrNull(): void {
		self::assertSame('2026-03-04', (new DateValues())->leadingDate('2026-03-04T10:00:00Z')?->format('Y-m-d'));
		self::assertNull((new DateValues())->leadingDate('2026-99-99'));
		self::assertNull((new DateValues())->leadingDate('4 maart 2026'));
	}//end testTheLeadingDateOrNull()

}//end class
