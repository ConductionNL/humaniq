<?php

/**
 * Expression Tokenizer
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Splits an `expr` expression into tokens for {@see ExprEvaluator}: numbers,
 * references, identifiers and the fixed operator set. Any other character is
 * rejected, and that rejection is what keeps the grammar closed.
 *
 * @category Payroll
 * @package  OCA\Humaniq\Payroll\Dsl
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-008
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll\Dsl;

/**
 * Turns an `expr` expression into its token list.
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-008
 */
final class ExprTokenizer {

	/**
	 * Split an expression into tokens.
	 *
	 * @param string $expression The declared expression.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws DslException When an unexpected character appears.
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-008
	 */
	public function tokenize(string $expression): array {
		$tokens = [];
		$index = 0;
		$length = strlen($expression);

		while ($index < $length) {
			$token = $this->nextToken($expression, $index);
			if ($token !== null) {
				$tokens[] = $token;
			}
		}

		return $tokens;
	}//end tokenize()

	/**
	 * The token starting at the index, which it advances past; null for whitespace.
	 *
	 * @param string $expression The source.
	 * @param int    $index      The read position (advanced past the token).
	 *
	 * @return array{t: string, v: mixed}|null
	 *
	 * @throws DslException On an unexpected character.
	 */
	private function nextToken(string $expression, int &$index): array|null {
		$char = $expression[$index];
		if (trim($char) === '') {
			$index++;
			return null;
		}

		if (str_contains('+-*/(),', $char) === true) {
			$index++;
			return ['t' => 'op', 'v' => $char];
		}

		return $this->readValueToken($expression, $index);
	}//end nextToken()

	/**
	 * A ref, number or identifier token starting at the index, which it advances past.
	 *
	 * @param string $expression The source.
	 * @param int    $index      The read position (advanced past the token).
	 *
	 * @return array{t: string, v: mixed}
	 *
	 * @throws DslException On an unexpected character.
	 */
	private function readValueToken(string $expression, int &$index): array {
		$char = $expression[$index];
		if ($char === '@') {
			return ['t' => 'ref', 'v' => $this->readRef($expression, $index)];
		}

		if (ctype_digit($char) === true) {
			return ['t' => 'num', 'v' => $this->readNumber($expression, $index)];
		}

		if (ctype_alpha($char) === true) {
			return ['t' => 'ident', 'v' => $this->readIdent($expression, $index)];
		}

		throw new DslException('Pack: onverwacht teken "' . $char . '" in expressie "' . $expression . '".');
	}//end readValueToken()

	/**
	 * Read a reference token, including any `[...]` index groups and the
	 * `:cents` cast suffix.
	 *
	 * @param string $expression The expression.
	 * @param int    $index      The cursor, advanced past the token.
	 *
	 * @return string
	 *
	 * @throws DslException When a bracket group is unbalanced.
	 */
	private function readRef(string $expression, int &$index): string {
		$start = $index;
		$length = strlen($expression);
		$index++;

		while ($index < $length) {
			$next = $this->refPartEnd($expression, $index);
			if ($next === $index) {
				break;
			}

			$index = $next;
		}

		return substr($expression, $start, ($index - $start));
	}//end readRef()

	/**
	 * Where the reference part starting at the index ends: past a name
	 * character, a `[...]` group or the `:cents` suffix. The index itself
	 * when no reference part starts there.
	 *
	 * @param string $expression The expression.
	 * @param int    $index      The position to read from.
	 *
	 * @return int
	 *
	 * @throws DslException When a bracket group is unbalanced.
	 */
	private function refPartEnd(string $expression, int $index): int {
		$char = $expression[$index];
		if ($this->isNameChar($char) === true) {
			return ($index + 1);
		}

		if ($char === '[') {
			return $this->bracketEnd($expression, $index);
		}

		if (substr($expression, $index, 6) === ':cents') {
			return ($index + 6);
		}

		return $index;
	}//end refPartEnd()

	/**
	 * Whether a character may appear in a reference's dotted name.
	 *
	 * @param string $char The character.
	 *
	 * @return bool
	 */
	private function isNameChar(string $char): bool {
		return ctype_alnum($char) === true || $char === '_' || $char === '.';
	}//end isNameChar()

	/**
	 * The position just past the `]` that closes the group opened at the index.
	 *
	 * @param string $expression The expression.
	 * @param int    $index      The position of the `[`.
	 *
	 * @return int
	 *
	 * @throws DslException When the group is not closed.
	 */
	private function bracketEnd(string $expression, int $index): int {
		$close = strpos($expression, ']', $index);
		if ($close === false) {
			throw new DslException('Pack: ongebalanceerde "[" in een expressie-verwijzing.');
		}

		return ($close + 1);
	}//end bracketEnd()

	/**
	 * Read a numeric literal.
	 *
	 * @param string $expression The expression.
	 * @param int    $index      The cursor, advanced past the token.
	 *
	 * @return int|float
	 */
	private function readNumber(string $expression, int &$index): int|float {
		$start = $index;
		$length = strlen($expression);
		while ($index < $length && (ctype_digit($expression[$index]) === true || $expression[$index] === '.')) {
			$index++;
		}

		$raw = substr($expression, $start, ($index - $start));
		if (str_contains($raw, '.') === true) {
			return (float)$raw;
		}

		return (int)$raw;
	}//end readNumber()

	/**
	 * Read an identifier (a function name).
	 *
	 * @param string $expression The expression.
	 * @param int    $index      The cursor, advanced past the token.
	 *
	 * @return string
	 */
	private function readIdent(string $expression, int &$index): string {
		$start = $index;
		$length = strlen($expression);
		while ($index < $length && ctype_alpha($expression[$index]) === true) {
			$index++;
		}

		return substr($expression, $start, ($index - $start));
	}//end readIdent()
}//end class
