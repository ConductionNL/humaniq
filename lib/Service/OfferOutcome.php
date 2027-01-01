<?php

/**
 * Offer Outcome
 *
 * The outcome of one offer signing step for one Application, as returned by
 * OfferEsignService::requestSignature() and OfferSignatureSync::sync().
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
 * @spec openspec/specs/offer-esign/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * The status and message of one offer signing step for one Application.
 *
 * @spec openspec/specs/offer-esign/spec.md
 */
final class OfferOutcome {

	/**
	 * Constructor.
	 *
	 * @param string $applicationId The Application id.
	 * @param string $status        The outcome status (a leaf-local verb, distinct from Application.status).
	 * @param string $message       A human-readable outcome message.
	 *
	 * @spec openspec/specs/offer-esign/spec.md#REQ-OFFR-006
	 */
	public function __construct(
		public readonly string $applicationId,
		public readonly string $status,
		public readonly string $message,
	) {
	}//end __construct()

	/**
	 * The outcome array, with the signing fields of the Application when known.
	 *
	 * @param array<string, mixed>|null $application The (post-write) Application, if any.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/offer-esign/spec.md#REQ-OFFR-006
	 */
	public function toArray(?array $application): array {
		return [
			'applicationId' => $this->applicationId,
			'status' => $this->status,
			'message' => $this->message,
			'offerLetterFileId' => $application['offerLetterFileId'] ?? null,
			'offerSigningRequestId' => $application['offerSigningRequestId'] ?? null,
			'offerSigningStatus' => $application['offerSigningStatus'] ?? null,
		];
	}//end toArray()
}//end class
