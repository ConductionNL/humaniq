<?php

/**
 * Pack declaration check tests
 *
 * The state PackValidator carries through one pack's declarations: the tables,
 * the ids declared so far per namespace and the label of the declaration under
 * check. A declaration may only point at what was declared before it.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll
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
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\Dsl\DslException;
use OCA\Humaniq\Payroll\JurisdictionPack;
use OCA\Humaniq\Payroll\PackDeclarationCheck;
use OCA\Humaniq\Payroll\PackValidator;
use OCA\Humaniq\Payroll\TaxTables;
use PHPUnit\Framework\TestCase;

/**
 * One pack's declarations being checked.
 */
class PackDeclarationCheckTest extends TestCase {

	/**
	 * A fresh check starts with nothing declared and no label.
	 *
	 * @return void
	 */
	public function testAFreshCheckHasNothingDeclared(): void {
		$check = new PackDeclarationCheck();

		self::assertSame([], $check->scope);
		self::assertSame('', $check->where);
	}

	/**
	 * The scope keeps each namespace's ids apart and in declaration order.
	 *
	 * @return void
	 */
	public function testTheScopeKeepsNamespacesApart(): void {
		$check = new PackDeclarationCheck();
		$check->scope = ['input' => ['gross'], 'binding' => [], 'step' => []];
		$check->scope['binding'][] = 'b1';
		$check->scope['step'][] = 's1';
		$check->scope['step'][] = 's2';

		self::assertSame(['gross'], $check->scope['input']);
		self::assertSame(['b1'], $check->scope['binding']);
		self::assertSame(['s1', 's2'], $check->scope['step']);
	}

	/**
	 * A step may use a binding and an earlier step declared before it.
	 *
	 * @return void
	 */
	public function testADeclarationMayUseWhatCameBeforeIt(): void {
		$pack = $this->pack(
			bindings: [['id' => 'b1', 'using' => ['op' => 'expr', 'expression' => '@input.gross * 1']]],
			steps: [
				['id' => 's1', 'op' => 'expr', 'incidence' => 'reduces-net', 'expression' => '@binding.b1 * 10 / 100', 'round' => ['mode' => 'nearest', 'unit' => 'cent']],
				['id' => 's2', 'op' => 'expr', 'incidence' => 'reduces-net', 'expression' => '@step.s1 * 1', 'round' => ['mode' => 'nearest', 'unit' => 'cent']],
			],
			net: 80000,
		);

		(new PackValidator())->validate($pack, TaxTables::load('nl-2026'));
		self::assertSame(2, count($pack->steps()));
	}

	/**
	 * A step may not use a step that comes after it, and the refusal names the step under check.
	 *
	 * @return void
	 */
	public function testADeclarationMayNotUseWhatComesAfterIt(): void {
		$pack = $this->pack(
			bindings: [],
			steps: [
				['id' => 's1', 'op' => 'expr', 'incidence' => 'reduces-net', 'expression' => '@step.s2 * 1', 'round' => ['mode' => 'nearest', 'unit' => 'cent']],
				['id' => 's2', 'op' => 'expr', 'incidence' => 'reduces-net', 'expression' => '@input.gross * 1', 'round' => ['mode' => 'nearest', 'unit' => 'cent']],
			],
		);

		$this->expectException(DslException::class);
		$this->expectExceptionMessage('Pack: stap "s1" verwijst naar "@step.s2", die niet eerder is gedeclareerd.');
		(new PackValidator())->validate($pack, TaxTables::load('nl-2026'));
	}

	/**
	 * A pack with the given bindings and steps.
	 *
	 * @param array<int, array<string, mixed>> $bindings The bindings.
	 * @param array<int, array<string, mixed>> $steps    The steps.
	 * @param int                              $net      The net the self-test vector expects, in cents.
	 *
	 * @return JurisdictionPack
	 */
	private function pack(array $bindings, array $steps, int $net = 90000): JurisdictionPack {
		return new JurisdictionPack(
			[
				'id' => 'zz-2026',
				'jurisdiction' => 'ZZ',
				'taxYear' => 2026,
				'packVersion' => '1.0.0',
				'dslVersion' => '1.0',
				'tables' => 'nl-2026',
				'currency' => 'EUR',
				'grossRef' => '@input.gross',
				'inputs' => ['gross' => ['type' => 'cents', 'required' => true]],
				'bindings' => $bindings,
				'steps' => $steps,
				'selfTest' => ['vectors' => [['period' => '2026-02', 'input' => ['gross' => 100000], 'expected' => ['@net' => $net]]]],
			],
			JurisdictionPack::ORIGIN_UPLOADED
		);
	}
}
