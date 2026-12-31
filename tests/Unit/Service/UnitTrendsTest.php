<?php

/**
 * Unit tests for UnitTrends: a metric over the months for one org unit's
 * people, withheld for a unit below its minimum size, and the absence
 * frequency over the months.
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
 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Humaniq\Service\DepartmentFigures;
use OCA\Humaniq\Service\UnitTrendSources;
use OCA\Humaniq\Service\UnitTrends;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for UnitTrends.
 *
 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
 */
class UnitTrendsTest extends TestCase {

	/**
	 * The figures the trends hand their sums to.
	 *
	 * @var DepartmentFigures&MockObject
	 */
	private DepartmentFigures $figures;

	/**
	 * The trends under test, over real membership and periods.
	 *
	 * @var UnitTrends
	 */
	private UnitTrends $trends;

	/**
	 * The schemas the sources were asked to load, in order.
	 *
	 * @var array<int, string>
	 */
	private array $loaded = [];

	/**
	 * Build the trends over a mocked figures calculator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->figures = $this->createMock(DepartmentFigures::class);
		$this->trends  = new UnitTrends(figures: $this->figures);
		$this->loaded  = [];
	}//end setUp()

	/**
	 * The sources: a unit tree of u1 with child u2, ana in u2, bob elsewhere.
	 *
	 * @param array<int, string> $periodKeys The months to build.
	 * @param array<int, mixed>  $calls      Receives each call of the series closure.
	 *
	 * @return UnitTrendSources
	 */
	private function sources(array $periodKeys, array &$calls = []): UnitTrendSources {
		$tables = [
			'OrgUnit'       => [['id' => 'u1'], ['id' => 'u2', 'parentUnitId' => 'u1'], ['id' => 'u9']],
			'OrgAssignment' => [
				['orgUnitId' => 'u2', 'employeeId' => 'ana', 'startDate' => '2026-01-01'],
				['orgUnitId' => 'u9', 'employeeId' => 'bob', 'startDate' => '2026-01-01'],
			],
			'Payslip'       => [['id' => 'p1']],
		];
		$rows   = [
			'Employee' => [['id' => 'ana'], ['id' => 'bob']],
			'Absence'  => [['employeeId' => 'ana'], ['employeeId' => 'bob']],
			'PayrollRun' => [['id' => 'run-1']],
		];

		return new UnitTrendSources(
			periodKeys: $periodKeys,
			rows: $rows,
			load: function (string $schema) use ($tables): array {
				$this->loaded[] = $schema;

				return ($tables[$schema] ?? []);
			},
			seriesFor: function (array $periods, array $restricted, array $shares) use (&$calls): array {
				$calls[] = [$periods, $restricted, $shares];

				return [['date' => $periods[0], 'value' => 7.0]];
			},
		);
	}//end sources()

	/**
	 * A metric is computed from the rows of the unit's people only, with their shares.
	 *
	 * @return void
	 */
	public function testSeriesComputesFromTheUnitsPeopleOnly(): void {
		$calls  = [];
		$series = $this->trends->series(
			unit: ['id' => 'u1', 'metric' => 'headcount', 'minimumMembers' => 1],
			sources: $this->sources(periodKeys: ['2026-05'], calls: $calls)
		);

		$this->assertSame([['date' => '2026-05', 'value' => 7.0]], $series);
		$this->assertSame([['2026-05']], [$calls[0][0]]);
		$this->assertSame(['ana' => 1.0], $calls[0][2]);
		$this->assertSame([['id' => 'ana']], $calls[0][1]['Employee']);
		$this->assertSame([['employeeId' => 'ana']], $calls[0][1]['Absence']);
		$this->assertNotContains('Payslip', $this->loaded);
	}//end testSeriesComputesFromTheUnitsPeopleOnly()

