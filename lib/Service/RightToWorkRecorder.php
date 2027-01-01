<?php

/**
 * Humaniq RightToWorkRecorder
 *
 * Turns a right-to-work check HR enters into a decided record, and carries a
 * pass onto the onboarding case (people-dossier-completeness D4).
 *
 * Before the save, stamp() applies RightToWorkService's rule to what HR
 * entered, against the start date of the onboarding case (or the employee),
 * and removes the machine-readable zone so no document number is stored.
 * After the save, recordPass() ticks the case's WID check and files a
 * residence document that allows work as a PersonnelDocument with its expiry.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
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
 * @spec openspec/specs/dossier-completeness/spec.md#REQ-DCP-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\RightToWorkRecorderInterface;
use Override;

/**
 * Stamps and follows up a right-to-work check.
 *
 * @spec openspec/specs/dossier-completeness/spec.md#REQ-DCP-003
 */
class RightToWorkRecorder implements RightToWorkRecorderInterface {

	/**
	 * The requirement code a residence document is filed under.
	 */
	public const RESIDENCE_REQUIREMENT = 'verblijfsdocument';

	/**
	 * Constructor.
	 *
	 * @param HoursRegisterGateway $gateway Register reads and writes, past RBAC.
	 * @param RightToWorkService $rule The stated rule.
	 * @param HumaniqRoles $roles Who may record a check.
	 */
	public function __construct(
		private readonly HoursRegisterGateway $gateway,
		private readonly RightToWorkService $rule,
		private readonly HumaniqRoles $roles,
	) {

	}//end __construct()

	/**
	 * Whether a schema id is the RightToWorkCheck schema.
	 *
	 * @param string $schemaId The entity's schema id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/dossier-completeness/spec.md#REQ-DCP-003
	 */
	#[Override]
	public function isCheckSchema(string $schemaId): bool {
		return strtolower($this->gateway->resolveSchemaSlug($schemaId)) === self::CHECK_SLUG;
	}//end isCheckSchema()

	/**
	 * Whether this caller may record a check: HR, an administrator, or a system write with no user.
	 *
	 * @param string $userId The caller, '' for a system write.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/dossier-completeness/spec.md#REQ-DCP-003
	 */
	#[Override]
	public function mayRecord(string $userId): bool {
		return $userId === '' || $this->roles->isHr($userId) === true;
	}//end mayRecord()

	/**
	 * The fields to stamp on a check before it is saved.
	 *
	 * @param array<string, mixed> $check What HR entered.
	 * @param string $userId The caller.
	 * @param string $today Today (Y-m-d).
	 *
	 * @return array<string, mixed> The fields to set.
	 *
	 * @spec openspec/specs/dossier-completeness/spec.md#REQ-DCP-003
	 */
	#[Override]
	public function stamp(array $check, string $userId, string $today): array {
		$onboarding = $this->onboardingOf(check: $check);
		$employeeId = $this->employeeIdOf(check: $check, onboarding: $onboarding);

		$startDate = $this->startDateOf(onboarding: $onboarding, employeeId: $employeeId);
		$decision = $this->rule->decide(array_merge($check, ['startDate' => ($startDate !== '' ? $startDate : $today)]));

		return array_merge(
			['employeeId' => $employeeId],
			$this->decisionFields($decision),
			$this->checkedFields(check: $check, defaults: ['checkedBy' => $userId, 'checkedOn' => $today])
		);
	}//end stamp()

	/**
	 * The employee the check is about: the check's own, else the onboarding case's.
	 *
	 * @param array<string, mixed>      $check      What HR entered.
	 * @param array<string, mixed>|null $onboarding The onboarding case, if any.
	 *
	 * @return string The employee id, '' when neither carries one.
	 */
	private function employeeIdOf(array $check, ?array $onboarding): string {
		$employeeId = trim((string)($check['employeeId'] ?? ''));
		if ($employeeId === '') {
			$employeeId = (string)($onboarding['employeeId'] ?? '');
		}

		return $employeeId;
	}//end employeeIdOf()

	/**
	 * Who checked and when: what HR entered, else the caller and today.
	 *
	 * @param array<string, mixed>                         $check    What HR entered.
	 * @param array{checkedBy: string, checkedOn: string} $defaults The caller and today (Y-m-d).
	 *
	 * @return array<string, string> The checkedBy and checkedOn fields.
	 */
	private function checkedFields(array $check, array $defaults): array {
		return [
			'checkedBy' => $this->orNull(value: ($check['checkedBy'] ?? null)) ?? $defaults['checkedBy'],
			'checkedOn' => $this->orNull(value: ($check['checkedOn'] ?? null)) ?? $defaults['checkedOn'],
		];
	}//end checkedFields()

	/**
	 * The employment start date: the onboarding case's, else the employee's.
	 *
	 * @param array<string, mixed>|null $onboarding The onboarding case, if any.
	 * @param string                    $employeeId The employee id ('' when unknown).
	 *
	 * @return string The date, '' when neither carries one.
	 */
	private function startDateOf(?array $onboarding, string $employeeId): string {
		$startDate = (string)($onboarding['startDate'] ?? '');
		if ($startDate !== '' || $employeeId === '') {
			return $startDate;
		}

		return (string)($this->gateway->findObjectData($employeeId, 'Employee')['startDate'] ?? '');
	}//end startDateOf()

