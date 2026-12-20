<?php

/**
 * Unit tests for ProformaPayslipService.
 *
 * Pins the proforma-payslip contract (design.md D1/D2/D3/D7): the anchor
 * input reproduces the payroll-core-engine's hand-computed €3.081,17 net
 * digit-for-digit, a `groen` case drops arbeidskorting, an AOW-age
 * `dateOfBirth` takes the reduced path, a part-time factor scales the gross
 * before the same chain, a one-off bijzondere beloning is folded in as a
 * combined-loon estimate, malformed input throws `\InvalidArgumentException`
 * (the controller's 400 source), and the service is a stateless wrapper that
 * never touches OpenRegister's ObjectService — the constructor takes no
 * ObjectService/container dependency at all, and two identical calls return
 * identical figures (persists nothing, REQ-PRO-001).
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
 * @spec openspec/specs/proforma-payslip/spec.md#REQ-PRO-001
 * @spec openspec/specs/proforma-payslip/spec.md#REQ-PRO-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Service\EmployerPremiumSettings;
use OCA\Humaniq\Service\ProformaPayslipService;
use OCA\Humaniq\Service\SettingsService;
use OCP\AppFramework\Services\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ProformaPayslipService.
 *
 * @spec openspec/specs/proforma-payslip/spec.md#REQ-PRO-001
 * @spec openspec/specs/proforma-payslip/spec.md#REQ-PRO-006
 */
class ProformaPayslipServiceTest extends TestCase {

	/**
	 * design.md D7 / REQ-PRO-006 anchor scenario: reproduces the
	 * payroll-core-engine design.md D2 hand-computed figures exactly.
	 *
	 * @return void
	 */
	public function testAnchorInputReproducesTheEngineNetExactly(): void {
		$service = $this->buildService();

		$breakdown = $service->simulate(
			[
				'gross' => 3800,
				'table' => 'wit',
				'loonheffingskorting' => true,
				'dateOfBirth' => '1990-04-12',
				'period' => '2026-02',
				'parttime' => 1.0,
				'bijzonder' => 0,
				'aof' => 'laag',
				'whk' => 1.52,
			]
		);

		$this->assertSame(718.83, $breakdown['loonheffing']);
		$this->assertSame(473.75, $breakdown['arbeidskorting']);
		$this->assertSame(231.80, $breakdown['zvw']);
		$this->assertSame(419.14, $breakdown['werknemersverzekeringen']);
		$this->assertSame(304.00, $breakdown['vakantiegeldReserved']);
		$this->assertSame(3081.17, $breakdown['nettoPay']);

	}//end testAnchorInputReproducesTheEngineNetExactly()

	/**
	 * REQ-PRO-006 scenario: a part-time factor scales the gross before the
	 * same chain runs — `grossMonthlySalaryCents` reflects €1.900,00.
	 *
	 * @return void
	 */
	public function testParttimeFactorScalesGrossBeforeTheSameChain(): void {
		$service = $this->buildService();

		$breakdown = $service->simulate(
			[
				'gross' => 3800,
				'table' => 'wit',
				'dateOfBirth' => '1990-04-12',
				'period' => '2026-02',
				'parttime' => 0.5,
				'aof' => 'laag',
				'whk' => 1.52,
			]
		);

		$this->assertSame(1900.0, $breakdown['grossPay']);

		// The rest is exactly the breakdown of a full-time €1.900 wage: a
		// scaled gross through the same chain, no part-time tax logic.
		$fullTime1900 = $service->simulate(
			[
				'gross' => 1900,
				'table' => 'wit',
				'dateOfBirth' => '1990-04-12',
				'period' => '2026-02',
				'parttime' => 1.0,
				'aof' => 'laag',
				'whk' => 1.52,
			]
		);
		foreach (['loonheffing', 'arbeidskorting', 'volksverzekeringen', 'zvw', 'werknemersverzekeringen', 'employerCharges', 'vakantiegeldReserved', 'nettoPay'] as $component) {
			$this->assertSame($fullTime1900[$component], $breakdown[$component], $component);
		}

	}//end testParttimeFactorScalesGrossBeforeTheSameChain()

