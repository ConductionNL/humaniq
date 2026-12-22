<?php

/**
 * Lets a repair write a leave request's process fields without the stamp listener.
 *
 * @category Support
 * @package  OCA\Humaniq\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Support;

/**
 * While a repair runs inside this scope, the leave stamp listener leaves its
 * writes alone. Only in-process code can enter it; no request can.
 *
 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-never-invents-an-approval-req-lvm-h02
 */
class ProcessFieldRepairScope {

	/**
	 * Whether a repair is writing now.
	 *
	 * @var boolean
	 */
	private bool $active = false;

	/**
	 * Run a write inside the scope; the scope ends even when it throws.
	 *
	 * @param callable $write The write.
	 *
	 * @return mixed What the write returns.
	 *
	 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-never-invents-an-approval-req-lvm-h02
	 */
	public function run(callable $write): mixed {
		$this->active = true;
		try {
			return $write();
		} finally {
			$this->active = false;
		}
	}//end run()

	/**
	 * Whether a repair is writing now.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-never-invents-an-approval-req-lvm-h02
	 */
	public function isActive(): bool {
		return $this->active;
	}//end isActive()
}//end class
