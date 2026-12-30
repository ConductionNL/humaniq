<?php

/**
 * ExprTokenizer unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll\Dsl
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
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-008
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll\Dsl;

use OCA\Humaniq\Payroll\Dsl\DslException;
use OCA\Humaniq\Payroll\Dsl\ExprTokenizer;
use PHPUnit\Framework\TestCase;

/**
 * A pack expression is split into operator, number, reference and name tokens.
 */
class ExprTokenizerTest extends TestCase {

	/**
	 * The subject.
	 *
	 * @var ExprTokenizer
	 */
	private ExprTokenizer $tokenizer;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tokenizer = new ExprTokenizer();
	}//end setUp()

	/**
	 * An empty or blank expression has no tokens.
	 *
	 * @return void
	 */
	public function testBlankExpressionHasNoTokens(): void {
		$this->assertSame([], $this->tokenizer->tokenize(''));
		$this->assertSame([], $this->tokenizer->tokenize(" \t\n "));
	}//end testBlankExpressionHasNoTokens()

	/**
	 * Operators, integers, decimals and names become tokens; whitespace is skipped.
	 *
	 * @return void
	 */
	public function testOperatorsNumbersAndNames(): void {
		$this->assertSame(
			[
				['t' => 'ident', 'v' => 'max'],
				['t' => 'op', 'v' => '('],
				['t' => 'num', 'v' => 0],
				['t' => 'op', 'v' => ','],
				['t' => 'num', 'v' => 12],
				['t' => 'op', 'v' => '-'],
				['t' => 'num', 'v' => 3.5],
				['t' => 'op', 'v' => '*'],
				['t' => 'num', 'v' => 2],
				['t' => 'op', 'v' => '/'],
				['t' => 'num', 'v' => 4],
				['t' => 'op', 'v' => '+'],
				['t' => 'num', 'v' => 1],
				['t' => 'op', 'v' => ')'],
			],
			$this->tokenizer->tokenize('max( 0 , 12-3.5 * 2/4+1 )')
		);
	}//end testOperatorsNumbersAndNames()

	/**
	 * A number with a point is a float; without one it is an int.
	 *
	 * @return void
	 */
	public function testNumberTypes(): void {
		$this->assertSame(7, $this->tokenizer->tokenize('7')[0]['v']);
		$this->assertSame(0.25, $this->tokenizer->tokenize('0.25')[0]['v']);
		$this->assertSame(10.0, $this->tokenizer->tokenize('10.')[0]['v']);
	}//end testNumberTypes()

	/**
	 * A reference keeps its dotted path, brackets and the cents suffix.
	 *
	 * @return void
	 */
	public function testReferenceKeepsPathBracketsAndCents(): void {
		$this->assertSame(
			[
				['t' => 'ref', 'v' => '@inputs.gross_salary'],
				['t' => 'op', 'v' => '+'],
				['t' => 'ref', 'v' => '@steps.tax[box 1].amount:cents'],
			],
			$this->tokenizer->tokenize('@inputs.gross_salary+@steps.tax[box 1].amount:cents')
		);
	}//end testReferenceKeepsPathBracketsAndCents()

	/**
	 * A reference ends at the first character that is not part of a path.
	 *
	 * @return void
	 */
	public function testReferenceEndsAtOtherCharacters(): void {
		$this->assertSame(
			[
				['t' => 'ref', 'v' => '@a'],
				['t' => 'op', 'v' => '*'],
				['t' => 'ref', 'v' => '@b'],
			],
			$this->tokenizer->tokenize('@a*@b')
		);
		// A colon that does not start ":cents" is not part of the reference.
		$this->expectException(DslException::class);
		$this->tokenizer->tokenize('@a:euros');
	}//end testReferenceEndsAtOtherCharacters()

	/**
	 * A name stops at the first non-letter.
	 *
	 * @return void
	 */
	public function testNameStopsAtNonLetter(): void {
		$this->assertSame(
			[
				['t' => 'ident', 'v' => 'min'],
				['t' => 'num', 'v' => 2],
			],
			$this->tokenizer->tokenize('min2')
		);
	}//end testNameStopsAtNonLetter()

	/**
	 * An unexpected character is refused, naming it and the expression.
	 *
	 * @return void
	 */
	public function testUnexpectedCharacterIsRefused(): void {
		$this->expectException(DslException::class);
		$this->expectExceptionMessage('onverwacht teken "%" in expressie "10 % 3"');
		$this->tokenizer->tokenize('10 % 3');
	}//end testUnexpectedCharacterIsRefused()

	/**
	 * An unclosed bracket in a reference is refused.
	 *
	 * @return void
	 */
	public function testUnclosedBracketIsRefused(): void {
		$this->expectException(DslException::class);
		$this->expectExceptionMessage('ongebalanceerde "["');
		$this->tokenizer->tokenize('@steps.tax[box');
	}//end testUnclosedBracketIsRefused()
}//end class
