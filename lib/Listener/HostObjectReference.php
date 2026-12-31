<?php

/**
 * Humaniq HostObjectReference
 *
 * Refuses a time entry write that names only half of its host object.
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

/**
 * `domainObjectType` and `domainObjectRef` are set together or not at all.
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */
class HostObjectReference {

	/**
	 * Refuse a write whose result would hold only a type or only a uuid.
	 *
	 * A field the write leaves out keeps its stored value, so an update that
	 * sends only one of the two is judged against what is already stored.
	 *
	 * @param array<string, mixed>      $incoming The values the write sends.
	 * @param array<string, mixed>|null $stored   The stored entry, null on create.
	 *
	 * @return void
	 *
	 * @throws HoursWriteRefusedException When only one of the two is set.
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	public function assertWhole(array $incoming, ?array $stored): void {
		$merged = array_merge(($stored ?? []), $incoming);
		$type = $this->isSet(field: 'domainObjectType', values: $merged);
		$ref  = $this->isSet(field: 'domainObjectRef', values: $merged);
		if ($type !== $ref) {
			throw new HoursWriteRefusedException(
				'Een urenboeking noemt het object met type en kenmerk samen, of geen van beide.'
			);
		}
	}//end assertWhole()

	/**
	 * Whether the field holds a value in the stored entry with this write laid over it.
	 *
	 * @param string               $field  The field name.
	 * @param array<string, mixed> $values The stored values overlaid with the incoming ones.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	private function isSet(string $field, array $values): bool {
		$value = $values[$field] ?? null;

		return is_string($value) === true && trim($value) !== '';
	}//end isSet()
}//end class
