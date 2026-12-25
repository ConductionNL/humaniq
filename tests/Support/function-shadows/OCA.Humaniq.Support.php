<?php

/**
 * Pass-through shadows for OCA\Humaniq\Support (see FunctionShadow).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Support;

use OCA\Humaniq\Tests\Support\FunctionShadow;

if (function_exists('OCA\\Humaniq\\Support\\class_exists') === false) {
	function class_exists(mixed ...$args): mixed {
		return FunctionShadow::call('class_exists', $args);
	}
}

if (function_exists('OCA\\Humaniq\\Support\\interface_exists') === false) {
	function interface_exists(mixed ...$args): mixed {
		return FunctionShadow::call('interface_exists', $args);
	}
}
