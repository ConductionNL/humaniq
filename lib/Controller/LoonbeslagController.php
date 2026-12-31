<?php

/**
 * Loonbeslag Controller
 *
 * Backs the `LoonbeslagDetail` manifest page actions "Verifiëren en
 * activeren" / "Markeer voldaan" / "Intrekken" (loonbeslag design.md D5):
 * `Loonbeslag.status` carries no `x-openregister-lifecycle` map -- a
 * garnishment order is legally sensitive (it exposes an employee's debt
 * situation, and a wrong floor computation is a labour-law violation), so
 * every transition goes through this guarded controller, the SAME two-gate
 * shape as `PayrollController::mutations()`/`wkrAssess()`: an admin/HR
 * membership check returns 403 BEFORE any ObjectService resolve (an
 * unauthorized caller cannot even probe garnishment existence), then the
 * posted `loonbeslagId` is RBAC-resolved through ObjectService under the
 * caller's ambient RBAC (unknown/unauthorized -> 404, the `calculate()`/
 * `adjust()` no-admin-idor pattern), then a status-precondition check (400
 * on the wrong current status) before the stamped write. `activate()` is the
 * "verification" step named in the feature brief -- a second admin/HR
 * principal confirms the order before any deduction starts.
 *
 * @category Controller
 * @package  OCA\Humaniq\Controller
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
 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Service\CallerContext;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCA\Humaniq\Support\ResolvesObjectServiceThroughCaller;

/**
 * Guarded endpoint that activates/settles/withdraws one Loonbeslag.
 *
 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
 */
class LoonbeslagController extends Controller {

	use ConvertsRowsToArrays;
	use ResolvesObjectServiceThroughCaller;

	/**
	 * @param IRequest $request The request object.
	 * @param SettingsService $settingsService The register-slug source.
	 * @param CallerContext $caller The signed-in caller, their roles, the container and the logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly SettingsService $settingsService,
		private readonly CallerContext $caller,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);

	}//end __construct()

	/**
	 * `POST /api/loonbeslag/activate` -- verify and activate a `concept`
	 * Loonbeslag (`concept` -> `actief`), the second admin/HR principal's
	 * confirmation before any deduction starts.
	 *
	 * @param string|null $loonbeslagId The Loonbeslag id (row-scoped, `@objectId` from the manifest action).
	 *
	 * @return JSONResponse The updated Loonbeslag, 400 on a missing id or non-`concept` status, 403 for a non-admin/HR caller, 404 when it does not resolve.
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 */
	#[NoAdminRequired]
	public function activate(?string $loonbeslagId = null): JSONResponse {
		return $this->transition(
			loonbeslagId: $loonbeslagId,
			step: [
				'from' => 'concept',
				'to' => 'actief',
				'refusal' => 'alleen concept-loonbeslagen kunnen worden geactiveerd',
				'stamp' => static fn (string $uid, string $now): array => ['activatedBy' => $uid, 'activatedAt' => $now],
				'done' => 'Loonbeslag geverifieerd en geactiveerd.',
			]
		);

	}//end activate()

	/**
	 * `POST /api/loonbeslag/settle` -- mark an `actief` Loonbeslag settled
	 * (`actief` -> `voldaan`), the claim satisfied.
	 *
	 * @param string|null $loonbeslagId The Loonbeslag id (row-scoped, `@objectId` from the manifest action).
	 *
	 * @return JSONResponse The updated Loonbeslag, 400 on a missing id or non-`actief` status, 403 for a non-admin/HR caller, 404 when it does not resolve.
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 */
	#[NoAdminRequired]
	public function settle(?string $loonbeslagId = null): JSONResponse {
		return $this->transition(
			loonbeslagId: $loonbeslagId,
			step: [
				'from' => 'actief',
				'to' => 'voldaan',
				'refusal' => 'alleen actieve loonbeslagen kunnen als voldaan worden gemarkeerd',
				'stamp' => static fn (string $uid, string $now): array => ['settledBy' => $uid, 'settledAt' => $now],
				'done' => 'Loonbeslag gemarkeerd als voldaan.',
			]
		);

	}//end settle()

