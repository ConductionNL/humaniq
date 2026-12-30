<?php

/**
 * Unit tests for PayrollRunCommand and ProformaPayslipCommand.
 *
 * Pins the options passed to the services, the refusals, every printed line
 * and the exit codes of both commands.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use InvalidArgumentException;
use OCA\Humaniq\Command\PayrollRunCommand;
use OCA\Humaniq\Command\PrivilegedSessionResolver;
use OCA\Humaniq\Command\ProformaPayslipCommand;
use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Service\EmployerPremiumSettings;
use OCA\Humaniq\Service\PayrollRunService;
use OCA\Humaniq\Service\ProformaPayslipService;
use OCP\AppFramework\Services\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The payroll-run and pro-forma commands print and exit exactly as pinned.
 */
#[CoversClass(\OCA\Humaniq\Command\PayrollRunCommand::class)]
#[CoversClass(\OCA\Humaniq\Command\ProformaPayslipCommand::class)]
#[UsesTrait(\OCA\Humaniq\Command\TrimmedOptions::class)]
#[UsesClass(\OCA\Humaniq\Command\PrivilegedSessionResolver::class)]
#[UsesClass(\OCA\Humaniq\Payroll\CalculationInput::class)]
#[UsesClass(\OCA\Humaniq\Payroll\CalculationInputMapper::class)]
#[UsesClass(\OCA\Humaniq\Payroll\CalculationLevies::class)]
#[UsesClass(\OCA\Humaniq\Payroll\CalculationResult::class)]
#[UsesClass(\OCA\Humaniq\Payroll\CalculationWage::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\ExprEvaluator::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\AbstractOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\BandOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\BracketOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\CappedRateOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\ClampOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\ExprOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\MatchOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\OpRegistry::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\PhpStepOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\PiecewiseAccrueOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\QuantizeOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\RateOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\TaperOp::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\PackInterpreter::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\PackRunResult::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\PredicateEvaluator::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\RefResolver::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Rounder::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\StepContext::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\Vocabulary::class)]
#[UsesClass(\OCA\Humaniq\Payroll\InsuranceTariffs::class)]
#[UsesClass(\OCA\Humaniq\Payroll\JurisdictionPack::class)]
#[UsesClass(\OCA\Humaniq\Payroll\PackRepository::class)]
#[UsesClass(\OCA\Humaniq\Payroll\PayPeriod::class)]
#[UsesClass(\OCA\Humaniq\Payroll\PayrollCalculator::class)]
#[UsesClass(\OCA\Humaniq\Payroll\PensionPremium::class)]
#[UsesClass(\OCA\Humaniq\Payroll\SpecialPayment::class)]
#[UsesClass(\OCA\Humaniq\Payroll\StepHandlerRegistry::class)]
#[UsesClass(\OCA\Humaniq\Payroll\TaxTables::class)]
#[UsesClass(\OCA\Humaniq\Payroll\WageTaxElection::class)]
#[UsesClass(\OCA\Humaniq\Service\EmployerPremiumSettings::class)]
#[UsesClass(\OCA\Humaniq\Service\ProformaPayslipService::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\ExprTokenizer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Humaniq\Payroll\Dsl\Ops\NumericOps::class)]
class PayrollRunAndProformaCommandsTest extends TestCase {

