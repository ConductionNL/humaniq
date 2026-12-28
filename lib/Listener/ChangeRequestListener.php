<?php

/**
 * Humaniq ChangeRequestListener
 *
 * Listens on OpenRegister's object events for `EmployeeChangeRequest`
 * (people-record-change-approval D1 and D4) and hands them to
 * ChangeRequestService and ChangeRequestApplier: a new request is placed (or refused) before it is
 * saved, a decision is stamped (or refused) before it is saved, and an
 * approved request is applied to the employee after it is saved.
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
 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Kernel\Contracts\ChangeRequestApplierInterface;
use OCA\Humaniq\Kernel\Contracts\ChangeRequestServiceInterface;
use OCA\Humaniq\Service\OrgLookupInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Places, decides and applies change requests on their object events.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-001
 */
class ChangeRequestListener implements IEventListener {

	use PreSaveEvents;

	/**
	 * Lower-cased slug of the request schema.
	 *
	 * @var string
	 */
	public const REQUEST_SLUG = 'employeechangerequest';

	/**
	 * Constructor.
	 *
	 * @param OrgLookupInterface            $gateway Resolves slugs.
	 * @param ChangeRequestServiceInterface $service Places and decides a request.
	 * @param ChangeRequestApplierInterface $applier Applies an approved request.
	 * @param LoggerInterface               $logger  Logger.
	 */
	public function __construct(
		private readonly OrgLookupInterface $gateway,
		private readonly ChangeRequestServiceInterface $service,
		private readonly ChangeRequestApplierInterface $applier,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Route one event to the service.
	 *
	 * @param Event $event The object event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-001
	 */
	#[Override]
	public function handle(Event $event): void {
		$entity = $this->entityOf($event);
		if ($entity === null || strtolower($this->gateway->resolveSchemaSlug((string)$entity->getSchema())) !== self::REQUEST_SLUG) {
			return;
		}

		$request = ($entity->getObject() ?? []);
		if ($event instanceof ObjectCreatingEvent) {
			$this->respond($event, $this->guarded(fn (): array => $this->service->prepare($request)));
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$old = ($event->getOldObject()?->getObject() ?? []);
			$this->respond($event, $this->guarded(fn (): array => $this->service->decide($old, $request)));
			return;
		}

		$this->applyLogged(uuid: (string)$entity->getUuid(), request: $request);
	}//end handle()

	/**
	 * Apply a decided change request; a failure is logged, never thrown into
	 * the save.
	 *
	 * @param string               $uuid    The change request's uuid.
	 * @param array<string, mixed> $request The change request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-001
	 */
	private function applyLogged(string $uuid, array $request): void {
		try {
			$this->applier->apply($uuid, $request);
		} catch (\Throwable $e) {
			$this->logger->warning('humaniq: ChangeRequestListener could not apply a change request', ['exception' => $e->getMessage()]);
		}
	}//end applyLogged()

	/**
	 * Run a pre-save step; a failure refuses the write.
	 *
	 * @param callable(): array{stamps: array<string, mixed>, error: string|null} $step The step.
	 *
	 * @return array{stamps: array<string, mixed>, error: string|null}
	 */
	private function guarded(callable $step): array {
		try {
			return $step();
		} catch (\Throwable $e) {
			$this->logger->warning('humaniq: ChangeRequestListener could not check a change request', ['exception' => $e->getMessage()]);
			return ['stamps' => [], 'error' => 'Het wijzigingsverzoek kon niet worden gecontroleerd en is niet opgeslagen.'];
		}
	}//end guarded()

	/**
	 * Apply a pre-save outcome to the event.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent                        $event   The event.
	 * @param array{stamps: array<string, mixed>, error: string|null} $outcome The outcome.
	 *
	 * @return void
	 */
	private function respond(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $outcome): void {
		if ($outcome['error'] !== null) {
			$event->setErrors(['message' => $outcome['error']]);
			$event->stopPropagation();
			return;
		}

		if ($outcome['stamps'] !== []) {
			$event->setModifiedData($outcome['stamps']);
		}
	}//end respond()

}//end class
