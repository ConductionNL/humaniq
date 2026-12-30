<?php

/**
 * PersonnelBudgetMonth unit tests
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
 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PersonnelBudgetMonth;
use PHPUnit\Framework\TestCase;

/**
 * The month state of a place being budgeted starts empty, with a raise factor of 1.
 *
 * @covers \OCA\Humaniq\Service\PersonnelBudgetMonth
 */
class PersonnelBudgetMonthTest extends TestCase {

	/**
	 * A new month holds no rows, mutations or place, no scale minimum and a neutral raise.
	 *
	 * @return void
	 */
	public function testANewMonthStartsEmptyWithANeutralRaise(): void {
		$month = new PersonnelBudgetMonth();

		self::assertSame([], $month->rows);
		self::assertSame([], $month->mutations);
		self::assertSame([], $month->place);
		self::assertNull($month->minimum);
		self::assertSame(1.0, $month->raise);
		self::assertSame('', $month->day);
	}

	/**
	 * The service fills the state in place: every field keeps what it is given.
	 *
	 * @return void
	 */
	public function testTheFieldsKeepWhatTheServiceSetsThem(): void {
		$month            = new PersonnelBudgetMonth();
		$month->rows      = ['places' => [['id' => 'p1']]];
		$month->mutations = [['type' => 'raise']];
		$month->raise     = 1.025;
		$month->place     = ['id' => 'p1'];
		$month->minimum   = 2750.5;
		$month->day       = '2026-03-01';

		self::assertSame(['places' => [['id' => 'p1']]], $month->rows);
		self::assertSame([['type' => 'raise']], $month->mutations);
		self::assertSame(1.025, $month->raise);
		self::assertSame(['id' => 'p1'], $month->place);
		self::assertSame(2750.5, $month->minimum);
		self::assertSame('2026-03-01', $month->day);
	}

	/**
	 * Two months do not share state.
	 *
	 * @return void
	 */
	public function testTwoMonthsDoNotShareState(): void {
		$first      = new PersonnelBudgetMonth();
		$first->day = '2026-01-01';

		$second = new PersonnelBudgetMonth();

		self::assertSame('', $second->day);
	}
}