	/**
	 * The check fields the rule decided.
	 *
	 * @param array<string, mixed> $decision The rule's decision.
	 *
	 * @return array<string, mixed>
	 */
	private function decisionFields(array $decision): array {
		return [
			'documentType' => ($decision['documentType'] !== '' ? $decision['documentType'] : 'geen'),
			'nationality' => $this->orNull(value: $decision['nationality']),
			'documentExpiry' => $this->orNull(value: $decision['documentExpiry']),
			'method' => $decision['method'],
			'result' => $decision['result'],
			'reasonCode' => $decision['reasonCode'],
			'reason' => $decision['reason'],
			'mrz' => null,
		];
	}//end decisionFields()

	/**
	 * After a passing check is saved: tick the WID check and file a residence document.
	 *
	 * Idempotent: a case already ticked and a document already filed are left alone.
	 *
	 * @param array<string, mixed> $check The saved check.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-completeness/spec.md#REQ-DCP-003
	 */
	#[Override]
	public function recordPass(array $check): void {
		if (($check['result'] ?? '') !== RightToWorkService::RESULT_PASS) {
			return;
		}

		$onboarding = $this->onboardingOf(check: $check);
		if ($onboarding !== null && ($onboarding['widCheckDone'] ?? false) !== true) {
			$onboarding['widCheckDone'] = true;
			$onboarding['widCheckDate'] = (string)($check['checkedOn'] ?? '');
			$this->gateway->save($onboarding, 'Onboarding', (string)$onboarding['id']);
		}

		$this->fileResidenceDocument(check: $check);
	}//end recordPass()

	/**
	 * File a residence document that allows work as a PersonnelDocument, once.
	 *
	 * @param array<string, mixed> $check The saved, passing check.
	 *
	 * @return void
	 */
	private function fileResidenceDocument(array $check): void {
		if (self::needsResidenceDocument($check) === false || $this->hasResidenceDocument($check) === true) {
			return;
		}

		$this->gateway->save($this->residenceDocument(check: $check), 'PersonnelDocument');
	}//end fileResidenceDocument()

	/**
	 * The PersonnelDocument that records the check's residence permit.
	 *
	 * @param array<string, mixed> $check The saved, passing check.
	 *
	 * @return array<string, mixed> The document fields.
	 */
	private function residenceDocument(array $check): array {
		return [
			'employeeId' => (string)$check['employeeId'],
			'requirementCode' => self::RESIDENCE_REQUIREMENT,
			'validUntil' => (string)$check['documentExpiry'],
			'verifiedBy' => $this->orNull(value: ($check['checkedBy'] ?? null)),
			'verifiedOn' => $this->orNull(value: ($check['checkedOn'] ?? null)),
			'note' => 'Filed by the right-to-work check.',
			'administrationId' => $this->orNull(value: ($check['administrationId'] ?? null)),
		];
	}//end residenceDocument()

	/**
	 * Whether the check is a free-to-work residence permit with an employee and an expiry.
	 *
	 * @param array<string, mixed> $check The RightToWorkCheck.
	 *
	 * @return bool
	 */
	private static function needsResidenceDocument(array $check): bool {
		return ($check['reasonCode'] ?? '') === 'verblijf-arbeid-vrij'
			&& (string)($check['employeeId'] ?? '') !== ''
			&& (string)($check['documentExpiry'] ?? '') !== '';
	}//end needsResidenceDocument()

	/**
	 * Whether the employee already holds the residence document with this expiry.
	 *
	 * @param array<string, mixed> $check The RightToWorkCheck, with employee and expiry.
	 *
	 * @return bool
	 */
	private function hasResidenceDocument(array $check): bool {
		foreach ($this->gateway->findFiltered('PersonnelDocument', ['employeeId' => (string)$check['employeeId']]) as $document) {
			if (($document['requirementCode'] ?? '') === self::RESIDENCE_REQUIREMENT && ($document['validUntil'] ?? '') === (string)$check['documentExpiry']) {
				return true;
			}
		}

		return false;
	}//end hasResidenceDocument()

	/**
	 * The onboarding case the check names, with its id.
	 *
	 * @param array<string, mixed> $check The check.
	 *
	 * @return array<string, mixed>|null
	 */
	private function onboardingOf(array $check): ?array {
		$id = trim((string)($check['onboardingId'] ?? ''));
		if ($id === '') {
			return null;
		}

		$onboarding = $this->gateway->findObjectData($id, 'Onboarding');
		if ($onboarding === null) {
			return null;
		}

		$onboarding['id'] = $id;
		return $onboarding;
	}//end onboardingOf()

	/**
	 * A trimmed string, or null when empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function orNull(mixed $value): ?string {
		$text = is_scalar($value) === true ? trim((string)$value) : '';

		return $text === '' ? null : $text;
	}//end orNull()

}//end class
