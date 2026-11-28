<?php

/**
 * Answer-or-refusal state of a typed cross-app command.
 *
 * The asking app dispatches the event and reads either the answer or the
 * refusal off the same instance, never both (ADR-041). An event nobody
 * answered reads as unanswered: humaniq is installed but did not listen,
 * which the asking app must not mistake for an empty answer.
 *
 * @category Event
 * @package  OCA\Humaniq\Event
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Event;

/**
 * The answer or the refusal of a command event.
 *
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
 */
trait AnswersCommand {

	/**
	 * The answer, or null.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $result = null;

	/**
	 * The refusal (`code`, `reason`), or null.
	 *
	 * @var array{code: string, reason: string}|null
	 */
	private ?array $refusal = null;

	/**
	 * Answer the command. Clears an earlier refusal.
	 *
	 * @param array<string, mixed> $result The answer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	public function setAnswer(array $result): void {
		$this->result = $result;
		$this->refusal = null;
	}//end setAnswer()

	/**
	 * Refuse the command. Clears an earlier answer.
	 *
	 * @param string $code   A stable machine code.
	 * @param string $reason A sentence for the log and the user.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	public function refuse(string $code, string $reason): void {
		$this->refusal = ['code' => $code, 'reason' => $reason];
		$this->result = null;
	}//end refuse()

	/**
	 * The answer, or null when refused or unanswered.
	 *
	 * @return array<string, mixed>|null The answer.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	public function getResult(): ?array {
		return $this->result;
	}//end getResult()

	/**
	 * The refusal, or null.
	 *
	 * @return array{code: string, reason: string}|null The refusal.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	public function getRefusal(): ?array {
		return $this->refusal;
	}//end getRefusal()

	/**
	 * Whether humaniq answered or refused at all.
	 *
	 * @return bool False when no listener handled the event.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
	 */
	public function isHandled(): bool {
		return $this->result !== null || $this->refusal !== null;
	}//end isHandled()
}//end trait
