<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\PackRepository;
use OCA\Humaniq\Payroll\TaxTables;
use OCA\Humaniq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

/**
 * A shipped payroll file that cannot be read or parsed fails loudly with its
 * path, never as an empty table or pack.
 */
#[CoversClass(\OCA\Humaniq\Payroll\TaxTables::class)]
#[CoversClass(\OCA\Humaniq\Payroll\PackRepository::class)]
class PayrollFileReadFailureTest extends TestCase {

	protected function tearDown(): void {
		FunctionShadow::reset();
		TaxTables::resetAvailableIdsCache();
		parent::tearDown();
	}//end tearDown()

	private function bundledTableId(): string {
		$ids = TaxTables::availableIds();
		self::assertNotSame([], $ids, 'the app ships tax tables');
		return (string)$ids[0];
	}//end bundledTableId()

	public function testAnUnreadableTaxTableFails(): void {
		$id = $this->bundledTableId();
		FunctionShadow::override('file_get_contents', static fn (array $args, callable $real): string|false => str_ends_with((string)$args[0], '/' . $id . '.json') ? false : $real(...$args));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('TaxTables: kon tabelbestand niet lezen');
		TaxTables::load($id);
	}//end testAnUnreadableTaxTableFails()

	public function testATaxTableThatIsNotJsonFails(): void {
		$id = $this->bundledTableId();
		FunctionShadow::override('file_get_contents', static fn (array $args, callable $real): string|false => str_ends_with((string)$args[0], '/' . $id . '.json') ? '{not json' : $real(...$args));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('TaxTables: kon tabelbestand niet parsen');
		TaxTables::load($id);
	}//end testATaxTableThatIsNotJsonFails()

	public function testAnUnreadablePackFails(): void {
		FunctionShadow::override('file_get_contents', static fn (array $args, callable $real): string|false => false);

		$this->expectException(\OCA\Humaniq\Payroll\Dsl\DslException::class);
		$this->expectExceptionMessage('Pack: kon het meegeleverde pack niet lezen: /nowhere/pack.json.');
		(new ReflectionMethod(PackRepository::class, 'read'))->invoke(new PackRepository(), '/nowhere/pack.json');
	}//end testAnUnreadablePackFails()
}//end class
