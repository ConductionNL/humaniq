<?php

/**
 * Per-test overrides for PHP functions that lib/ calls unqualified.
 *
 * A lib class in namespace X that calls `file_get_contents()` resolves it to
 * `X\file_get_contents` first. tests/Support/function-shadows/ defines such a
 * function for the namespaces whose failure arms a test needs to reach; it
 * passes every call through to the real function unless a test registered an
 * override with {@see FunctionShadow::override()}. Tests reset the overrides
 * in tearDown. Ported from OpenRegister's tests/Support/FunctionShadow.php.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Support;

/**
 * Registry of function overrides used by the namespaced shadows.
 */
final class FunctionShadow {

	/**
	 * Overrides by function name: fn(array $args, callable $real): mixed.
	 *
	 * @var array<string, callable>
	 */
	private static array $overrides = [];

	/**
	 * Route calls of one function through an override until reset().
	 *
	 * @param string   $name     The global function name.
	 * @param callable $override fn(array $args, callable $real): mixed.
	 *
	 * @return void
	 */
	public static function override(string $name, callable $override): void {
		self::$overrides[$name] = $override;
	}//end override()

	/**
	 * Drop every override.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$overrides = [];
	}//end reset()

	/**
	 * Run the override for a function, or the real function.
	 *
	 * @param string       $name The global function name.
	 * @param array<mixed> $args The call's arguments.
	 *
	 * @return mixed
	 */
	public static function call(string $name, array $args): mixed {
		$real = static fn (mixed ...$realArgs): mixed => ('\\' . $name)(...$realArgs);
		if (isset(self::$overrides[$name]) === true) {
			return (self::$overrides[$name])($args, $real);
		}

		return $real(...$args);
	}//end call()

	/**
	 * Define the namespaced shadows; the bootstrap calls this once.
	 *
	 * @return void
	 */
	public static function loadShadows(): void {
		foreach ((glob(__DIR__ . '/function-shadows/*.php') ?: []) as $file) {
			require_once $file;
		}
	}//end loadShadows()
}//end class
