<?php

/**
 * The pro-forma occ command over the real simulation service.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/proforma-payslip/spec.md#REQ-PRO-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use OCA\Humaniq\Command\ProformaPayslipCommand;
use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Service\EmployerPremiumSettings;
use OCA\Humaniq\Service\ProformaPayslipService;
use OCP\AppFramework\Services\IAppConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * ProformaPayslipCommand printing the engine anchor.
 *
 * @spec openspec/specs/proforma-payslip/spec.md#REQ-PRO-003
 */
class ProformaPayslipCommandAnchorTest extends TestCase {

	/**
	 * The anchor flags print the engine's netto and exit 0.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/proforma-payslip/spec.md#scenario-the-command-prints-the-anchor-breakdown
	 */
	public function testTheAnchorFlagsPrintTheEngineNetto(): void {
		$service = new ProformaPayslipService(new PayrollCalculator(), new EmployerPremiumSettings($this->createMock(IAppConfig::class)));
		$tester = new CommandTester(new ProformaPayslipCommand($service));

		$exit = $tester->execute(['--gross' => '3800', '--table' => 'wit', '--period' => '2026-02', '--aof' => 'laag', '--whk' => '1.52']);

		self::assertSame(0, $exit);
		$out = $tester->getDisplay();
		self::assertStringContainsString('niets opgeslagen', $out);
		self::assertMatchesRegularExpression('/netto\s+: 3081\.17/', $out);
		self::assertMatchesRegularExpression('/loonheffing\s+: 718\.83/', $out);
	}//end testTheAnchorFlagsPrintTheEngineNetto()

	/**
	 * A malformed gross exits 1 and prints the error.
	 *
	 * @return void
	 */
	public function testAMalformedGrossExitsOne(): void {
		$service = new ProformaPayslipService(new PayrollCalculator(), new EmployerPremiumSettings($this->createMock(IAppConfig::class)));
		$tester = new CommandTester(new ProformaPayslipCommand($service));

		self::assertSame(1, $tester->execute(['--gross' => 'n/a']));
		self::assertStringNotContainsString('netto', $tester->getDisplay());
	}//end testAMalformedGrossExitsOne()
}//end class
