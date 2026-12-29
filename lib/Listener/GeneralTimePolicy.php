<?php
/**
 * Humaniq GeneralTimePolicy
 *
 * Whether an administration lets hours be booked without a host object.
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
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Service\RecordStoreInterface;

/**
 * A booking made by hand names its host object when the administration asks for it.
 *
 * The administration's `allowGeneralTime` defaults to true, which keeps
 * today's behaviour: only an explicit false makes a hand-made booking without
 * an object refused. A running timer, a write that updates a stored entry and
 * a lookup that cannot be answered never refuse, so a timer can always be
 * stopped and a failing read never blocks anyone's hours.
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */
class GeneralTimePolicy {

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $records Reads the administrations.
	 */
	public function __construct(
		private readonly RecordStoreInterface $records,
	) {
	}//end __construct()

	/**
	 * Refuse a hand-made booking without a host object when the administration does not allow general time.
	 *
	 * @param array<string, mixed>      $incoming The values the write sends.
	 * @param array<string, mixed>|null $stored   The stored entry, null on create.
	 * @param string                    $administrationId The administration of the booking's employee.
	 *
	 * @return void
	 *
	 * @throws HoursWriteRefusedException When general time is switched off and no object is named.
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	public function assertAllowed(array $incoming, ?array $stored, string $administrationId): void {
		if ($stored !== null || trim($administrationId) === '') {
			return;
		}

		if (($incoming['origin'] ?? '') === 'timer' || trim((string)($incoming['domainObjectRef'] ?? '')) !== '') {
			return;
		}

		if ($this->allowsGeneralTime(administrationId: trim($administrationId)) === false) {
			throw new HoursWriteRefusedException(
				'Deze administratie laat geen algemene uren toe: kies een zaak, ticket of project.'
			);
		}
	}//end assertAllowed()

	/**
	 * Whether the administration allows general time; true unless it says false.
	 *
	 * @param string $administrationId The administration's short code.
	 *
	 * @return bool
	 */
	private function allowsGeneralTime(string $administrationId): bool {
		try {
			$rows = $this->records->findFiltered('hrAdministration', ['administrationId' => $administrationId]);
		} catch (\Throwable $e) {
			return true;
		}

		return (($rows[0]['allowGeneralTime'] ?? true) !== false);
	}//end allowsGeneralTime()
}//end class