	/**
	 * `POST /api/loonbeslag/withdraw` -- withdraw a `concept` or `actief`
	 * Loonbeslag (terminal `-> ingetrokken`). A non-empty `reason` is
	 * required and stamped as `withdrawnReason`.
	 *
	 * @param string|null $loonbeslagId The Loonbeslag id (row-scoped, `@objectId` from the manifest action).
	 * @param string|null $reason Why the garnishment is being withdrawn.
	 *
	 * @return JSONResponse The updated Loonbeslag, 400 on a missing id/reason or an already-terminal status, 403 for a non-admin/HR caller, 404 when it does not resolve.
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 */
	#[NoAdminRequired]
	public function withdraw(string|null $loonbeslagId = null, string|null $reason = null): JSONResponse {
		if ($this->isAdminOrHr() === false) {
			return new JSONResponse(['error' => 'Alleen HR en beheerders mogen loonbeslagen intrekken.'], Http::STATUS_FORBIDDEN);
		}

		$reason = trim((string)$reason);
		$loonbeslag = $this->withdrawable(loonbeslagId: trim((string)$loonbeslagId), reason: $reason);
		if ($loonbeslag instanceof JSONResponse) {
			return $loonbeslag;
		}

		return $this->savedResponse(loonbeslag: $loonbeslag, change: $this->withdrawal(reason: $reason));
	}//end withdraw()

	/**
	 * The loonbeslag a withdrawal may write, or the 400/404 answer that refuses it.
	 *
	 * @param string $loonbeslagId The trimmed loonbeslag id.
	 * @param string $reason       The trimmed reason.
	 *
	 * @return array<string, mixed>|JSONResponse
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 */
	private function withdrawable(string $loonbeslagId, string $reason): array|JSONResponse {
		$loonbeslag = $this->withdrawInputRefusal(loonbeslagId: $loonbeslagId, reason: $reason) ?? $this->resolveOrNotFound($loonbeslagId);
		if ($loonbeslag instanceof JSONResponse) {
			return $loonbeslag;
		}

		return self::statusRefusal(status: (string)($loonbeslag['status'] ?? '')) ?? $loonbeslag;
	}//end withdrawable()

	/**
	 * The write of a withdrawal: terminal status, who, when and why.
	 *
	 * @param string $reason The trimmed reason.
	 *
	 * @return array{updates: array<string, string>, message: string}
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 */
	private function withdrawal(string $reason): array {
		return [
			'updates' => [
				'status' => 'ingetrokken',
				'withdrawnBy' => $this->currentUserId(),
				'withdrawnAt' => gmdate('Y-m-d\TH:i:s\Z'),
				'withdrawnReason' => $reason,
			],
			'message' => 'Loonbeslag ingetrokken.',
		];
	}//end withdrawal()

	/**
	 * The refusal of a withdrawal from a status that cannot be withdrawn:
	 * only concept and active loonbeslagen can.
	 *
	 * @param string $status The loonbeslag's status.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 */
	private static function statusRefusal(string $status): JSONResponse|null {
		if (in_array($status, ['concept', 'actief'], true) === true) {
			return null;
		}

		return new JSONResponse(
			['error' => 'Loonbeslag heeft status "' . $status . '" — alleen concept- of actieve loonbeslagen kunnen worden ingetrokken.'],
			Http::STATUS_BAD_REQUEST
		);
	}//end statusRefusal()

