<?php

/**
 * Payroll journal totals test
 *
 * Why a payroll run cannot make a journal entry: a missing or non-numeric
 * total, a negative total, nothing to post, or a period that is not a month;
 * and the totals in cents.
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
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayrollJournalTotals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The refusal diagnostics of a payroll journal, in order.
 */
#[CoversClass(\OCA\Humaniq\Service\PayrollJournalTotals::class)]
#[UsesClass(\OCA\Humaniq\Service\WagePeriod::class)]
class PayrollJournalTotalsTest extends TestCase {

	/**
	 * A postable run.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed>
	 */
	private static function payrollRun(array $overrides = []): array {
		return array_merge(['period' => '2026-05', 'totalGross' => '3800.00', 'totalEmployerCharges' => 1100.5, 'totalLoonheffing' => 900, 'totalNet' => 2900, 'totalReimbursements' => 0], $overrides);
	}//end payrollRun()

	/**
	 * A complete monthly run posts; its totals read in cents.
	 *
	 * @return void
	 */
	public function testACompleteMonthlyRunPosts(): void {
		$totals = new PayrollJournalTotals(self::payrollRun());

		self::assertNull($totals->refusal());
		self::assertSame([380000, 110050, 0], [$totals->cents('totalGross'), $totals->cents('totalEmployerCharges'), $totals->cents('missingField')]);
	}//end testACompleteMonthlyRunPosts()

	/**
	 * A period that is not a month cannot be dated, after every total checked out.
	 *
	 * @return void
	 */
	public function testANonMonthPeriodCannotBeDated(): void {
		self::assertSame(
			'PayrollRun-periode is geen maand in de vorm JJJJ-MM; een loonjournaalpost heeft een boekdatum nodig. Corrigeer de periode van de loonrun.',
			(new PayrollJournalTotals(self::payrollRun(['period' => '2026-W20'])))->refusal()
		);
		self::assertSame('PayrollRun-veld "totalNet" ontbreekt of is niet numeriek.', (new PayrollJournalTotals(self::payrollRun(['period' => 'mei', 'totalNet' => 'n/a'])))->refusal());
	}//end testANonMonthPeriodCannotBeDated()
}//end class
