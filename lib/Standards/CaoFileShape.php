<?php

/**
 * CAO file shape
 *
 * Decides whether a decoded CAO file (`lib/Standards/cao/{cao-id}.json`) is
 * well formed: every required top-level key present, a non-blank string id, and
 * every leaf group shaped `{value, source, verified}` (cao/SCHEMA.md). Split out
 * of `CaoRegistry`, which keeps the loading and the resolvers.
 *
 * @category Standards
 * @package  OCA\Humaniq\Standards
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
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards;

/**
 * The shape check over one decoded CAO file.
 *
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-001
 */
final class CaoFileShape {

	/**
	 * Required top-level keys on every well-formed CAO file.
	 *
	 * @var string[]
	 */
	private const REQUIRED_KEYS = [
		'id',
		'name',
		'sector',
		'version',
		'effectiveDate',
		'payScales',
		'allowances',
		'leaveEntitlement',
		'workingTime',
	];

	/**
	 * The four leaf-group keys every well-formed CAO file must carry, each a
	 * `{value, source, verified}` leaf (cao/SCHEMA.md).
	 *
	 * @var string[]
	 */
	private const LEAF_GROUPS = [
		'payScales',
		'allowances',
		'leaveEntitlement',
		'workingTime',
	];

	/**
	 * Whether a decoded CAO file has every required top-level key and every
	 * leaf group is shaped `{value, source, verified}` (cao/SCHEMA.md).
	 *
	 * @param mixed $decoded Decoded JSON.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-001
	 */
	public function isWellFormed(mixed $decoded): bool {
		if (is_array($decoded) === false || $this->hasRequiredKeys(decoded: $decoded) === false) {
			return false;
		}

		if (is_string($decoded['id']) === false || trim($decoded['id']) === '') {
			return false;
		}

		return $this->leavesWellFormed($decoded);
	}//end isWellFormed()

	/**
	 * Whether every leaf group of a decoded CAO is a well-formed leaf.
	 *
	 * @param array<string, mixed> $decoded The decoded CAO file.
	 *
	 * @return bool
	 */
	private function leavesWellFormed(array $decoded): bool {
		foreach (self::LEAF_GROUPS as $group) {
			if ($this->isLeaf(leaf: $decoded[$group]) === false) {
				return false;
			}
		}

		return true;
	}//end leavesWellFormed()

	/**
	 * Whether a decoded CAO carries every required top-level key (a null value counts).
	 *
	 * @param array<string, mixed> $decoded The decoded CAO.
	 *
	 * @return bool
	 */
	private function hasRequiredKeys(array $decoded): bool {
		foreach (self::REQUIRED_KEYS as $key) {
			if (array_key_exists($key, $decoded) === false) {
				return false;
			}
		}

		return true;
	}//end hasRequiredKeys()

	/**
	 * Whether a leaf group carries value, source and a boolean verified.
	 *
	 * @param mixed $leaf The leaf group.
	 *
	 * @return bool
	 */
	private function isLeaf(mixed $leaf): bool {
		return is_array($leaf) === true
			&& array_key_exists('value', $leaf) === true
			&& array_key_exists('source', $leaf) === true
			&& array_key_exists('verified', $leaf) === true
			&& is_bool($leaf['verified']) === true;
	}//end isLeaf()

}//end class
