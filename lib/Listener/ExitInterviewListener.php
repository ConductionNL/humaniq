<?php

/**
 * Humaniq ExitInterviewListener
 *
 * Before an exit interview is created it takes its leaver, administration
 * and department from its offboarding case; after it is created the case's
 * exit interview date is set to the day it was held, so the existing audit
 * rule on `exitGesprekDone` keeps working (hiring-offboarding-completion D1).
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
 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Kernel\Contracts\ExitInterviewServiceInterface;
use OCA\Humaniq\Service\OrgLookupInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Fills in and stamps around an exit interview create.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-001
 */
class ExitInterviewListener implements IEventListener {

	/**
	 * Lower-cased slug of the interview schema.
	 */
	public const SLUG = 'exitinterview';

	/**
	 * Constructor.
	 *
	 * @param ExitInterviewServiceInterface $interviews The exit interview rules.
	 * @param OrgLookupInterface            $gateway    Resolves the schema slug.
	 * @param LoggerInterface               $logger     The logger.
	 *
	 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-001
	 */
	public function __construct(
		private readonly ExitInterviewServiceInterface $interviews,
		private readonly OrgLookupInterface $gateway,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Fill in before the create, stamp the case after it.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-001
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false && ($event instanceof ObjectCreatedEvent) === false) {
			return;
		}

		$entity = $event->getObject();
		if (strtolower($this->gateway->resolveSchemaSlug((string)$entity->getSchema())) !== self::SLUG) {
			return;
		}

		try {
			$this->apply(event: $event, data: ($entity->getObject() ?? []));
		} catch (\Throwable $e) {
			$this->logger->warning('humaniq: an exit interview could not be filled in or stamped', ['exception' => $e->getMessage()]);
		}
	}//end handle()

	/**
	 * Fill in a new interview before it is saved, or stamp its case once it is.
	 *
	 * @param ObjectCreatingEvent|ObjectCreatedEvent $event The create event.
	 * @param array<string, mixed> $data The interview.
	 *
	 * @return void
	 */
	private function apply(ObjectCreatingEvent|ObjectCreatedEvent $event, array $data): void {
		if ($event instanceof ObjectCreatingEvent) {
			$stamps = $this->interviews->fillIn(interview: $data);
			if ($stamps !== []) {
				$event->setModifiedData($stamps);
			}

			return;
		}

		$this->interviews->stampCase(interview: $data);
	}//end apply()
}//end class
