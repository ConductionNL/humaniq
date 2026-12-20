<?php

/**
 * The income period part of an income relationship line, branch by branch.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll\Loonaangifte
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
 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll\Loonaangifte;

use OCA\Humaniq\Payroll\Loonaangifte\LineFacts;
use OCA\Humaniq\Payroll\Loonaangifte\PeriodPart;
use PHPUnit\Framework\TestCase;

/**
 * PeriodPart derives the income code, relationship kind, indicators and tax table.
 */
class PeriodPartTest extends TestCase {

	/**
	 * Facts without an engine result: the period part never reads one.
	 *
	 * @param array<string, mixed> $employee Employee fields.
	 * @param array<string, mixed> $contract Contract fields.
	 * @param array<string, mixed> $payslip Payslip fields.
	 *
	 * @return LineFacts
	 */
	private function facts(array $employee=[], array $contract=[], array $payslip=[]): LineFacts {
		return new LineFacts($employee, $contract, $payslip, null, ['2026-03-01', '2026-03-31']);
	}//end facts()

	/**
	 * A DGA without insurance is code 17, public sector staff is 11, everyone else 15.
	 *
	 * @return void
	 */
	public function testTheIncomeCode(): void {
		$uninsured = ['engineInputSnapshot' => ['verzekeringsplichtig' => false]];

		self::assertSame('17', PeriodPart::incomeCode($this->facts(['isDga' => true], [], $uninsured)));
		self::assertSame('15', PeriodPart::incomeCode($this->facts(['isDga' => true])), 'an insured DGA is a normal employee');
		self::assertSame('15', PeriodPart::incomeCode($this->facts([], [], $uninsured)), 'uninsured alone is not a DGA');
		self::assertSame('11', PeriodPart::incomeCode($this->facts(['publicSectorRegime' => 'ambtenarenwet'])));
		self::assertSame('15', PeriodPart::incomeCode($this->facts(['publicSectorRegime' => '  '])));
	}//end testTheIncomeCode()

	/**
	 * A four-weekly period ends in -Pnn.
	 *
	 * @return void
	 */
	public function testFourWeeklyPeriods(): void {
		self::assertTrue(PeriodPart::fourWeekly($this->facts([], [], ['period' => '2026-P03'])));
		self::assertFalse(PeriodPart::fourWeekly($this->facts([], [], ['period' => '2026-03'])));
		self::assertFalse(PeriodPart::fourWeekly($this->facts()));
	}//end testFourWeeklyPeriods()

	/**
	 * The relationship kind follows the sector and the contract type; code 17 has none.
	 *
	 * @return void
	 */
	public function testTheRelationshipKind(): void {
		$kind = static fn (LineFacts $f, string $code): ?string => PeriodPart::make($f, $code, '2026-01-01')['CdAard'];

		self::assertNull($kind($this->facts(), '17'));
		self::assertSame('18', $kind($this->facts(['publicSectorRegime' => 'ambtenarenwet']), '11'));
		self::assertSame('83', $kind($this->facts([], ['type' => 'bbl']), '15'));
		self::assertSame('11', $kind($this->facts([], ['type' => 'agency']), '15'));
		self::assertSame('1', $kind($this->facts([], ['type' => 'permanent']), '15'));
		self::assertSame('1', $kind($this->facts(), '15'));
	}//end testTheRelationshipKind()

	/**
	 * The start date is the later of the relationship start and the period start.
	 *
	 * @return void
	 */
	public function testTheStartDateIsNeverBeforeThePeriod(): void {
		self::assertSame('2026-03-01', PeriodPart::make($this->facts(), '15', '2026-01-15')['DatAanv']);
		self::assertSame('2026-03-12', PeriodPart::make($this->facts(), '15', '2026-03-12')['DatAanv']);
		self::assertSame('15', PeriodPart::make($this->facts(), '15', '2026-01-15')['SrtIV']);
	}//end testTheStartDateIsNeverBeforeThePeriod()

