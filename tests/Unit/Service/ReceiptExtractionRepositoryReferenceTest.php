<?php

/**
 * Unit tests for ReceiptExtractionRepository::receiptReference().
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
 * @spec openspec/changes/archive/2026-11-24-self-service-mobile/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ReceiptExtractionRepository;
use OCA\Humaniq\Service\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for ReceiptExtractionRepository::receiptReference().
 *
 * @spec openspec/changes/archive/2026-11-24-self-service-mobile/tasks.md#task-2.2
 */
class ReceiptExtractionRepositoryReferenceTest extends TestCase {

	/**
	 * Every shape `receiptFile` can hold reads to one reference.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function values(): array {
		return [
			'null'                   => [null, ''],
			'empty string'           => ['  ', ''],
			'int id'                 => [4711, '4711'],
			'zero id'                => [0, ''],
			'digit string'           => [' 4711 ', '4711'],
			'path from before'       => ['/Receipts/taxi.pdf', '/Receipts/taxi.pdf'],
			'rendered file object'   => [['id' => 812, 'path' => '/x/receipt.jpg'], '812'],
			'string id in object'    => [['id' => '812'], '812'],
			'object with path only'  => [['path' => ' /x/receipt.jpg '], '/x/receipt.jpg'],
			'object without either'  => [['name' => 'receipt.jpg'], ''],
			'a list is not a file'   => [[812], ''],
			'a bool is not a file'   => [true, ''],
		];
	}//end values()

	/**
	 * Each value reads to its reference.
	 *
	 * @param mixed  $value    The receiptFile value.
	 * @param string $expected The reference.
	 *
	 * @return void
	 */
	#[DataProvider('values')]
	public function testReadsTheReference(mixed $value, string $expected): void {
		$repository = new ReceiptExtractionRepository(
			$this->createMock(ContainerInterface::class),
			$this->createMock(SettingsService::class),
			$this->createMock(LoggerInterface::class)
		);
		$this->assertSame($expected, $repository->receiptReference($value));
	}//end testReadsTheReference()
	/**
	 * Without OpenRegister every lookup degrades to nothing, with a warning naming the schema.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterDegradesToNothing(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(false);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$logger = $this->createMock(LoggerInterface::class);
		$warnings = [];
		$logger->expects($this->exactly(3))
			->method('warning')
			->willReturnCallback(
				static function (string $message) use (&$warnings): void {
					$warnings[] = $message;
				}
			);
		$repository = new ReceiptExtractionRepository($container, $settings, $logger);

		$this->assertNull($repository->findExpense('exp-1'));
		$this->assertNull($repository->activeExtractionFor('exp-1'));
		$this->assertSame([], $repository->eligibleBacklogExpenses());
		$this->assertCount(3, $warnings);
		$this->assertStringStartsWith('ReceiptExtractionRepository: kon ', $warnings[0]);
		$this->assertStringEndsWith('niet laden: humaniq requires the OpenRegister app, which is not installed on this instance.', $warnings[0]);
	}//end testAnUnreadableRegisterDegradesToNothing()
}//end class
