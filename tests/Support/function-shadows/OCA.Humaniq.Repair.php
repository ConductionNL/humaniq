<?php

/**
 * Pass-through shadows for OCA\Humaniq\Repair (see FunctionShadow).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Repair;

use OCA\Humaniq\Tests\Support\FunctionShadow;

if (function_exists('OCA\\Humaniq\\Repair\\class_exists') === false) {
	function class_exists(mixed ...$args): mixed {
		return FunctionShadow::call('class_exists', $args);
	}
}
