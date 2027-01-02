<?php

/**
 * Humaniq HrSignerList
 *
 * Names the people who sign a generated HR document: the administration's
 * signatory (else the HR user asking) and, for a document the employee
 * signs too, the employee's own Nextcloud account.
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
 * @spec openspec/specs/hr-document-signing/spec.md#REQ-HDS-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCP\IUserManager;

/**
 * The signers of one signature request.
 *
 * @spec openspec/specs/hr-document-signing/spec.md#REQ-HDS-001
 */
final class HrSignerList {

	/**
	 * Constructor.
	 *
	 * @param IUserManager         $users    Looks up a signer's name and address.
	 * @param RecordStoreInterface $register Reads the administration's signatory.
	 */
	public function __construct(
		private readonly IUserManager $users,
		private readonly RecordStoreInterface $register,
	) {
	}//end __construct()

	/**
	 * The signers of the request's document type, or null when the employee
	 * must sign and has no account.
	 *
	 * @param HrSignatureRequest $request       The request.
	 * @param bool               $employeeSigns Whether the employee signs too.
	 *
	 * @return list<array<string, string|int>>|null
	 *
	 * @spec openspec/specs/hr-document-signing/spec.md#REQ-HDS-001
	 */
	public function signers(HrSignatureRequest $request, bool $employeeSigns): ?array {
		$uids = $this->signerUids(request: $request, employeeSigns: $employeeSigns);
		if ($uids === null) {
			return null;
		}

		$signers = [];
		foreach ($uids as $order => $uid) {
			$signers[] = $this->signer(uid: $uid, order: $order);
		}

		return $signers;
	}//end signers()

	/**
	 * One signer: the Nextcloud user with display name and email, and their turn.
	 *
	 * @param string $uid   The Nextcloud user id.
	 * @param int    $order The signer's turn, from 0.
	 *
	 * @return array<string, string|int>
	 */
	private function signer(string $uid, int $order): array {
		$user = $this->users->get($uid);

		return [
			'userId' => $uid,
			'displayName' => (string)($user?->getDisplayName() ?? $uid),
			'email' => (string)($user?->getEMailAddress() ?? ''),
			'order' => $order,
		];
	}//end signer()

	/**
	 * Who signs, in order: the administration's signatory (else the HR user
	 * asking), then the employee when the type needs them; null when the
	 * employee must sign and has no account.
	 *
	 * @param HrSignatureRequest $request       The request.
	 * @param bool               $employeeSigns Whether the employee signs too.
	 *
	 * @return list<string>|null
	 */
	private function signerUids(HrSignatureRequest $request, bool $employeeSigns): ?array {
		$employee = $request->employee;
		$administration = ($this->register->findFiltered('hrAdministration', ['administrationId' => (string)($employee['administrationId'] ?? '')])[0] ?? []);
		$signatory = trim((string)($administration['signatoryUserId'] ?? ''));
		$uids = [($signatory === '' ? $request->actingUserId : $signatory)];
		if ($employeeSigns === true) {
			$own = trim((string)($employee['nextcloudUserId'] ?? ''));
			if ($own === '') {
				return null;
			}

			$uids[] = $own;
		}

		return $uids;
	}//end signerUids()
}//end class
