<?php

/**
 * SavesWithoutRbac.
 *
 * The service's own write of an object of the app's register, without RBAC
 * or multitenancy, reporting a failure as its message instead of throwing.
 * For a class that resolves the ObjectService as `objectService()` and its
 * register slug as `register()`.
 *
 * @category Support
 * @package  OCA\Humaniq\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude object service plumbing shared by services, no behavioural spec surface.
 */

declare(strict_types=1);

namespace OCA\Humaniq\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Saves an object of the app's register as the service's own write.
 *
 * @spec exclude object service plumbing shared by services, no behavioural spec surface.
 */
trait SavesWithoutRbac {
	/**
	 * Save an object without RBAC or multitenancy, as the service's own write.
	 *
	 * @param array<string, mixed>                $object The object data.
	 * @param array{schema: string, uuid: string} $where  The schema slug and the object id.
	 *
	 * @return string|null The error message, or null on success.
	 */
	private function save(array $object, array $where): ?string {
		try {
			$this->objectService()->saveObject(
				object: $object,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register(), schema: $where['schema']), uuid: $where['uuid']),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			return $e->getMessage();
		}

		return null;
	}//end save()
}//end trait
