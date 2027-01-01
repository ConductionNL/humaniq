<?php

/**
 * Offer Signature Sync
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The read-only poll of the docudesk signing-request status onto
 * `Application.offerSigningStatus` (offer-esign REQ-OFFR-006), split out of
 * `OfferEsignService`, which requests the signature.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/offer-esign/spec.md#REQ-OFFR-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use Psr\Log\LoggerInterface;

/**
 * Polls the signing-request status of offered Applications, never writing `Application.status`.
 *
 * @spec openspec/specs/offer-esign/spec.md#REQ-OFFR-006
 */
class OfferSignatureSync {

	private const ACTIVE_SIGNING_STATUSES = ['PENDING', 'IN_PROGRESS'];

	/**
	 * @param FilinqSigningGateway       $signing      The signing gateway.
	 * @param OfferLetterService         $letterService The offer-letter service (availability only).
	 * @param OfferApplicationRepository $applications The Application rows.
	 * @param LoggerInterface            $logger       Logger.
	 */
	public function __construct(
		private readonly FilinqSigningGateway $signing,
		private readonly OfferLetterService $letterService,
		private readonly OfferApplicationRepository $applications,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Read-only poll of the docudesk signing-request status onto
	 * `Application.offerSigningStatus`. NEVER writes `Application.status` or
	 * invokes the `aannemen` transition (design.md D7, REQ-OFFR-006) --
	 * observing `COMPLETED` here is informational only. `getRequest()`
	 * carries no session guard, so this is genuinely CLI-safe (design.md D5
	 * point 3), unlike `requestSignature()`.
	 *
	 * @param string|null $applicationId One Application id, or null for the default scope: every Application whose `offerSigningRequestId` is set and `offerSigningStatus` is PENDING/IN_PROGRESS.
	 *
	 * @return array<int, array<string, mixed>> One outcome per polled Application.
	 *
	 * @spec openspec/specs/offer-esign/spec.md#REQ-OFFR-006
	 */
	public function sync(string|null $applicationId = null): array {
		$applicationId = ($applicationId !== null && trim($applicationId) !== '') ? trim($applicationId) : null;

		$targets = $this->resolveSyncTargets($applicationId);
		if (is_array($targets) === false) {
			// Explicit id given but not found.
			return [(new OfferOutcome(applicationId: (string)$applicationId, status: 'usage-error', message: 'Application niet gevonden: ' . $applicationId))->toArray(application: null)];
		}

		if ($this->docudeskAvailable() === false) {
			$message = 'Docudesk is niet beschikbaar; status kan niet worden gesynchroniseerd.';
			return array_map(fn (array $app): array => (new OfferOutcome(applicationId: (string)($app['id'] ?? $app['@self']['id'] ?? ''), status: 'skipped-no-docudesk', message: $message))->toArray(application: $app), array_values($targets));
		}

		return array_map(fn (array $application): array => $this->syncOne($application), array_values($targets));
	}//end sync()

	/**
	 * Resolve the Application(s) `sync()` polls.
	 *
	 * @param string|null $applicationId One Application id, or null for the default scope.
	 *
	 * @return array<int, array<string, mixed>>|false The target rows, or false when an explicit id does not resolve.
	 */
	private function resolveSyncTargets(string|null $applicationId): array|false {
		if ($applicationId !== null) {
			$application = $this->applications->find($applicationId);
			return $application === null ? false : [$application];
		}

		$targets = [];
		foreach ($this->applications->loadAll() as $application) {
			if (self::awaitsSignature(application: $application) === true) {
				$targets[] = $application;
			}
		}

		return $targets;
	}//end resolveSyncTargets()

	/**
	 * Whether an Application has a signing request that is still active.
	 *
	 * @param array<string, mixed> $application The Application.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/offer-esign/spec.md
	 */
	private static function awaitsSignature(array $application): bool {
		$requestId = trim((string)($application['offerSigningRequestId'] ?? ''));
		$signingStatus = (string)($application['offerSigningStatus'] ?? '');
		return $requestId !== '' && in_array($signingStatus, self::ACTIVE_SIGNING_STATUSES, true) === true;
	}//end awaitsSignature()

	/**
	 * Poll one Application's signing request and reflect its status.
	 *
	 * @param array<string, mixed> $application The Application to sync.
	 *
	 * @return array<string, mixed>
	 */
	private function syncOne(array $application): array {
		$appId = (string)($application['id'] ?? $application['@self']['id'] ?? '');
		$requestId = trim((string)($application['offerSigningRequestId'] ?? ''));

		if ($requestId === '') {
			return (new OfferOutcome(applicationId: $appId, status: 'usage-error', message: 'Application heeft geen offerSigningRequestId; niets te synchroniseren.'))->toArray(application: $application);
		}

		try {
			$request = $this->signing->read($requestId);
		} catch (\Throwable $e) {
			return $this->readFailed(appId: $appId, application: $application, requestId: $requestId, error: $e);
		}

		if ($request === null) {
			return (new OfferOutcome(applicationId: $appId, status: 'not-found', message: 'Signing-request niet toegankelijk: ' . $requestId . '; status blijft ongewijzigd.'))->toArray(application: $application);
		}

		return $this->applyStatus(appId: $appId, application: $application, status: (string)($request['status'] ?? ''));
	}//end syncOne()

	/**
	 * Store the status of the signing request on the application.
	 *
	 * @param string               $appId       The application id.
	 * @param array<string, mixed> $application The application.
	 * @param string               $status      The status the signing request reports.
	 *
	 * @return array<string, mixed>
	 */
	private function applyStatus(string $appId, array $application, string $status): array {
		if ($status === '') {
			return (new OfferOutcome(applicationId: $appId, status: 'not-found', message: 'Signing-request bevat geen status; status blijft ongewijzigd.'))->toArray(application: $application);
		}

		$updated = $this->applications->save($application, ['offerSigningStatus' => $status]);

		return (new OfferOutcome(applicationId: $appId, status: 'synced', message: 'offerSigningStatus bijgewerkt naar ' . $status . '.'))->toArray(application: $updated);
	}//end applyStatus()

	/**
	 * Report a signing request that could not be read, leaving the application unchanged.
	 *
	 * Not-found (or any other read failure) is logged rather than thrown (REQ-OFFR-006).
	 *
	 * @param string               $appId       The application id.
	 * @param array<string, mixed> $application The application.
	 * @param string               $requestId   The signing request id.
	 * @param \Throwable           $error       The read failure.
	 *
	 * @return array<string, mixed>
	 */
	private function readFailed(string $appId, array $application, string $requestId, \Throwable $error): array {
		$this->logger->info('OfferSignatureSync: kon signing-request ' . $requestId . ' niet ophalen (status blijft ongewijzigd): ' . $error->getMessage());

		return (new OfferOutcome(applicationId: $appId, status: 'not-found', message: 'Signing-request niet gevonden: ' . $requestId . '; status blijft ongewijzigd.'))->toArray(application: $application);
	}//end readFailed()

	/**
	 * Docudesk can sign and render letters.
	 *
	 * @return bool
	 */
	private function docudeskAvailable(): bool {
		return $this->signing->available() === true && $this->letterService->available() === true;
	}//end docudeskAvailable()

}//end class
