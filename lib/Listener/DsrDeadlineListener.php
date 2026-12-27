<?php

/**
 * Humaniq DsrDeadlineListener
 *
 * A DSR request's deadline is one calendar month after it came in (AVG art.
 * 12 lid 3), set from receivedDate on every save, so it can neither be typed
 * wrong nor drift when the received date is corrected. No extension in this
 * MVP (avg-dsr REQ-DSR-001).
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
 * @spec openspec/specs/avg-dsr/spec.md#requirement-a-dsrrequest-schema-shall-model-the-avg-data-subject-rights-request-lifecycle-req-dsr-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Service\OrgLookupInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Sets DsrRequest.deadlineDate from its receivedDate before each save.
 *
 * @spec openspec/specs/avg-dsr/spec.md#requirement-a-dsrrequest-schema-shall-model-the-avg-data-subject-rights-request-lifecycle-req-dsr-001
 *
 * @template-implements IEventListener<Event>
 */
class DsrDeadlineListener implements IEventListener {

	public const SLUG = 'dsrrequest';

	/**
	 * Constructor.
	 *
	 * @param OrgLookupInterface $gateway Resolves a schema id to its slug.
	 */
	public function __construct(
		private readonly OrgLookupInterface $gateway,
	) {
	}//end __construct()

	/**
	 * Derive the deadline on create and on update.
	 *
	 * @param Event $event The OpenRegister event.
	 *
	 * @return void
	 *
	* @spec openspec/specs/avg-dsr/spec.md#requirement-a-dsrrequest-schema-shall-model-the-avg-data-subject-rights-request-lifecycle-req-dsr-001
	 */
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$entity = $event->getObject();
		} else if ($event instanceof ObjectUpdatingEvent) {
			$entity = $event->getNewObject();
		} else {
			return;
		}

		if (strtolower($this->gateway->resolveSchemaSlug((string)$entity->getSchema())) !== self::SLUG) {
			return;
		}

		$deadline = self::deadlineFor(receivedDate: (string)(($entity->getObject() ?? [])['receivedDate'] ?? ''));
		if ($deadline !== null) {
			$event->setModifiedData(['deadlineDate' => $deadline]);
		}
	}//end handle()

	/**
	 * One calendar month after the received date; the last day of the next month when it is shorter.
	 *
	 * @param string $receivedDate The date the request came in, `Y-m-d` (a time part is ignored).
	 *
	 * @return string|null The deadline as `Y-m-d`, or null for a missing or malformed date.
	 *
	* @spec openspec/specs/avg-dsr/spec.md#requirement-a-dsrrequest-schema-shall-model-the-avg-data-subject-rights-request-lifecycle-req-dsr-001
	 */
	public static function deadlineFor(string $receivedDate): ?string {
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $receivedDate, $parts) !== 1
			|| checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) === false
		) {
			return null;
		}

		$year  = (int)$parts[1];
		$month = (int)$parts[2] + 1;
		if ($month === 13) {
			$month = 1;
			$year++;
		}

		$day = min((int)$parts[3], (int)gmdate('t', gmmktime(0, 0, 0, $month, 1, $year)));

		return sprintf('%04d-%02d-%02d', $year, $month, $day);
	}//end deadlineFor()
}//end class
