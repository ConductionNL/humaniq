<?php

/**
 * Humaniq ChangeApprovalRules
 *
 * Reads the administered ChangeApprovalRule rows (people-record-change-approval
 * D2): per kind of change the Employee fields it covers and the role that
 * approves it. A rule for the employee's administration wins over a rule
 * without one. A read failure is not swallowed: the callers fail closed.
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
 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\ChangeApprovalRulesInterface;
use Override;

/**
 * The approval rule per kind of change.
 *
 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-001
 */
class ChangeApprovalRules implements ChangeApprovalRulesInterface {

	/**
	 * Approver role that means "no approval needed".
	 *
	 * @var string
	 */
	public const NO_APPROVER = 'none';

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $gateway Reads humaniq's register.
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
	) {

	}//end __construct()

	/**
	 * The rules that apply in an administration, keyed by kind of change.
	 *
	 * @param string|null $administrationId The employee's administration.
	 *
	 * @return array<string, array{fields: list<string>, approverRole: string}>
	 *
	 * @throws \Throwable When the rules cannot be read; the caller fails closed.
	 *
	 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-001
	 */
	#[Override]
	public function forAdministration(string|null $administrationId): array {
		$general = [];
		$own = [];
		foreach ($this->gateway->loadAll('ChangeApprovalRule') as $row) {
			$kind = trim((string)($row['changeKind'] ?? ''));
			if ($kind === '') {
				continue;
			}

			$rule = self::ruleOf(row: $row);
			$scope = trim((string)($row['administrationId'] ?? ''));
			if ($scope === '') {
				$general[$kind] = $rule;
			} else if ($scope === (string)$administrationId) {
				$own[$kind] = $rule;
			}
		}

		return array_merge($general, $own);
	}//end forAdministration()

	/**
	 * One rule row as its fields and approver role.
	 *
	 * @param array<string, mixed> $row The ChangeApprovalRule row.
	 *
	 * @return array{fields: list<string>, approverRole: string}
	 *
	 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-001
	 */
	private static function ruleOf(array $row): array {
		$fields = (is_array($row['fields'] ?? null) === true ? $row['fields'] : []);
		return [
			'fields' => array_values(array_map('strval', $fields)),
			'approverRole' => (string)($row['approverRole'] ?? self::NO_APPROVER),
		];
	}//end ruleOf()

	/**
	 * The kind of change that guards a field: covered by a rule with an approver.
	 *
	 * @param string                                                          $field The Employee property.
	 * @param array<string, array{fields: list<string>, approverRole: string}> $rules The rules.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-002
	 */
	#[\Override]
	public function guardingKind(string $field, array $rules): ?string {
		foreach ($rules as $kind => $rule) {
			if ($rule['approverRole'] !== self::NO_APPROVER && in_array($field, $rule['fields'], true) === true) {
				return $kind;
			}
		}

		return null;
	}//end guardingKind()

}//end class