	/**
	 * --period is required; the run report prints every line; only calculated/exists exit 0.
	 *
	 * @return void
	 */
	public function testPayrollRun(): void {
		$service = $this->createMock(PayrollRunService::class);
		$service->expects(self::exactly(2))->method('runFor')->willReturnCallback(
			static fn (string $period, ?string $administration, bool $recalculate): array => ($administration === 'ADM-2' && $recalculate === true)
				? [
					'period' => $period, 'administrationId' => 'ADM-2', 'runId' => 'run-9', 'status' => 'calculated', 'message' => 'Berekend.',
					'computed' => [['employee' => 'Sanne', 'payslipId' => 'ps-1']],
					'skipped' => [['employee' => 'Kees', 'reason' => 'geen contract']],
					'totals' => ['totalGross' => 3800, 'totalLoonheffing' => 718.83, 'totalEmployerCharges' => 650.94, 'totalNet' => 3081.17],
				]
				: [
					'period' => $period, 'administrationId' => 'ADM-001', 'runId' => null, 'status' => 'refused', 'message' => 'Al geboekt.',
					'computed' => [], 'skipped' => [], 'totals' => null,
				]
		);

		$tester = new CommandTester(new PayrollRunCommand($service, $this->adminSession()));
		self::assertSame(1, $tester->execute(['--period' => '  ']));
		self::assertSame("--period is verplicht (JJJJ-MM).\n", $tester->getDisplay());

		self::assertSame(0, $tester->execute(['--period' => ' 2026-02 ', '--administration' => ' ADM-2 ', '--recalculate' => true, '--as-user' => 'admin']));
		self::assertSame(
			"Humaniq payroll run\n"
			."  periode        : 2026-02\n"
			."  administratie  : ADM-2\n"
			."  run            : run-9\n"
			."  status         : calculated — Berekend.\n"
			."    berekend     : Sanne (loonstrook ps-1)\n"
			."    overgeslagen : Kees — geen contract\n"
			."  totalen        : bruto 3800.00 / loonheffing 718.83 / werkgeverslasten 650.94 / netto 3081.17\n",
			$tester->getDisplay()
		);

		self::assertSame(1, $tester->execute(['--period' => '2026-02', '--administration' => ' ', '--as-user' => 'admin']));
		self::assertSame("Humaniq payroll run\n  periode        : 2026-02\n  administratie  : ADM-001\n  run            : geen\n  status         : refused — Al geboekt.\n", $tester->getDisplay());

	}//end testPayrollRun()

	/**
	 * A recalculation of an approved run is refused by the service, and occ
	 * reports that refusal with a non-zero exit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md
	 */
	public function testARecalculationOfAnApprovedRunExitsNonZero(): void {
		$service = $this->createMock(PayrollRunService::class);
		$service->expects(self::exactly(2))->method('runFor')->with('2026-02', self::anything(), true)->willReturn(
			[
				'period' => '2026-02', 'administrationId' => 'ADM-001', 'runId' => 'run-1', 'status' => 'refused-not-draft',
				'message' => 'Loonrun is goedgekeurd.', 'computed' => [], 'skipped' => [], 'totals' => null,
			]
		);

		$tester = new CommandTester(new PayrollRunCommand($service, $this->adminSession()));

		// adminSession() expects two runs; both the plain and the administration-scoped call refuse.
		foreach ([[], ['--administration' => 'ADM-001']] as $extra) {
			self::assertSame(1, $tester->execute(array_merge(['--period' => '2026-02', '--recalculate' => true, '--as-user' => 'admin'], $extra)));
			self::assertStringContainsString('status         : refused-not-draft', $tester->getDisplay());
		}

	}//end testARecalculationOfAnApprovedRunExitsNonZero()

	/**
	 * Without an administrator session the run refuses before reading anything:
	 * a console process has no user, so the field authorization would hide
	 * every salary and the run would pay nobody.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-006
	 */
	public function testPayrollRunRefusesWithoutAnAdministratorSession(): void {
		$service = $this->createMock(PayrollRunService::class);
		$service->expects(self::never())->method('runFor');

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => $uid === 'nobody' ? null : $this->createMock(IUser::class));
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$session = $this->createMock(IUserSession::class);
		$session->expects(self::never())->method('setUser');

		$tester = new CommandTester(new PayrollRunCommand($service, new PrivilegedSessionResolver($users, $groups, $session)));

		self::assertSame(1, $tester->execute(['--period' => '2026-02']));
		self::assertSame("--as-user is verplicht.\n", $tester->getDisplay());

		self::assertSame(1, $tester->execute(['--period' => '2026-02', '--as-user' => 'nobody']));
		self::assertStringContainsString("Onbekende gebruiker 'nobody'", $tester->getDisplay());

