<?php

/**
 * Humaniq ActiveAdministrationStampListener
 *
 * A record a user creates in an administration-scoped schema arrives without
 * an `administrationId`: a manifest create dialog has no way to fill it. Every
 * scoped list filters on the active administratie, so such a record never
 * shows in the list it was created from. This listener stamps the creating
 * user's active administratie on it.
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
 * @spec openspec/changes/create-stamps-active-administration/specs/multi-administratie/spec.md#requirement-a-created-record-lands-in-the-active-administratie-req-multi-021
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Service\AdministrationService;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\SettingsService;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;

/**
 * Stamps the creating user's active administratie on a new scoped record.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/create-stamps-active-administration/specs/multi-administratie/spec.md#requirement-a-created-record-lands-in-the-active-administratie-req-multi-021
 */
class ActiveAdministrationStampListener implements IEventListener {

	/**
	 * The field the stamp fills.
	 */
	public const FIELD = 'administrationId';

	/**
	 * Whether a schema declares the field, per schema id, for this request.
	 *
	 * @var array<string, bool>
	 */
	private array $declares = [];

	/**
	 * Constructor.
	 *
	 * @param AdministrationService $administrations The active administratie.
	 * @param SettingsService       $settings        The humaniq register slug.
	 * @param InternalWriteMarker   $marker          Internal and import writes.
	 * @param IUserSession          $userSession     The creating user.
	 * @param ContainerInterface    $container       OpenRegister's mappers.
	 *
	 * @spec openspec/changes/create-stamps-active-administration/specs/multi-administratie/spec.md#requirement-a-created-record-lands-in-the-active-administratie-req-multi-021
	 */
	public function __construct(
		private readonly AdministrationService $administrations,
		private readonly SettingsService $settings,
		private readonly InternalWriteMarker $marker,
		private readonly IUserSession $userSession,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Stamp the active administratie on a new record that has none.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/create-stamps-active-administration/specs/multi-administratie/spec.md#requirement-a-created-record-lands-in-the-active-administratie-req-multi-021
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($this->isStampable(event: $event) === false) {
			return;
		}

		$entity = $event->getObject();
		// A value the record carries, or one an earlier listener derived (e.g.
		// from the employee), wins over the user's selection.
		$data = array_merge(($entity->getObject() ?? []), $event->getModifiedData());
		if (trim((string)($data[self::FIELD] ?? '')) !== '') {
			return;
		}

		$activeId = $this->activeAdministrationFor(entity: $entity);
		if ($activeId === null) {
			return;
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), [self::FIELD => $activeId]));
	}//end handle()

	/**
	 * Whether the event is a user-driven create the listener may stamp.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool
	 */
	private function isStampable(Event $event): bool {
		return ($event instanceof ObjectCreatingEvent) === true
			&& $this->marker->isInternal() === false
			&& $this->marker->isShippedImport() === false;
	}//end isStampable()

	/**
	 * The active administratie id for a record of humaniq's own register.
	 *
	 * @param mixed $entity The record being created.
	 *
	 * @return string|null Null when there is no user, no active administratie or the record is not ours.
	 */
	private function activeAdministrationFor(mixed $entity): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		$activeId = $this->administrations->getActiveAdministrationId($user->getUID());
		if ($activeId === null
			|| $this->isOwnRegister(registerId: (string)$entity->getRegister()) === false
			|| $this->declaresField(schemaId: (string)$entity->getSchema()) === false
		) {
			return null;
		}

		return $activeId;
	}//end activeAdministrationFor()

	/**
	 * Whether the record belongs to humaniq's own register.
	 *
	 * @param string $registerId The record's register id or slug.
	 *
	 * @return bool
	 */
	private function isOwnRegister(string $registerId): bool {
		if ($registerId === '') {
			return false;
		}

		$own = strtolower($this->settings->getRegisterSlug());
		if (strtolower($registerId) === $own) {
			return true;
		}

		try {
			$register = $this->container->get('OCA\OpenRegister\Db\RegisterMapper')->find($registerId);
		} catch (\Throwable $e) {
			return false;
		}

		return strtolower((string)$register->getSlug()) === $own;
	}//end isOwnRegister()

	/**
	 * Whether the record's schema declares the administration field.
	 *
	 * @param string $schemaId The record's schema id.
	 *
	 * @return bool
	 */
	private function declaresField(string $schemaId): bool {
		if ($schemaId === '') {
			return false;
		}

		if (array_key_exists($schemaId, $this->declares) === false) {
			try {
				$properties = $this->container->get('OCA\OpenRegister\Db\SchemaMapper')->find($schemaId)->getProperties();
				$this->declares[$schemaId] = is_array($properties) === true && array_key_exists(self::FIELD, $properties) === true;
			} catch (\Throwable $e) {
				$this->declares[$schemaId] = false;
			}
		}

		return $this->declares[$schemaId];
	}//end declaresField()

}//end class
