<?php

/**
 * Administration Access Trust
 *
 * Decides which AdministrationAccess rows humaniq believes. A row counts only
 * when it was granted by a Nextcloud administrator, by OpenRegister's system
 * identity (a shipped import or a job without a session), or by someone who
 * already holds a believed `hr` row for the same administration. A row a user
 * wrote for themselves without that standing grants nothing.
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
 * @spec openspec/changes/multi-administratie/specs/multi-administratie/spec.md#REQ-MULTI-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\AdministrationAccessTrustInterface;
use OCP\IAppConfig;
use Override;

/**
 * Filters AdministrationAccess rows down to the ones granted with standing.
 *
 * @spec openspec/changes/multi-administratie/specs/multi-administratie/spec.md#REQ-MULTI-003
 */
class AdministrationAccessTrust implements AdministrationAccessTrustInterface {

	/**
	 * The role that may grant access to its administration.
	 *
	 * @var string
	 */
	public const GRANTING_ROLE = 'hr';

	/**
	 * OpenRegister's default system identity, used when none is configured.
	 *
	 * @var string
	 */
	private const SYSTEM_USER_DEFAULT = '__system__';

	/**
	 * @param HumaniqRoles $roles     The administrator check.
	 * @param IAppConfig   $appConfig Reads OpenRegister's configured system identity.
	 */
	public function __construct(
		private readonly HumaniqRoles $roles,
		private readonly IAppConfig $appConfig,
	) {

	}//end __construct()

	/**
	 * The rows granted with standing, in their original order.
	 *
	 * A row is believed when its owner is an administrator, the system
	 * identity, or a user with a believed `hr` row for the same
	 * administration. The last rule is applied until nothing more is added,
	 * so a chain of HR grants that starts at an administrator holds.
	 *
	 * @param array<int, array<string, mixed>> $rows Every AdministrationAccess row, with `@self.owner`.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/multi-administratie/specs/multi-administratie/spec.md#REQ-MULTI-003
	 */
	#[Override]
	public function trusted(array $rows): array {
		$state = ['systemUser' => $this->systemUser(), 'believed' => [], 'granters' => []];
		do {
			$added = $this->believeNewRows($rows, $state);
		} while ($added === true);

		ksort($state['believed']);
		return array_values($state['believed']);

	}//end trusted()

	/**
	 * One pass over the rows: believe every row whose owner now has standing.
	 *
	 * @param array<int, array<string, mixed>> $rows  Every AdministrationAccess row.
	 * @param array<string, mixed>             $state The system identity, the rows believed so far by index and the believed granters per administration (grown here).
	 *
	 * @return bool Whether this pass believed a row it had not believed before.
	 */
	private function believeNewRows(array $rows, array &$state): bool {
		$added = false;
		foreach ($rows as $index => $row) {
			if (isset($state['believed'][$index]) === false && $this->hasStanding(row: $row, state: $state) === true) {
				$state = self::believe(state: $state, entry: [$index, $row]);
				$added = true;
			}
		}

		return $added;
	}//end believeNewRows()

	/**
	 * The state with one more row believed; an `hr` row also makes its user a granter.
	 *
	 * @param array<string, mixed>                   $state The trust state.
	 * @param array{0: int, 1: array<string, mixed>} $entry The row's index and the row.
	 *
	 * @return array<string, mixed>
	 */
	private static function believe(array $state, array $entry): array {
		[$index, $row] = $entry;
		$state['believed'][$index] = $row;
		if (trim((string)($row['role'] ?? '')) === self::GRANTING_ROLE) {
			$state['granters'][(string)($row['administrationId'] ?? '')][(string)($row['userId'] ?? '')] = true;
		}

		return $state;
	}//end believe()

	/**
	 * Whether the row's owner may stand behind it.
	 *
	 * @param array<string, mixed> $row   The row.
	 * @param array<string, mixed> $state The trust state.
	 *
	 * @return bool
	 */
	private function hasStanding(array $row, array $state): bool {
		$claim = [self::ownerOf($row), (string)($row['administrationId'] ?? '')];
		if ($claim[0] === '' || $claim[1] === '') {
			return false;
		}

		return $this->ownerStands(claim: $claim, state: $state);
	}//end hasStanding()

	/**
	 * Whether the owner is the system identity, a believed granter for the administration, or an admin.
	 *
	 * @param array{0: string, 1: string} $claim The owner and the administration.
	 * @param array<string, mixed>        $state The trust state.
	 *
	 * @return bool
	 */
	private function ownerStands(array $claim, array $state): bool {
		[$owner, $administrationId] = $claim;
		return ($owner === $state['systemUser'] || isset($state['granters'][$administrationId][$owner]) === true || $this->roles->isAdmin($owner) === true);
	}//end ownerStands()

	/**
	 * Whether the user may grant or withdraw access to the administration:
	 * an administrator, or a user with a believed `hr` row for it.
	 *
	 * @param string                           $userId           The acting user.
	 * @param string                           $administrationId The administration the write is about.
	 * @param array<int, array<string, mixed>> $rows             Every AdministrationAccess row.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/multi-administratie/specs/multi-administratie/spec.md#REQ-MULTI-003
	 */
	#[Override]
	public function mayGrant(string $userId, string $administrationId, array $rows): bool {
		if ($userId === '' || $administrationId === '') {
			return false;
		}

		if ($this->roles->isAdmin($userId) === true) {
			return true;
		}

		return $this->grantedBy(rows: $rows, wanted: [$userId, $administrationId, self::GRANTING_ROLE]);

	}//end mayGrant()

	/**
	 * Whether a trusted row matches the wanted user, administration and role.
	 *
	 * @param array<int, array<string, mixed>> $rows   The access rows.
	 * @param array<int, string>               $wanted User id, administration id and role.
	 *
	 * @return bool
	 */
	private function grantedBy(array $rows, array $wanted): bool {
		foreach ($this->trusted($rows) as $row) {
			$triple = [(string)($row['userId'] ?? ''), (string)($row['administrationId'] ?? ''), trim((string)($row['role'] ?? ''))];
			if ($triple === $wanted) {
				return true;
			}
		}

		return false;
	}//end grantedBy()

	/**
	 * The owner OpenRegister stamped on the row, or ''.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private static function ownerOf(array $row): string {
		$self = ($row['@self'] ?? null);
		if (is_array($self) === false) {
			return '';
		}

		return trim((string)($self['owner'] ?? ''));

	}//end ownerOf()

	/**
	 * OpenRegister's system identity.
	 *
	 * @return string
	 */
	private function systemUser(): string {
		$configured = $this->appConfig->getValueString('openregister', 'systemUserId', '');

		return $configured !== '' ? $configured : self::SYSTEM_USER_DEFAULT;

	}//end systemUser()
}//end class
