<?php

/**
 * Humaniq Historic Import Scope
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Asks OpenRegister whether a create now keeps the lifecycle state it carries
 * (an administrator's historic import, or a migration such as integriq's
 * Jira/Tempo sync). OpenRegister answers through its LifecycleStatesQueryInterface;
 * an OpenRegister that predates that contract answers nothing, which reads as
 * "not a historic import" (ADR-083: establish availability before reaching).
 *
 * @category Support
 * @package  OCA\Humaniq\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-keeps-a-leave-requests-own-state-req-lvm-h01
 */

declare(strict_types=1);

namespace OCA\Humaniq\Support;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Whether OpenRegister is running a historic import right now.
 *
 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-keeps-a-leave-requests-own-state-req-lvm-h01
 */
class HistoricImportScope {

	/**
	 * OpenRegister's read-only contract, named as a string so humaniq loads
	 * against an OpenRegister that predates it.
	 */
	private const QUERY = 'OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesQueryInterface';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container, for the lazy lookup.
	 * @param string             $contract  The contract to ask (OpenRegister's by default; a test names a missing one).
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly string $contract = self::QUERY,
	) {
	}//end __construct()

	/**
	 * Whether a create now keeps the lifecycle state it carries.
	 *
	 * @return bool True only when OpenRegister says so; false when it cannot answer.
	 *
	 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-keeps-a-leave-requests-own-state-req-lvm-h01
	 */
	public function isActive(): bool {
		if (interface_exists($this->contract) === false) {
			return false;
		}

		try {
			$query = $this->container->get($this->contract);
		} catch (Throwable) {
			return false;
		}

		if (is_object($query) === false || method_exists($query, 'isKeepingStates') === false) {
			return false;
		}

		return $query->isKeepingStates() === true;
	}//end isActive()

}//end class