	/**
	 * REQ-PRO-006 scenario: a one-off bijzondere beloning is folded into the
	 * period gross as a combined-loon estimate (€3.800 + €1.000 = €4.800),
	 * explicitly labelled as NOT the statutory bijzonder tarief.
	 *
	 * @return void
	 */
	public function testBijzondereBeloningIsACombinedLoonEstimate(): void {
		$service = $this->buildService();

		$breakdown = $service->simulate(
			[
				'gross' => 3800,
				'table' => 'wit',
				'dateOfBirth' => '1990-04-12',
				'period' => '2026-02',
				'parttime' => 1.0,
				'bijzonder' => 1000,
				'aof' => 'laag',
				'whk' => 1.52,
			]
		);

		$this->assertSame(4800.0, $breakdown['grossPay']);
		$this->assertStringContainsString('combinedLoon', $breakdown['bijzondereBeloningNote']);
		$this->assertStringContainsString('bijzonder tarief', $breakdown['bijzondereBeloningNote']);

		// Combined loon through the regular maandtabel: the same figures as a
		// plain €4.800 monthly wage, no bijzonder tarief applied.
		$plain4800 = $service->simulate(
			[
				'gross' => 4800,
				'table' => 'wit',
				'dateOfBirth' => '1990-04-12',
				'period' => '2026-02',
				'parttime' => 1.0,
				'aof' => 'laag',
				'whk' => 1.52,
			]
		);
		$this->assertSame($plain4800['loonheffing'], $breakdown['loonheffing']);
		$this->assertSame($plain4800['nettoPay'], $breakdown['nettoPay']);

	}//end testBijzondereBeloningIsACombinedLoonEstimate()

	/**
	 * REQ-PCE-parity scenario carried into proforma: groene tabel applies no
	 * arbeidskorting.
	 *
	 * @return void
	 */
	public function testGroeneTabelDropsArbeidskorting(): void {
		$service = $this->buildService();

		$breakdown = $service->simulate(
			[
				'gross' => 3800,
				'table' => 'groen',
				'dateOfBirth' => '1990-04-12',
				'period' => '2026-02',
				'aof' => 'laag',
				'whk' => 1.52,
			]
		);

		$this->assertSame(0.0, $breakdown['arbeidskorting']);
		$this->assertGreaterThan(0.0, $breakdown['loonheffing']);

	}//end testGroeneTabelDropsArbeidskorting()

	/**
	 * An AOW-age `dateOfBirth` (relative to the run period) takes the
	 * calculator's own reduced AOW path — no code branch in this service,
	 * the raw date is passed straight through (design.md D2).
	 *
	 * @return void
	 */
	public function testAowAgeDateOfBirthTakesTheReducedPath(): void {
		$service = $this->buildService();

		$breakdown = $service->simulate(
			[
				'gross' => 3800,
				'table' => 'wit',
				'dateOfBirth' => '1955-01-01',
				'period' => '2026-02',
				'aof' => 'laag',
				'whk' => 1.52,
			]
		);

		// AOW-age below the below-AOW anchor's loonheffing: no AOW/ANW
		// volksverzekeringen component and the OUK korting applies, so the
		// figures MUST differ from the below-AOW anchor case.
		$this->assertNotSame(718.83, $breakdown['loonheffing']);

	}//end testAowAgeDateOfBirthTakesTheReducedPath()

	/**
	 * REQ-PRO-002 malformed-input scenario: a non-numeric gross throws
	 * (the controller's 400 source).
	 *
	 * @return void
	 */
	public function testNonNumericGrossThrows(): void {
		$service = $this->buildService();

		$this->expectException(\InvalidArgumentException::class);
		$service->simulate(['gross' => 'n/a']);

	}//end testNonNumericGrossThrows()

	/**
	 * An unknown table colour throws.
	 *
	 * @return void
	 */
	public function testUnknownTableColourThrows(): void {
		$service = $this->buildService();

		$this->expectException(\InvalidArgumentException::class);
		$service->simulate(['gross' => 3800, 'table' => 'blauw']);

	}//end testUnknownTableColourThrows()

	/**
	 * REQ-PRO-001: the service holds no state between calls and is
	 * deterministic — every figure comes from `PayrollCalculator::calculate()`,
	 * no tax parameter is computed in the proforma service itself.
	 *
	 * @return void
	 */
	public function testSimulateIsStatelessAndDeterministic(): void {
		$service = $this->buildService();

		$input = [
			'gross' => 3800,
			'table' => 'wit',
			'dateOfBirth' => '1990-04-12',
			'period' => '2026-02',
			'aof' => 'laag',
			'whk' => 1.52,
		];

		$first = $service->simulate($input);
		$second = $service->simulate($input);

		$this->assertSame($first, $second);

	}//end testSimulateIsStatelessAndDeterministic()