	/**
	 * The 400 answer for a missing id or reason on a withdrawal, null when both are given.
	 *
	 * @param string $loonbeslagId The trimmed loonbeslag id.
	 * @param string $reason       The trimmed reason.
	 *
	 * @return JSONResponse|null
	 */
	private function withdrawInputRefusal(string $loonbeslagId, string $reason): ?JSONResponse {
		if ($loonbeslagId === '') {
			return new JSONResponse(['error' => 'loonbeslagId is verplicht.'], Http::STATUS_BAD_REQUEST);
		}

		if ($reason === '') {
			return new JSONResponse(['error' => 'reason is verplicht bij het intrekken van een loonbeslag.'], Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end withdrawInputRefusal()

	/**
	 * The shared two-gate transition shape for `activate()`/`settle()`:
	 * admin/HR 403 gate BEFORE resolve, RBAC-resolve-first 404, then the
	 * status-precondition check (400) and the stamped write.
	 *
	 * @param string|null $loonbeslagId The Loonbeslag id.
	 * @param array{from: string, to: string, refusal: string, stamp: callable(string, string): array<string, mixed>, done: string} $step The required current status, the status to write, the human-readable precondition failure reason, the stamp fields as `fn(string $uid, string $nowIso)` and the success message.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 */
	private function transition(string|null $loonbeslagId, array $step): JSONResponse {
		if ($this->isAdminOrHr() === false) {
			return new JSONResponse(['error' => 'Alleen HR en beheerders mogen loonbeslagen wijzigen.'], Http::STATUS_FORBIDDEN);
		}

		$loonbeslag = $this->steppable(loonbeslagId: trim((string)$loonbeslagId), step: $step);
		if ($loonbeslag instanceof JSONResponse) {
			return $loonbeslag;
		}

		$stamp = $step['stamp'];
		$updates = array_merge(['status' => $step['to']], $stamp($this->currentUserId(), gmdate('Y-m-d\TH:i:s\Z')));

		return $this->savedResponse(loonbeslag: $loonbeslag, change: ['updates' => $updates, 'message' => $step['done']]);
	}//end transition()

	/**
	 * The loonbeslag a transition step may write, or the 400/404 answer that refuses it.
	 *
	 * @param string               $loonbeslagId The trimmed loonbeslag id.
	 * @param array<string, mixed> $step         The transition step.
	 *
	 * @return array<string, mixed>|JSONResponse
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 */
	private function steppable(string $loonbeslagId, array $step): array|JSONResponse {
		if ($loonbeslagId === '') {
			return new JSONResponse(['error' => 'loonbeslagId is verplicht.'], Http::STATUS_BAD_REQUEST);
		}

		$loonbeslag = $this->resolveOrNotFound($loonbeslagId);
		if ($loonbeslag instanceof JSONResponse) {
			return $loonbeslag;
		}

		return self::stepRefusal(status: (string)($loonbeslag['status'] ?? ''), step: $step) ?? $loonbeslag;
	}//end steppable()

	/**
	 * Whether the caller may take HR actions: a member of the `humaniq-hr`
	 * group or a Nextcloud administrator (compliance-roles-and-field-access D2).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 * @spec openspec/specs/humaniq-roles-and-field-access/spec.md#REQ-RFA-001
	 */
	private function isAdminOrHr(): bool {
		$uid = $this->caller->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			return false;
		}

		return $this->caller->roles->isHr($uid);
	}//end isAdminOrHr()

	/**
	 * The 400 refusal when the Loonbeslag is not in the step's required status.
	 *
	 * @param string                                  $status The current status.
	 * @param array<string, mixed> $step   The transition step.
	 *
	 * @return JSONResponse|null Null when the status matches.
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 */
	private static function stepRefusal(string $status, array $step): JSONResponse|null {
		if ($status === $step['from']) {
			return null;
		}

		return new JSONResponse(
			['error' => 'Loonbeslag heeft status "' . $status . '" — ' . $step['refusal'] . '.'],
			Http::STATUS_BAD_REQUEST
		);
	}

	/**
	 * Resolve a Loonbeslag under the caller's RBAC, or answer 404.
	 *
	 * No-admin-idor guard (ADR-005 Rule 3): the loonbeslag must resolve
	 * through OpenRegister's ObjectService under the caller's RBAC before
	 * any write; an unresolvable or unauthorized id never reaches it.
	 *
	 * @param string $loonbeslagId The Loonbeslag id.
	 *
	 * @return array<string, mixed>|JSONResponse The Loonbeslag, or the 404 response.
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 */
	private function resolveOrNotFound(string $loonbeslagId): array|JSONResponse {
		$loonbeslag = $this->authorizeLoonbeslag($loonbeslagId);
		if ($loonbeslag === null) {
			return new JSONResponse(['error' => 'Loonbeslag niet gevonden.'], Http::STATUS_NOT_FOUND);
		}

		return $loonbeslag;
	}

	/**
	 * Write the updates onto the Loonbeslag and answer the ok response.
	 *
	 * @param array<string, mixed> $loonbeslag The resolved Loonbeslag.
	 * @param array{updates: array<string, mixed>, message: string} $change The fields to write and the success message.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 */
	private function savedResponse(array $loonbeslag, array $change): JSONResponse {
		$saved = $this->save($loonbeslag, $change['updates']);

		return new JSONResponse(['status' => 'ok', 'message' => $change['message'], 'loonbeslag' => $saved]);
	}

	/**
	 * The current caller's Nextcloud user id, or '' when there is none.
	 *
	 * @return string
	 */
	private function currentUserId(): string {
		return (string)($this->caller->userSession->getUser()?->getUID() ?? '');
	}//end currentUserId()

	/**
	 * Merge the stamped fields onto the loonbeslag and save it in place
	 * (upsert keyed on its own id -- never a second record).
	 *
	 * @param array<string, mixed> $loonbeslag The current Loonbeslag.
	 * @param array<string, mixed> $updates Fields to merge over it.
	 *
	 * @return array<string, mixed> The saved object.
	 */
	private function save(array $loonbeslag, array $updates): array {
		$id = $this->idOf($loonbeslag);

		$object = array_merge($loonbeslag, $updates);
		unset($object['@self']);

		$target = new ObjectFindTarget(register: $this->settingsService->getRegisterSlug(), schema: 'Loonbeslag');
		$saved  = $this->objectService()->saveObject(object: $object, options: new ObjectSaveOptions(target: $target, uuid: $id === '' ? null : $id));

		return $this->toArray($saved);
	}//end save()

	/**
	 * Resolve the posted loonbeslagId through OpenRegister's ObjectService
	 * under the caller's ambient RBAC (default $_rbac=true) -- the
	 * no-admin-idor guard (the `PayrollController::authorizeAdjustment()`
	 * precedent). Returns null when the loonbeslag does not exist OR the
	 * caller's RBAC denies it (both collapse to the same 404 so existence is
	 * never leaked).
	 *
	 * @param string $loonbeslagId The Loonbeslag id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/loonbeslag/spec.md#REQ-BESLAG-006
	 */
	private function authorizeLoonbeslag(string $loonbeslagId): ?array {
		try {
			$loonbeslag = $this->objectService()->find(
				id: $loonbeslagId,
				options: new ObjectFindOptions(
					register: $this->settingsService->getRegisterSlug(),
					schema: 'Loonbeslag'
				)
			);
		} catch (\Throwable $e) {
			// The id is caller input and the exception text can carry row
			// content, so neither is logged: only the exception class.
			$this->caller->logger->warning(
				'LoonbeslagController: a loonbeslag lookup failed and is answered as not found.',
				['exceptionClass' => $e::class]
			);
			return null;
		}

		if ($loonbeslag === null) {
			return null;
		}

		return $this->toArray($loonbeslag);
	}//end authorizeLoonbeslag()

	/**
	 * The object id of a row, falling back to `@self.id`.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private function idOf(array $row): string {
		return (string)($row['id'] ?? $row['@self']['id'] ?? '');
	}//end idOf()
}//end class
