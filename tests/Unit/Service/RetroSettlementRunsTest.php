<?php

/**
 * Unit tests for RetroSettlementRuns.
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
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RetroSettlementRuns;
use OCA\Humaniq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The settlement period and run come from the PayrollRun rows (design.md D4).
 *
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-003
 */
class RetroSettlementRunsTest extends TestCase {

	/**
	 * Build the lookup over a fake ObjectService that serves the given runs.
	 *
	 * @param array<int, array<string, mixed>> $runs The PayrollRun rows.
	 *
	 * @return RetroSettlementRuns
	 */
	private function runs(array $runs): RetroSettlementRuns {
		$fake = new class($runs) {
			/**
			 * @param array<int, array<string, mixed>> $runs The rows.
			 */
			public function __construct(private readonly array $runs) {
			}

			/**
			 * @param string $register The register.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}

			/**
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				return $this;
			}

			/**
			 * @param array<string, mixed> $options The options.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $options = []): array {
				return $this->runs;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($fake);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		return new RetroSettlementRuns($container, $settings, $this->createMock(LoggerInterface::class));
	}//end runs()

	/**
	 * A given period wins; otherwise the latest draft run's period is used.
	 *
	 * @return void
	 */
	public function testSettlementPeriodPrefersTheGivenThenTheLatestDraft(): void {
		$runs = $this->runs(
			[
				['id' => 'r1', 'status' => 'draft', 'period' => '2026-03'],
				['id' => 'r2', 'status' => 'draft', 'period' => '2026-05'],
				['id' => 'r3', 'status' => 'approved', 'period' => '2026-07'],
			]
		);

		$this->assertSame('2026-02', $runs->settlementPeriod(' 2026-02 '));
		$this->assertSame('2026-05', $runs->settlementPeriod(null));
		$this->assertNull($this->runs([['id' => 'r3', 'status' => 'approved', 'period' => '2026-07']])->settlementPeriod(''));
	}//end testSettlementPeriodPrefersTheGivenThenTheLatestDraft()

	/**
	 * The run for a period and administration is found by both; no match is null.
	 *
	 * @return void
	 */
	public function testRunIdForPeriodMatchesPeriodAndAdministration(): void {
		$runs = $this->runs(
			[
				['id' => 'r1', 'period' => '2026-05', 'administrationId' => 'a1'],
				['id' => 'r2', 'period' => '2026-05', 'administrationId' => 'a2'],
			]
		);

		$this->assertSame('r2', $runs->runIdForPeriod('2026-05', 'a2'));
		$this->assertNull($runs->runIdForPeriod('2026-06', 'a2'));
	}//end testRunIdForPeriodMatchesPeriodAndAdministration()

}//end class
