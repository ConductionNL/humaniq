<?php

/**
 * Pass-through shadows for OCA\Humaniq\Service (see FunctionShadow).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Tests\Support\FunctionShadow;

if (function_exists('OCA\\Humaniq\\Service\\file_get_contents') === false) {
	function file_get_contents(mixed ...$args): mixed {
		return FunctionShadow::call('file_get_contents', $args);
	}
}

if (function_exists('OCA\\Humaniq\\Service\\class_exists') === false) {
	function class_exists(mixed ...$args): mixed {
		return FunctionShadow::call('class_exists', $args);
	}
}

if (function_exists('OCA\\Humaniq\\Service\\glob') === false) {
	function glob(mixed ...$args): mixed {
		return FunctionShadow::call('glob', $args);
	}
}

if (function_exists('OCA\\Humaniq\\Service\\file_exists') === false) {
	function file_exists(mixed ...$args): mixed {
		return FunctionShadow::call('file_exists', $args);
	}
}

if (function_exists('OCA\\Humaniq\\Service\\is_dir') === false) {
	function is_dir(mixed ...$args): mixed {
		return FunctionShadow::call('is_dir', $args);
	}
}
