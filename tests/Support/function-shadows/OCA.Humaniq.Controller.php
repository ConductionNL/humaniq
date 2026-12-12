<?php

/**
 * Pass-through shadows for OCA\Humaniq\Controller (see FunctionShadow).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use OCA\Humaniq\Tests\Support\FunctionShadow;

if (function_exists('OCA\\Humaniq\\Controller\\is_readable') === false) {
	function is_readable(mixed ...$args): mixed {
		return FunctionShadow::call('is_readable', $args);
	}
}

if (function_exists('OCA\\Humaniq\\Controller\\file_get_contents') === false) {
	function file_get_contents(mixed ...$args): mixed {
		return FunctionShadow::call('file_get_contents', $args);
	}
}
