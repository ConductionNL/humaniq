<?php

/**
 * OfferOutcome: the outcome of one offer signing step for one Application.
 *
 * @category Tests
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\OfferOutcome;
use PHPUnit\Framework\TestCase;

/**
 * The outcome array carries the step's own fields and the signing fields of the
 * Application when one is known.
 *
 * @spec openspec/specs/offer-esign/spec.md#REQ-OFFR-006
 */
class OfferOutcomeTest extends TestCase {

	/**
	 * With no Application the signing fields are null.
	 *
	 * @return void
	 */
	public function testToArrayWithoutApplicationNullsTheSigningFields(): void {
		$outcome = new OfferOutcome(applicationId: 'app-1', status: 'skipped', message: 'Nothing to sign.');

		$this->assertSame(
			[
				'applicationId' => 'app-1',
				'status' => 'skipped',
				'message' => 'Nothing to sign.',
				'offerLetterFileId' => null,
				'offerSigningRequestId' => null,
				'offerSigningStatus' => null,
			],
			$outcome->toArray(application: null)
		);
	}//end testToArrayWithoutApplicationNullsTheSigningFields()

	/**
	 * With an Application the signing fields are copied from it.
	 *
	 * @return void
	 */
	public function testToArrayCopiesTheSigningFieldsOfTheApplication(): void {
		$outcome     = new OfferOutcome(applicationId: 'app-2', status: 'requested', message: 'Sent.');
		$application = [
			'offerLetterFileId' => 42,
			'offerSigningRequestId' => 'req-9',
			'offerSigningStatus' => 'pending',
			'other' => 'ignored',
		];

		$result = $outcome->toArray(application: $application);

		$this->assertSame(42, $result['offerLetterFileId']);
		$this->assertSame('req-9', $result['offerSigningRequestId']);
		$this->assertSame('pending', $result['offerSigningStatus']);
		$this->assertSame('requested', $result['status']);
		$this->assertArrayNotHasKey('other', $result);
	}//end testToArrayCopiesTheSigningFieldsOfTheApplication()

	/**
	 * An Application missing a signing field leaves that field null.
	 *
	 * @return void
	 */
	public function testMissingSigningFieldIsNull(): void {
		$outcome = new OfferOutcome(applicationId: 'app-3', status: 'failed', message: 'No letter.');

		$result = $outcome->toArray(application: ['offerSigningStatus' => 'failed']);

		$this->assertNull($result['offerLetterFileId']);
		$this->assertNull($result['offerSigningRequestId']);
		$this->assertSame('failed', $result['offerSigningStatus']);
	}//end testMissingSigningFieldIsNull()
}//end class
