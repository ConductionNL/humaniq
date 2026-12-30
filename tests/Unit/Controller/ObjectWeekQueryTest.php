<?php

/**
 * Unit tests for ObjectWeekQuery: the object type, reference and day of one week-of-hours question.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/hours-leaf/spec.md#requirement-the-hours-surface-shows-the-week-per-person
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use DateTimeImmutable;
use OCA\Humaniq\Controller\ObjectWeekQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * ObjectWeekQuery starts empty and keeps what it is given.
 *
 * @spec openspec/specs/hours-leaf/spec.md#requirement-the-hours-surface-shows-the-week-per-person
 */
#[CoversClass(ObjectWeekQuery::class)]
final class ObjectWeekQueryTest extends TestCase {

	/**
	 * A new query names no object type, reference or day.
	 *
	 * @return void
	 */
	public function testANewOneIsEmpty(): void {
		$run = new ObjectWeekQuery();

		$this->assertSame(expected: '', actual: $run->type);
		$this->assertSame(expected: '', actual: $run->ref);
		$this->assertSame(expected: null, actual: $run->day);
	}//end testANewOneIsEmpty()

	/**
	 * The object type, reference and day are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesWhatItIsGiven(): void {
		$day = new DateTimeImmutable('2027-01-04');
		$run = new ObjectWeekQuery();

		$run->type = 'project';
		$run->ref  = 'proj-4';
		$run->day  = $day;

		$this->assertSame(expected: 'project', actual: $run->type);
		$this->assertSame(expected: 'proj-4', actual: $run->ref);
		$this->assertSame(expected: $day, actual: $run->day);
	}//end testItCarriesWhatItIsGiven()
}//end class
