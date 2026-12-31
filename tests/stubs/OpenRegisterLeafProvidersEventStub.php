<?php

/**
 * OpenRegister leaf-catalogue event stub
 *
 * Mirrors `RegisterLeafProvidersEvent`, the event OpenRegister dispatches to
 * collect leaves. Kept apart from the pre-#3956 descriptor stub so static
 * analysis can load the event without the deliberately old descriptor shape.
 *
 * Guarded, so a full server checkout with OpenRegister installed keeps the
 * real class.
 *
 * @category Test
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

if (class_exists('OCA\OpenRegister\Event\RegisterLeafProvidersEvent') === false) {
	/**
	 * The event OpenRegister dispatches to collect leaves.
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-both-halves-of-the-leaf-agree
	 */
	class RegisterLeafProvidersEvent extends \OCP\EventDispatcher\Event {

		/**
		 * The leaves contributed so far.
		 *
		 * @var array<int, array{descriptor: mixed, provider: mixed}>
		 */
		private array $leaves = [];

		/**
		 * Contribute one leaf.
		 *
		 * @param mixed $descriptor The leaf descriptor.
		 * @param mixed $provider The integration provider, or null for a render-only leaf.
		 *
		 * @return void
		 */
		public function registerLeaf(mixed $descriptor, mixed $provider = null): void {
			$this->leaves[] = [
				'descriptor' => $descriptor,
				'provider' => $provider,
			];
		}//end registerLeaf()

		/**
		 * The leaves contributed so far.
		 *
		 * @return array<int, array{descriptor: mixed, provider: mixed}> The leaves.
		 */
		public function getLeaves(): array {
			return $this->leaves;
		}//end getLeaves()
	}//end class
}//end if