	/**
	 * The employment indicators are set for employment codes with an indicator kind, else null.
	 *
	 * @return void
	 */
	public function testTheEmploymentIndicators(): void {
		$open = $this->facts([], ['hoursPerWeek' => 36, 'writtenContract' => true]);
		$part = PeriodPart::make($open, '15', '2026-01-01');
		self::assertSame('J', $part['IndArbovOnbepTd'], 'no end date is an open-ended contract');
		self::assertSame('J', $part['IndSchriftArbov']);
		self::assertSame('N', $part['IndOprov']);

		$fixed = $this->facts([], ['hoursPerWeek' => 36, 'endDate' => '2026-12-31']);
		$part = PeriodPart::make($fixed, '15', '2026-01-01');
		self::assertSame('N', $part['IndArbovOnbepTd']);
		self::assertSame('N', $part['IndSchriftArbov']);

		self::assertSame('J', PeriodPart::make($this->facts([], ['type' => 'oproep', 'hoursPerWeek' => 20]), '15', '2026-01-01')['IndOprov']);
		self::assertSame('J', PeriodPart::make($this->facts([], ['hoursPerWeek' => 0]), '15', '2026-01-01')['IndOprov'], 'zero contract hours is on call');

		$dga = PeriodPart::make($this->facts(), '17', '2026-01-01');
		self::assertNull($dga['IndArbovOnbepTd']);
		self::assertNull($dga['IndOprov']);

		$civil = PeriodPart::make($this->facts(['publicSectorRegime' => 'ambtenarenwet']), '11', '2026-01-01');
		self::assertNull($civil['IndSchriftArbov'], 'kind 18 carries no indicators');

		$other = PeriodPart::make($this->facts(), '12', '2026-01-01');
		self::assertNull($other['IndArbovOnbepTd'], 'a non-employment code carries no indicators');
	}//end testTheEmploymentIndicators()

	/**
	 * The loonheffingskorting flag needs the credit applied and a non-anonymous rate.
	 *
	 * @return void
	 */
	public function testTheLoonheffingskortingFlag(): void {
		$applied = ['engineInputSnapshot' => ['loonheffingskortingToegepast' => true]];

		self::assertSame('J', PeriodPart::make($this->facts([], [], $applied), '15', '2026-01-01')['IndLhKort']);
		self::assertSame('N', PeriodPart::make($this->facts(), '15', '2026-01-01')['IndLhKort']);
		self::assertSame(
			'N',
			PeriodPart::make($this->facts([], [], $applied + ['anoniementariefApplied' => true]), '15', '2026-01-01')['IndLhKort']
		);
	}//end testTheLoonheffingskortingFlag()

	/**
	 * The tax table is 940 for the anonymous rate, else colour and period length.
	 *
	 * @return void
	 */
	public function testTheTaxTable(): void {
		$table = fn (array $payslip): string => PeriodPart::make($this->facts([], [], $payslip), '15', '2026-01-01')['LbTab'];

		self::assertSame('940', $table(['anoniementariefApplied' => true]));
		self::assertSame('012', $table([]));
		self::assertSame('022', $table(['engineInputSnapshot' => ['taxTableColor' => 'groen']]));
		self::assertSame('014', $table(['period' => '2026-P01']));
		self::assertSame('024', $table(['period' => '2026-P01', 'engineInputSnapshot' => ['taxTableColor' => 'groen']]));
	}//end testTheTaxTable()

	/**
	 * Insurance indicators and the Zvw code follow insurance status and the withholding mode.
	 *
	 * @return void
	 */
	public function testInsuranceIndicatorsAndTheZvwCode(): void {
		$insured = PeriodPart::make($this->facts(), '15', '2026-01-01');
		self::assertSame(['J', 'J', 'J'], [$insured['IndWAO'], $insured['IndWW'], $insured['IndZW']]);
		self::assertSame('K', $insured['CdZvw']);

		$withheld = PeriodPart::make($this->facts([], [], ['zvwMode' => 'inhouding']), '15', '2026-01-01');
		self::assertSame('M', $withheld['CdZvw']);

		$uninsured = PeriodPart::make($this->facts([], [], ['engineInputSnapshot' => ['verzekeringsplichtig' => false]]), '15', '2026-01-01');
		self::assertSame(['N', 'N', 'N'], [$uninsured['IndWAO'], $uninsured['IndWW'], $uninsured['IndZW']]);

		$dga = PeriodPart::make($this->facts(), '17', '2026-01-01');
		self::assertSame('N', $dga['IndWAO'], 'code 17 is never insured, whatever the snapshot says');
	}//end testInsuranceIndicatorsAndTheZvwCode()

}//end class