	/**
	 * A month below the minimum size is withheld in the shape of its metric.
	 *
	 * @return void
	 */
	public function testSeriesWithholdsAMonthBelowTheMinimumInTheMetricsShape(): void {
		$expected = [
			'headcount'          => ['date' => '2026-05', 'headcount' => null, 'starters' => null, 'leavers' => null, 'suppressed' => 'unit-too-small'],
			'approval-lead-time' => ['date' => '2026-05', 'median' => null, 'p90' => null, 'suppressed' => 'unit-too-small'],
			'absence-rate'       => ['date' => '2026-05', 'value' => null, 'suppressed' => 'unit-too-small'],
		];

		foreach ($expected as $metric => $row) {
			$calls  = [];
			$series = $this->trends->series(
				unit: ['id' => 'u1', 'metric' => $metric, 'minimumMembers' => 2],
				sources: $this->sources(periodKeys: ['2026-05'], calls: $calls)
			);

			$this->assertSame([$row], $series, $metric);
			$this->assertSame([], $calls, $metric.' is not computed');
		}
	}//end testSeriesWithholdsAMonthBelowTheMinimumInTheMetricsShape()

	/**
	 * Payroll cost loads the payslips and takes its figure from the wage cost of the unit's shares.
	 *
	 * @return void
	 */
	public function testPayrollCostUsesTheWageCostOfTheUnitsShares(): void {
		$this->figures->expects($this->once())
			->method('wageCost')
			->with([['id' => 'run-1']], [['id' => 'p1']], ['ana' => 1.0], '2026-05')
			->willReturn(1234.5);

		$calls  = [];
		$series = $this->trends->series(
			unit: ['id' => 'u1', 'metric' => 'payroll-cost', 'minimumMembers' => 1],
			sources: $this->sources(periodKeys: ['2026-05'], calls: $calls)
		);

		$this->assertSame([['date' => '2026-05', 'value' => 1234.5]], $series);
		$this->assertSame([], $calls);
		$this->assertContains('Payslip', $this->loaded);
	}//end testPayrollCostUsesTheWageCostOfTheUnitsShares()

	/**
	 * Each month is measured on its own: a month before anyone was placed in the unit is withheld.
	 *
	 * @return void
	 */
	public function testSeriesMeasuresEachMonthOnItsOwn(): void {
		$calls  = [];
		$series = $this->trends->series(
			unit: ['id' => 'u1', 'metric' => 'headcount', 'minimumMembers' => 1],
			sources: $this->sources(periodKeys: ['2025-12', '2026-01'], calls: $calls)
		);

		$this->assertSame(['2025-12', '2026-01'], array_column($series, 'date'));
		$this->assertSame('unit-too-small', $series[0]['suppressed']);
		$this->assertSame(7.0, $series[1]['value']);
		$this->assertCount(1, $calls);
		$this->assertSame(['2026-01'], $calls[0][0]);
	}//end testSeriesMeasuresEachMonthOnItsOwn()

	/**
	 * The frequency series uses the shares it is given for every month.
	 *
	 * @return void
	 */
	public function testFrequencySeriesUsesTheGivenShares(): void {
		$cases = [['employeeId' => 'ana']];
		$this->figures->expects($this->exactly(2))
			->method('frequency')
			->willReturnCallback(function (array $given, array $people, DateTimeImmutable $start, DateTimeImmutable $end) use ($cases): float {
				$this->assertSame($cases, $given);
				$this->assertSame(['ana' => 0.5], $people);

				return (float)$end->format('j');
			});

		$series = $this->trends->frequencySeries(periodKeys: ['2026-02', '2026-03'], cases: $cases, contracts: [], shares: ['ana' => 0.5]);

		$this->assertSame([['date' => '2026-02', 'value' => 28.0], ['date' => '2026-03', 'value' => 31.0]], $series);
	}//end testFrequencySeriesUsesTheGivenShares()

	/**
	 * Without shares the people are those under contract in the month.
	 *
	 * @return void
	 */
	public function testFrequencySeriesFallsBackToTheContractShares(): void {
		$contracts = [
			['employeeId' => 'ana', 'startDate' => '2026-01-01'],
			['employeeId' => 'bob', 'startDate' => '2026-02-16', 'endDate' => '2026-02-28'],
		];
		$this->figures->expects($this->once())
			->method('frequency')
			->with([], ['ana' => 1.0, 'bob' => 0.4643], $this->anything(), $this->anything())
			->willReturn(null);

		$series = $this->trends->frequencySeries(periodKeys: ['2026-02'], cases: [], contracts: $contracts, shares: null);

		$this->assertSame([['date' => '2026-02', 'value' => null]], $series);
	}//end testFrequencySeriesFallsBackToTheContractShares()

}//end class
