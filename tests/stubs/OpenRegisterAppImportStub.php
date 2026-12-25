<?php

/**
 * OpenRegister app import value object stub, test-only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OpenRegisterAppImport hands a register definition to openregister's
 * importApp(AppImport) (openregister#16550). In the standalone PHPUnit suite
 * openregister is absent, so this declares the constructor shape the helper
 * builds. Loaded ONLY from tests/bootstrap.php, behind a class_exists() check,
 * and by psalm as a stub. Never in composer.json's autoload map.
 *
 * @category Test
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * Stand-in for openregister's import value object.
 */
final class AppImport {

	/**
	 * Constructor.
	 *
	 * @param string               $appId   The importing app.
	 * @param array<string, mixed> $data    The configuration data.
	 * @param string               $version The configuration version.
	 * @param bool                 $force   Whether to import regardless of version.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly array $data,
		public readonly string $version,
		public readonly bool $force,
	) {
	}//end __construct()
}//end class
