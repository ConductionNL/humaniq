<?php

/**
 * Refuses a contract whose CAO component override has no reason or is
 * below the agreement.
 *
 * The same rule EmploymentTermsResolver applies when the run resolves the
 * components, applied at the save so a wrong term never becomes part of the
 * contract (payroll-cao-components D2).
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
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
 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use InvalidArgumentException;
use OCA\Humaniq\Kernel\Contracts\EmploymentTermsResolverInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Judges the CAO component overrides of a contract before it is saved.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-002
 */
class CaoComponentOverrideListener implements IEventListener {

	/**
	 * Lower-cased slug of the contract schema.
	 */
	public const SLUG = 'employmentcontract';

	/**
	 * Constructor.
	 *
	 * @param EmploymentTermsResolverInterface $terms The override rules.
	 *
	 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-002
	 */
	public function __construct(
		private readonly EmploymentTermsResolverInterface $terms,
	) {
	}//end __construct()

	/**
	 * Refuse the save when the resolver refuses the overrides.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-002
	 */
	#[Override]
	public function handle(Event $event): void {
		$preSave = self::preSave(event: $event);
		if ($preSave === null) {
			return;
		}

		$entity = ($preSave instanceof ObjectCreatingEvent ? $preSave->getObject() : $preSave->getNewObject());
		try {
			$this->terms->resolveComponents(contract: ($entity->getObject() ?? []));
		} catch (InvalidArgumentException $e) {
			$preSave->setErrors(['message' => $e->getMessage()]);
			$preSave->stopPropagation();
		}
	}//end handle()

	/**
	 * The pre-save event of a contract, or null for another event.
	 *
	 * @param Event $event The event.
	 *
	 * @return ObjectCreatingEvent|ObjectUpdatingEvent|null
	 */
	private static function preSave(Event $event): ObjectCreatingEvent|ObjectUpdatingEvent|null {
		if ($event instanceof ObjectCreatingEvent || $event instanceof ObjectUpdatingEvent) {
			return $event;
		}

		return null;
	}//end preSave()

}//end class
