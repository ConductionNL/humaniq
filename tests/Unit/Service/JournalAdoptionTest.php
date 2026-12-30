<?php

/**
 * JournalAdoption unit tests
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
 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\JournalAdoption;
use PHPUnit\Framework\TestCase;

/**
 * A journal entry from an earlier attempt is adopted only when its totals match the run.
 */
class JournalAdoptionTest extends TestCase {

	/**
	 * The lines of a balanced payroll run.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const LINES = [
		['side' => 'debit', 'amount' => 3500.10],
		['side' => 'credit', 'amount' => 2800.05],
		['side' => 'credit', 'amount' => '700.05'],
	];

	/**
	 * Equal debit and credit totals adopt the entry.
	 *
	 * @return void
	 */
	public function testMatchingTotalsAdopt(): void {
		// The same totals in other lines and order still match.
		$adopted = [
			'lines' => [
				['side' => 'credit', 'amount' => 3500.10],
				['side' => 'debit', 'amount' => 1000.00],
				['side' => 'debit', 'amount' => 2500.10],
			],
		];

		$this->assertNull((new JournalAdoption())->adoptionMismatch($adopted, self::LINES, 'JP-7'));
	}//end testMatchingTotalsAdopt()

	/**
	 * Different totals refuse the entry, naming both sides of both postings.
	 *
	 * @return void
	 */
	public function testDifferentTotalsRefuse(): void {
		$adopted = ['lines' => [['side' => 'debit', 'amount' => 3500.00], ['side' => 'credit', 'amount' => 3500.00]]];

		$this->assertSame(
			'Shillinq-journaalpost JP-7 heeft debet 3500.00 en credit 3500.00, deze loonrun debet 3500.10 en credit 3500.10; niet overgenomen, controleer die met de hand.',
			(new JournalAdoption())->adoptionMismatch($adopted, self::LINES, 'JP-7')
		);
	}//end testDifferentTotalsRefuse()

	/**
	 * Lines without a known side, and non-array lines, do not count.
	 *
	 * @return void
	 */
	public function testUnknownSidesAreIgnored(): void {
		$adopted = [
			'lines' => [
				['side' => 'debit', 'amount' => 3500.10],
				['side' => 'memo', 'amount' => 99.0],
				'not a line',
				['amount' => 12.0],
				['side' => 'credit', 'amount' => 3500.10],
			],
		];

		$this->assertNull((new JournalAdoption())->adoptionMismatch($adopted, self::LINES, 'JP-7'));
	}//end testUnknownSidesAreIgnored()

	/**
	 * An entry without lines does not match a run that has them.
	 *
	 * @return void
	 */
	public function testEntryWithoutLinesRefuses(): void {
		$this->assertStringContainsString(
			'heeft debet 0.00 en credit 0.00',
			(string)(new JournalAdoption())->adoptionMismatch([], self::LINES, 'JP-7')
		);
	}//end testEntryWithoutLinesRefuses()

	/**
	 * A build error refuses with that error and the existing journal number.
	 *
	 * @return void
	 */
	public function testBuildErrorRefuses(): void {
		$refusal = (new JournalAdoption())->refusal(
			['error' => 'Geen grootboekrekening voor loonheffing.', 'lines' => []],
			['journalNumber' => 'JP-7', 'adopted' => []]
		);

		$this->assertSame(
			'Geen grootboekrekening voor loonheffing. Shillinq heeft al journaalpost JP-7 van een eerdere poging; controleer die met de hand.',
			$refusal
		);
	}//end testBuildErrorRefuses()

	/**
	 * Without a build error the refusal is the totals check.
	 *
	 * @return void
	 */
	public function testRefusalWithoutErrorChecksTotals(): void {
		$subject = new JournalAdoption();
		$built   = ['error' => null, 'lines' => self::LINES];

		$this->assertNull($subject->refusal($built, ['journalNumber' => 'JP-7', 'adopted' => ['lines' => self::LINES]]));
		$this->assertStringStartsWith(
			'Shillinq-journaalpost JP-7 heeft debet 0.00',
			(string)$subject->refusal($built, ['journalNumber' => 'JP-7', 'adopted' => ['lines' => []]])
		);
	}//end testRefusalWithoutErrorChecksTotals()
}//end class
