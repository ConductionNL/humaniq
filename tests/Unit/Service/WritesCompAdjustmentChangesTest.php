<?php

/**
 * The contract writes and effective mark of an effectuated compensation adjustment.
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
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CompContractChange;
use OCA\Humaniq\Service\WritesCompAdjustmentChanges;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A contract change is built only when the adjustment touches the contract, the
 * writes name the right schema and uuid, and a failed save is logged and returned.
 *
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
 */
class WritesCompAdjustmentChangesTest extends TestCase {

	/**
	 * A host class with a recording save() and a fixed contract lookup.
	 *
	 * @param LoggerInterface           $logger   The logger.
	 * @param string|null               $saveError What save() returns.
	 * @param array<string, mixed>|null $contract What findById() returns.
	 *
	 * @return object
	 */
	private function host(LoggerInterface $logger, ?string $saveError=null, ?array $contract=null): object {
		return new class($logger, $saveError, $contract) {

			use WritesCompAdjustmentChanges;

			/** @var array<int, array{object: array<string, mixed>, where: array<string, string>}> */
			public array $saves = [];

			public CompContractChange $contractChange;

			public function __construct(private readonly LoggerInterface $logger, private readonly ?string $saveError, private readonly ?array $contract) {
				$this->contractChange = new CompContractChange();
			}

			private function save(array $object, array $where): ?string {
				$this->saves[] = ['object' => $object, 'where' => $where];
				return $this->saveError;
			}

			private function findById(string $schema, string $id): ?array {
				return $this->contract;
			}

			private static function adjustmentId(array $adjustment): string {
				return (string)($adjustment['id'] ?? '');
			}

			public function doWriteContract(?array $change): ?string {
				return $this->writeContractChange(contractChange: $change);
			}

			public function doMarkEffective(array $adjustment): ?string {
				return $this->markEffective(adjustment: $adjustment);
			}

			public function doContractChange(array $adjustment): array|false|null {
				return $this->contractChange(adjustment: $adjustment);
			}
		};
	}//end host()

	public function testNoContractChangeWritesNothing(): void {
		$host = $this->host($this->createMock(LoggerInterface::class));

		$this->assertNull($host->doWriteContract(null));
		$this->assertSame([], $host->saves);
	}

	public function testContractChangeIsSavedAsTheEmploymentContract(): void {
		$host  = $this->host($this->createMock(LoggerInterface::class));
		$error = $host->doWriteContract(['contractId' => 'c-1', 'contract' => ['hourlyWage' => 21.5]]);

		$this->assertNull($error);
		$this->assertSame(['schema' => 'EmploymentContract', 'uuid' => 'c-1'], $host->saves[0]['where']);
		$this->assertSame(['hourlyWage' => 21.5], $host->saves[0]['object']);
	}

	public function testAFailedContractSaveIsLoggedAndReturned(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('c-1'));
		$host = $this->host($logger, 'no access');

		$this->assertSame('no access', $host->doWriteContract(['contractId' => 'c-1', 'contract' => []]));
	}

	public function testMarkEffectiveStampsStatusAndAppliedAtAndDropsSelf(): void {
		$host  = $this->host($this->createMock(LoggerInterface::class));
		$error = $host->doMarkEffective(['id' => 'a-9', 'status' => 'approved', '@self' => ['id' => 'a-9']]);

		$saved = $host->saves[0];
		$this->assertNull($error);
		$this->assertSame(['schema' => 'CompAdjustment', 'uuid' => 'a-9'], $saved['where']);
		$this->assertSame('effective', $saved['object']['status']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $saved['object']['appliedAt']);
		$this->assertArrayNotHasKey('@self', $saved['object']);
	}

	public function testAFailedEffectiveMarkIsLoggedAndReturned(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('a-9'));
		$host = $this->host($logger, 'locked');

		$this->assertSame('locked', $host->doMarkEffective(['id' => 'a-9']));
	}

	public function testAnAdjustmentThatLeavesTheContractAloneHasNoContractChange(): void {
		$host = $this->host($this->createMock(LoggerInterface::class), null, ['id' => 'c-1']);

		$this->assertNull($host->doContractChange(['id' => 'a-1']));
	}

	public function testAnUnreadableContractGivesFalse(): void {
		$host = $this->host($this->createMock(LoggerInterface::class), null, null);

		$this->assertFalse($host->doContractChange(['id' => 'a-1', 'contractId' => 'c-1', 'toStep' => 3]));
	}

	public function testAStepAdjustmentCarriesTheChangedContract(): void {
		$host   = $this->host($this->createMock(LoggerInterface::class), null, ['id' => 'c-1', 'stepDate' => '2026-03-01']);
		$change = $host->doContractChange(['id' => 'a-1', 'contractId' => ' c-1 ', 'toStep' => 4, 'proposedHourlyWage' => 23.456]);

		$this->assertSame('c-1', $change['contractId']);
		$this->assertSame(4, $change['salaryStep']);
		$this->assertSame(23.46, $change['hourlyWage']);
		$this->assertSame(4, $change['contract']['salaryStep']);
		$this->assertSame('2027-03-01', $change['contract']['stepDate']);
	}
}
