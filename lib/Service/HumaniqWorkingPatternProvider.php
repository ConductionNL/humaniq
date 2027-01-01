<?php

/**
 * Humaniq Working Pattern Provider
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Answers OpenRegister's term engine with a person's working pattern
 * (openregister working-calendar-admin D-C67-2, decision D19). Working hours
 * and absence belong to humaniq, so the engine asks here instead of keeping a
 * second copy. The person is the `Employee` whose `nextcloudUserId` is the
 * user asked about; no employee, or no pattern in force today, is a null
 * answer and the engine falls back to the scope calendar.
 *
 * This class implements an OpenRegister interface, so it is only loaded when
 * OpenRegister dispatches its registration event.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Flow\Timer\WorkingPatternProviderInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Humaniq's answer to "what is this person's working pattern".
 *
 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
 */
class HumaniqWorkingPatternProvider implements WorkingPatternProviderInterface {

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $store       Reads humaniq's records.
	 * @param WorkingPatternAnswer $answer      Turns them into the engine's shape.
	 * @param ITimeFactory         $timeFactory The clock.
	 * @param LoggerInterface      $logger      Says why there is no answer.
	 *
	 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
	 */
	public function __construct(
		private readonly RecordStoreInterface $store,
		private readonly WorkingPatternAnswer $answer,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The app id named in the term diagnostic when this pattern applies.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
	 */
	#[Override]
	public function appId(): string {
		return 'humaniq';
	}//end appId()

	/**
	 * The person's working pattern, or null when humaniq holds none for them.
	 *
	 * @param string $userId The Nextcloud user id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
	 */
	#[Override]
	public function patternFor(string $userId): ?array {
		if (trim($userId) === '') {
			return null;
		}

		try {
			$employee   = ($this->store->findFiltered(schema: 'Employee', filters: ['nextcloudUserId' => $userId])[0] ?? null);
			$employeeId = trim((string) ($employee['id'] ?? ''));
			if ($employeeId === '') {
				return null;
			}

			$time = $this->workingTime(employeeId: $employeeId);
			$leave = $this->store->findFiltered(schema: 'LeaveRequest', filters: ['employeeId' => $employeeId, 'status' => 'approved']);
		} catch (Throwable $e) {
			$this->logger->warning('humaniq: no working pattern for ' . $userId . ': ' . $e->getMessage());
			return null;
		}

		return $this->answer->answer(
			time: $time,
			leave: $leave,
			today: (new DateTimeImmutable())->setTimestamp($this->timeFactory->getTime())
		);
	}//end patternFor()

	/**
	 * The employee's working time from their stored patterns and non-working times.
	 *
	 * @param string $employeeId The Employee object id.
	 *
	 * @return EmployeeWorkingTime
	 */
	private function workingTime(string $employeeId): EmployeeWorkingTime {
		return new EmployeeWorkingTime(
			employeeId: $employeeId,
			sources: new WorkingTimeSources(
				workingPatterns: $this->store->findFiltered(schema: 'WorkingPattern', filters: ['employeeId' => $employeeId]),
				nonWorkingTimes: $this->store->findFiltered(schema: 'NonWorkingTime', filters: ['employeeId' => $employeeId])
			)
		);
	}//end workingTime()
}//end class
