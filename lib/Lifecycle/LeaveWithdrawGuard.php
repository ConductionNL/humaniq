<?php

/**
 * Humaniq Leave Withdraw Guard
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lifecycle guard on `withdraw` of a leave request. Only the employee the
 * request belongs to may withdraw it. A request nobody has approved yet can
 * always be withdrawn; an approved one only while its first day is still ahead,
 * because leave that has started or passed is corrected by HR, not withdrawn.
 *
 * Fails closed: an unknown owner, an unknown caller or an unreadable start date
 * of an approved request refuses the withdrawal.
 *
 * @category Lifecycle
 * @package  OCA\Humaniq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leave-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Lifecycle;

use DateTimeImmutable;
use OCA\Humaniq\Service\DateValues;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use OCA\OpenRegister\Lifecycle\LifecycleTransitionGuardInterface;
use Override;

/**
 * Who may withdraw a leave request, and until when.
 *
 * @spec openspec/specs/leave-management/spec.md
 */
final class LeaveWithdrawGuard implements LifecycleTransitionGuardInterface {

	/**
	 * Statuses in which leave has been granted, so its first day matters.
	 *
	 * @var array<int, string>
	 */
	private const GRANTED = ['manager-approved', 'approved'];

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable|null $today The day the withdrawal happens; null for the current day.
	 */
	public function __construct(
		private readonly ?DateTimeImmutable $today = null,
	) {
	}//end __construct()

	/**
	 * Judge the withdrawal on the stored request, not on the incoming data
	 * (whose status is already the transition's target).
	 *
	 * @param LifecycleGuardContext $context The incoming data, the stored request, the action and the caller.
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/specs/leave-management/spec.md
	 */
	#[Override]
	public function checkTransition(LifecycleGuardContext $context): GuardResult {
		return $this->check(object: $context->storedData(), action: $context->action, userId: $context->userId);
	}//end checkTransition()

	/**
	 * Allow or refuse the withdrawal of a leave request at its stored status.
	 *
	 * @param array<string, mixed> $object The leave request as stored.
	 * @param string               $action The transition action (`withdraw`).
	 * @param string               $userId The acting user.
	 *
	 * @return GuardResult
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)          GuardResult exposes only the
	 *  static allow()/deny() factories mandated by OpenRegister's contract.
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $action is part of the
	 *  guard signature; the guard sits on one transition only.
	 *
	 * @spec openspec/specs/leave-management/spec.md
	 */
	#[Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		if ($this->isOwner(object: $object, userId: $userId) === false) {
			return GuardResult::deny('Alleen de medewerker zelf mag een verlofaanvraag intrekken.');
		}

		if ($this->mayStillWithdraw(object: $object) === true) {
			return GuardResult::allow();
		}

		return GuardResult::deny('Dit verlof is al begonnen of geweest; alleen HR kan het nog corrigeren.');
	}//end check()

	/**
	 * Whether the acting user is the employee the request belongs to.
	 *
	 * @param array<string, mixed> $object The leave request as stored.
	 * @param string               $userId The acting user.
	 *
	 * @return bool
	 */
	private function isOwner(array $object, string $userId): bool {
		$owner = (string)($object['userId'] ?? '');
		return $userId !== '' && $owner === $userId;
	}//end isOwner()

	/**
	 * Whether the request may still be withdrawn: anything not granted yet, or
	 * granted leave that starts after today.
	 *
	 * @param array<string, mixed> $object The leave request as stored.
	 *
	 * @return bool
	 */
	private function mayStillWithdraw(array $object): bool {
		if (in_array((string)($object['status'] ?? ''), self::GRANTED, true) === false) {
			return true;
		}

		$start = (new DateValues())->leadingDate(value: (string)($object['startDate'] ?? ''));
		return $start !== null && $start > $this->startOfToday();
	}//end mayStillWithdraw()

	/**
	 * The start of the day the withdrawal happens.
	 *
	 * @return DateTimeImmutable
	 */
	private function startOfToday(): DateTimeImmutable {
		return ($this->today ?? new DateTimeImmutable('today'))->setTime(0, 0);
	}//end startOfToday()

}//end class
