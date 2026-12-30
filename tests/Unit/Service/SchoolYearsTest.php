<?php

/**
 * Unit tests for SchoolYears, the school year a day falls in and a school year's bounds.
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
 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-each-teacher-shall-have-a-yearly-deployment-plan-against-the-norm-for-their-contract-req-edu-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Humaniq\Service\SchoolYears;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SchoolYears.
 */
class SchoolYearsTest extends TestCase {

	/**
	 * A school year runs from 1 August to 31 July.
	 *
	 * @return void
	 */
	public function testYearOfSwitchesYearOnTheFirstOfAugust(): void {
		$years = new SchoolYears();

		self::assertSame('2025-2026', $years->yearOf(day: new DateTimeImmutable('2026-07-31')));
		self::assertSame('2026-2027', $years->yearOf(day: new DateTimeImmutable('2026-08-01')));
		self::assertSame('2025-2026', $years->yearOf(day: new DateTimeImmutable('2026-01-01')));
	}//end testYearOfSwitchesYearOnTheFirstOfAugust()

	/**
	 * A well-formed school year is bounded by 1 August and 31 July.
	 *
	 * @return void
	 */
	public function testBoundsOfAWellFormedYear(): void {
		$bounds = (new SchoolYears())->boundsOf(schoolYear: ' 2026-2027 ');

		self::assertNotNull($bounds);
		self::assertSame(['2026-08-01', '2027-07-31'], [$bounds[0]->format('Y-m-d'), $bounds[1]->format('Y-m-d')]);
	}//end testBoundsOfAWellFormedYear()

	/**
	 * A malformed year, or one whose second year does not follow the first, has no bounds.
	 *
	 * @return void
	 */
	public function testBoundsOfAMalformedYearIsNull(): void {
		$years = new SchoolYears();

		self::assertNull($years->boundsOf(schoolYear: '2026-2028'));
		self::assertNull($years->boundsOf(schoolYear: '2026'));
		self::assertNull($years->boundsOf(schoolYear: ''));
	}//end testBoundsOfAMalformedYearIsNull()
}//end class