		self::assertSame(1, $tester->execute(['--period' => '2026-02', '--as-user' => 'medewerker']));
		self::assertStringContainsString('geen Nextcloud-beheerder', $tester->getDisplay());

	}//end testPayrollRunRefusesWithoutAnAdministratorSession()

	/**
	 * A resolver whose `admin` is a real administrator; the session is set once per run.
	 *
	 * @return PrivilegedSessionResolver
	 */
	private function adminSession(): PrivilegedSessionResolver {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($this->createMock(IUser::class));
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$session = $this->createMock(IUserSession::class);
		$session->expects(self::exactly(2))->method('setUser');

		return new PrivilegedSessionResolver($users, $groups, $session);

	}//end adminSession()

	/**
	 * The real engine behind the command: the anchor input prints netto
	 * 3081.17 and exits 0, and the command needs no register at all.
	 *
	 * @spec openspec/specs/proforma-payslip/spec.md#REQ-PRO-003
	 *
	 * @return void
	 */
	public function testTheAnchorPrintsTheEngineNet(): void {
		$service = new ProformaPayslipService(new PayrollCalculator(), new EmployerPremiumSettings($this->createMock(IAppConfig::class)));
		$tester = new CommandTester(new ProformaPayslipCommand($service));

		self::assertSame(0, $tester->execute(['--gross' => '3800', '--table' => 'wit', '--period' => '2026-02']));
		self::assertMatchesRegularExpression('/^  netto\s*: 3081\.17$/m', $tester->getDisplay());
		self::assertStringContainsString('(niets opgeslagen)', $tester->getDisplay());

	}//end testTheAnchorPrintsTheEngineNet()

	/**
	 * The pro-forma breakdown prints every figure; a refused input prints the refusal and exits 1.
	 *
	 * @return void
	 */
	public function testProformaPayslip(): void {
		$breakdown = [
			'input' => ['period' => '2026-03', 'table' => 'groen', 'bijzonder' => 250.0],
			'grossPay' => 3610.4, 'loonheffing' => 716.83, 'arbeidskorting' => 0.0, 'volksverzekeringen' => 200.5, 'zvw' => 220.2,
			'werknemersverzekeringen' => 400.1, 'employerCharges' => 620.75, 'vakantiegeldReserved' => 288.83, 'nettoPay' => 2893.57, 'appliedTaxRate' => 19.855,
		];
		$service = $this->createMock(ProformaPayslipService::class);
		$service->expects(self::exactly(3))->method('simulate')->willReturnCallback(
			static function (array $params) use ($breakdown): array {
				self::assertSame(['gross', 'table', 'loonheffingskorting', 'dateOfBirth', 'period', 'parttime', 'bijzonder', 'aof', 'whk'], array_keys($params));
				self::assertTrue($params['loonheffingskorting']);
				if ($params['gross'] === 'veel') {
					throw new InvalidArgumentException('Bruto maandsalaris moet een getal zijn.');
				}

				return ($params['bijzonder'] === '0') ? array_replace_recursive($breakdown, ['input' => ['bijzonder' => 0.0]]) : $breakdown;
			}
		);

		$tester = new CommandTester(new ProformaPayslipCommand($service));
		self::assertSame(0, $tester->execute(['--gross' => '4200', '--table' => 'groen', '--period' => '2026-03', '--bijzonder' => '250', '--aof' => 'hoog', '--whk' => '2.1', '--parttime' => '0.8', '--date-of-birth' => '1958-01-01']));
		$lines = "Humaniq pro-forma loonstrook (niets opgeslagen)\n"
			."  periode                 : 2026-03\n"
			."  tabel                   : groen\n"
			."  bruto                   : 3610.40\n"
			."  loonheffing             : 716.83\n"
			."  arbeidskorting          : 0.00\n"
			."  volksverzekeringen      : 200.50\n"
			."  zvw                     : 220.20\n"
			."  werknemersverzekeringen : 400.10\n"
			."  werkgeverslasten        : 620.75\n"
			."  vakantiegeldreservering : 288.83\n"
			."  netto                   : 2893.57\n"
			."  toegepast tarief        : 19.86%\n";
		self::assertSame($lines."  let op: bijzondere beloning is een combinedLoon-schatting, geen wettelijk bijzonder tarief.\n", $tester->getDisplay());

		self::assertSame(0, $tester->execute(['--gross' => '4200', '--bijzonder' => '0']));
		self::assertSame($lines, $tester->getDisplay());

		self::assertSame(1, $tester->execute(['--gross' => 'veel']));
		self::assertSame("Bruto maandsalaris moet een getal zijn.\n", $tester->getDisplay());

	}//end testProformaPayslip()
}//end class
