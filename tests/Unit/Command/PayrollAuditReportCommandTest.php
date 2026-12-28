<?php

/**
 * Tests for PayrollAuditReportCommand.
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
 * @spec openspec/changes/payroll-audit-report/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use OCA\Humaniq\Command\PayrollAuditReportCommand;
use OCA\Humaniq\Service\DocudeskTemplates;
use OCA\Humaniq\Service\PayrollAuditReportService;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The command prints the request's status and exits non-zero only when it failed.
 */
class PayrollAuditReportCommandTest extends TestCase {

	/**
	 * A command over a container with these services.
	 *
	 * @param array<string, mixed> $services The services.
	 *
	 * @return CommandTester
	 */
	private function tester(array $services): CommandTester {
		$container = new FakeContainer($services);
		$service = new PayrollAuditReportService(container: $container, docudesk: new DocudeskTemplates($container, $this->createMock(SettingsService::class)));

		return new CommandTester(new PayrollAuditReportCommand($service));
	}//end tester()

	/**
	 * Without docudesk the command says the report was skipped and exits 0.
	 *
	 * @return void
	 */
	public function testWithoutDocudeskItSaysSkippedAndSucceeds(): void {
		$tester = $this->tester([]);

		self::assertSame(0, $tester->execute(['runId' => 'run-1']));
		self::assertStringContainsString('status: skipped-no-docudesk', $tester->getDisplay());
	}//end testWithoutDocudeskItSaysSkippedAndSucceeds()

	/**
	 * A run that cannot be found fails the command with the reason.
	 *
	 * @return void
	 */
	public function testAMissingRunFailsWithTheReason(): void {
		$tester = $this->tester([
			'OCA\OpenRegister\Service\ObjectService' => new FakeObjectStore(),
			'OCA\Filinq\Service\DocumentService' => new \stdClass(),
			'OCA\Filinq\Service\TemplateService' => new \stdClass(),
		]);

		self::assertSame(1, $tester->execute(['runId' => 'run-missing']));
		self::assertStringContainsString('status: failed', $tester->getDisplay());
		self::assertStringContainsString('run-missing was not found', $tester->getDisplay());
	}//end testAMissingRunFailsWithTheReason()
}//end class
