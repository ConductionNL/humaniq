<?php

/**
 * Test-only stub of OpenRegister's LifecycleStatesQueryInterface.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A method-for-method copy of openregister lib/Kernel/Contracts/Core/LifecycleStatesQueryInterface.php
 * (ConductionNL/openregister#16508). HistoricImportScope checks it with
 * interface_exists(), so without the name no test could reach the branch where
 * OpenRegister answers. Loaded ONLY from tests/bootstrap.php, behind an
 * interface_exists() check, so the real contract always wins on a live instance.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

if (interface_exists('OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesQueryInterface') === false) {
	/**
	 * Read-only: whether a create now keeps the lifecycle state it carries.
	 */
	interface LifecycleStatesQueryInterface {

		/**
		 * Whether a create now keeps the lifecycle state it carries.
		 *
		 * @return bool
		 */
		public function isKeepingStates(): bool;
	}
}
