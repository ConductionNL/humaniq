<?php

/**
 * The occ year-transition preflight reports the same answer as the page.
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
 *
 * @spec openspec/specs/payroll-pack-and-table-updates/spec.md#REQ-PKU-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use OCA\Humaniq\Command\PayrollYearTransitionCommand;
use OCA\Humaniq\Kernel\Contracts\YearTransitionServiceInterface;
use OCA\Humaniq\Payroll\PackRepository;
use OCA\Humaniq\Payroll\PackValidator;
use OCA\Humaniq\Service\YearTransitionService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * PayrollYearTransitionCommand over YearTransitionService.
 */
class PayrollYearTransitionCommandTest extends TestCase {

	/**
	 * The bundled year: pack, tables, both bundled, self-test passed, exit 0.
	 *
	 * @return void
	 */
	public function testTheBundledYearIsReportedWithItsOrigins(): void {
		$tester = $this->tester();

		self::assertSame(0, $tester->execute(['--year' => '2026']));
		$out = $tester->getDisplay();
		self::assertMatchesRegularExpression('/pack\s+: nl-2026@\S+ \(bundled\)/', $out);
		self::assertMatchesRegularExpression('/tables\s+: nl-2026 \(bundled\)/', $out);
		self::assertStringContainsString('passed', $out);
	}//end testTheBundledYearIsReportedWithItsOrigins()

	/**
	 * A year with nothing to pay it with: exit 1, said plainly.
	 *
	 * @return void
	 */
	public function testAYearWithoutAPackFails(): void {
		$tester = $this->tester();

		self::assertSame(1, $tester->execute(['--year' => '2028']));
		self::assertStringContainsString('No pack resolves for NL 2028', $tester->getDisplay());
	}//end testAYearWithoutAPackFails()

	/**
	 * The command over the real bundled-only resolver.
	 *
	 * @return CommandTester
	 */
	private function tester(): CommandTester {
		return new CommandTester(new PayrollYearTransitionCommand(new YearTransitionService(new PackRepository(), new PackValidator())));
	}//end tester()

	/**
	 * A missing or malformed year is refused before anything resolves.
	 *
	 * @return void
	 */
	public function testAMalformedYearIsRefused(): void {
		$service = $this->createMock(YearTransitionServiceInterface::class);
		$service->expects(self::never())->method('resolution');
		$tester = new CommandTester(new PayrollYearTransitionCommand($service));

		self::assertSame(1, $tester->execute(['--year' => '26']));
		self::assertStringContainsString('--year is verplicht (JJJJ).', $tester->getDisplay());
	}//end testAMalformedYearIsRefused()

	/**
	 * Every unconfirmed leaf is listed, and a failing self-test exits 1.
	 *
	 * @return void
	 */
	public function testUnconfirmedLeavesAreListedAndAFailedSelfTestFails(): void {
		$service = $this->createMock(YearTransitionServiceInterface::class);
		$service->expects(self::once())->method('resolution')->with('BE', 2027)->willReturn(
			[
				'resolves' => true,
				'engineVersion' => 'be-2027@1',
				'packOrigin' => 'uploaded',
				'tablesId' => 'be-2027',
				'tablesOrigin' => 'uploaded',
				'selfTest' => ['passed' => false, 'message' => 'vector 3 off by 1 cent'],
				'provenance' => ['zvw.inhouding', 'awf.laag'],
			]
		);
		$tester = new CommandTester(new PayrollYearTransitionCommand($service));

		self::assertSame(1, $tester->execute(['--year' => '2027', '--jurisdiction' => 'BE']));
		$out = $tester->getDisplay();
		self::assertStringContainsString('FAILED: vector 3 off by 1 cent', $out);
		self::assertMatchesRegularExpression('/unconfirmed\s+: zvw\.inhouding\n.*unconfirmed\s+: awf\.laag/', $out);
	}//end testUnconfirmedLeavesAreListedAndAFailedSelfTestFails()

}//end class
