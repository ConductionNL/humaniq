<?php

/**
 * Unit tests for RuleAuditConfiguration: the register and premium settings the rule audit reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RuleAuditConfiguration;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Reads of the audit's register slug and employer premium settings.
 */
class RuleAuditConfigurationTest extends TestCase {

	/**
	 * A configuration over an app config holding the given values.
	 *
	 * @param array<string,string> $values The app config values by key.
	 * @param LoggerInterface|null $logger The logger, or a stub.
	 *
	 * @return RuleAuditConfiguration
	 */
	private function configuration(array $values, ?LoggerInterface $logger=null): RuleAuditConfiguration {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($values[$key] ?? $default)
		);
		$container = $this->createStub(ContainerInterface::class);
		$container->method('has')->willReturn(false);

		return new RuleAuditConfiguration($container, $appConfig, ($logger ?? $this->createStub(LoggerInterface::class)));
	}//end configuration()

	/**
	 * A configured register slug is the register the audit reads.
	 *
	 * @return void
	 */
	public function testConfiguredRegisterIsUsed(): void {
		$this->assertSame('hr-acme', $this->configuration(values: ['register' => 'hr-acme'])->requiredRegister());
	}//end testConfiguredRegisterIsUsed()

	/**
	 * Without a register the audit refuses, and says so in the log.
	 *
	 * @return void
	 */
	public function testMissingRegisterRefusesTheAudit(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('humaniq-register is niet gevonden'));

		$this->expectException(RuntimeException::class);
		$this->configuration(values: [], logger: $logger)->requiredRegister();
	}//end testMissingRegisterRefusesTheAudit()

	/**
	 * The Aof tariff is `hoog` only when configured so, whatever its case and spacing.
	 *
	 * @return void
	 */
	public function testAofTariffIsHoogOnlyWhenSetSo(): void {
		$this->assertSame('hoog', $this->configuration(values: ['payroll_aof_tariff' => ' HOOG '])->aofTariff());
		$this->assertSame('laag', $this->configuration(values: ['payroll_aof_tariff' => 'midden'])->aofTariff());
		$this->assertSame('laag', $this->configuration(values: [])->aofTariff());
	}//end testAofTariffIsHoogOnlyWhenSetSo()

	/**
	 * The whk override is a non-negative number, else null.
	 *
	 * @return void
	 */
	public function testWhkPercentageAcceptsOnlyNonNegativeNumbers(): void {
		$this->assertSame(1.52, $this->configuration(values: ['payroll_whk_percentage' => ' 1.52 '])->whkPercentage());
		$this->assertSame(0.0, $this->configuration(values: ['payroll_whk_percentage' => '0'])->whkPercentage());
		$this->assertNull($this->configuration(values: ['payroll_whk_percentage' => '-1'])->whkPercentage());
		$this->assertNull($this->configuration(values: ['payroll_whk_percentage' => 'abc'])->whkPercentage());
		$this->assertNull($this->configuration(values: [])->whkPercentage());
	}//end testWhkPercentageAcceptsOnlyNonNegativeNumbers()
}//end class