	/**
	 * REQ-PRO-001 "Computing a simulation writes no object" scenario: the
	 * service is constructed from exactly `PayrollCalculator` +
	 * `SettingsService` — NO ObjectService or DI container dependency is
	 * declared, so it is structurally incapable of writing an object.
	 *
	 * @return void
	 */
	public function testConstructorDeclaresNoObjectServiceDependency(): void {
		$reflection = new \ReflectionClass(ProformaPayslipService::class);
		$constructor = $reflection->getConstructor();
		$this->assertNotNull($constructor);

		foreach ($constructor->getParameters() as $parameter) {
			$type = $parameter->getType();
			$typeName = ($type instanceof \ReflectionNamedType) ? $type->getName() : '';
			$this->assertStringNotContainsStringIgnoringCase('ObjectService', $typeName);
			$this->assertStringNotContainsStringIgnoringCase('ContainerInterface', $typeName);
		}

	}//end testConstructorDeclaresNoObjectServiceDependency()

	/**
	 * Without a loonheffingskorting parameter the korting applies, as with
	 * an explicit true; an explicit false reaches the calculator.
	 *
	 * @return void
	 */
	public function testAMissingKortingParameterAppliesTheKortingAndFalseReachesTheCalculator(): void {
		$service = $this->buildService();
		$params = ['gross' => 3800, 'table' => 'wit', 'dateOfBirth' => '1990-04-12', 'period' => '2026-02', 'aof' => 'laag', 'whk' => 1.52];

		$missing = $service->simulate($params);
		$without = $service->simulate($params + ['loonheffingskorting' => false]);

		$this->assertTrue($missing['input']['loonheffingskorting']);
		$this->assertSame(3081.17, $missing['nettoPay']);
		$this->assertSame(473.75, $missing['arbeidskorting']);
		$this->assertFalse($without['input']['loonheffingskorting']);
		$this->assertSame(0.0, (float)$without['arbeidskorting']);
		$this->assertLessThan(3081.17, $without['nettoPay']);

	}//end testAMissingKortingParameterAppliesTheKortingAndFalseReachesTheCalculator()

	/**
	 * Build a `ProformaPayslipService` with the default employer premiums
	 * (the real `nl-2026` `TaxTables` load is exercised for real — no fake
	 * of the engine under test).
	 *
	 * @return ProformaPayslipService
	 */
	private function buildService(): ProformaPayslipService {
		return new ProformaPayslipService(new PayrollCalculator(), new EmployerPremiumSettings($this->createMock(IAppConfig::class)));
	}//end buildService()

	/**
	 * Golden: the full breakdown, key for key and in order, for two inputs (explicit and defaulted levies).
	 *
	 * @return void
	 */
	public function testTheFullBreakdownMatchesTheGolden(): void {
		$golden  = json_decode((string)file_get_contents(__DIR__.'/../../fixtures/golden/proforma-payslip.json'), true, 512, JSON_THROW_ON_ERROR);
		$service = $this->buildService();

		$actual = [
			'explicit' => $service->simulate(['gross' => '4200.50', 'table' => 'groen', 'loonheffingskorting' => 'false', 'dateOfBirth' => '1958-01-01', 'period' => '2026-03', 'parttime' => '0.8', 'bijzonder' => '250', 'aof' => 'hoog', 'whk' => '2.1']),
			'defaulted' => $service->simulate(['gross' => 2500, 'period' => '2026-07']),
		];

		$this->assertSame(json_encode($golden), json_encode($actual));

	}//end testTheFullBreakdownMatchesTheGolden()

	/**
	 * A period without a tax table is refused, naming the period.
	 *
	 * @return void
	 */
	public function testAPeriodWithoutTablesIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessageMatches('/^Belastingtabel voor periode 1999-01 is niet beschikbaar: /');
		$this->buildService()->simulate(['gross' => 3800, 'period' => '1999-01']);

	}//end testAPeriodWithoutTablesIsRefused()

	/**
	 * Without a period the current month is simulated: it is echoed back, or,
	 * in a year whose tables have not shipped yet, named in the refusal.
	 *
	 * @return void
	 */
	public function testAMissingPeriodDefaultsToTheCurrentMonth(): void {
		$month = (new \DateTimeImmutable())->format('Y-m');
		try {
			$result = $this->buildService()->simulate(['gross' => 3800, 'aof' => 'laag', 'whk' => 1.52]);
		} catch (\InvalidArgumentException $e) {
			$this->assertStringStartsWith('Belastingtabel voor periode ' . $month . ' ', $e->getMessage());
			return;
		}

		$this->assertSame($month, $result['input']['period']);
	}//end testAMissingPeriodDefaultsToTheCurrentMonth()

}//end class
