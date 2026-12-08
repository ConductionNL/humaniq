<?php

/**
 * Unit tests for ReferralService.
 *
 * @category Test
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
 *
 * @spec openspec/specs/candidate-assessment/spec.md#REQ-CAS-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\Humaniq\Service\ReferralService;
use PHPUnit\Framework\TestCase;

/**
 * Referral refusals and status following.
 *
 * @covers \OCA\Humaniq\Service\ReferralService
 */
final class ReferralServiceTest extends TestCase {

	/**
	 * A consented referral without a vacancy is refused without a lookup.
	 *
	 * @return void
	 */
	public function testAReferralWithoutAVacancyIsRefused(): void {
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->expects(self::never())->method('findObjectData');

		self::assertSame('Only a published vacancy takes referrals.', (new ReferralService($gateway))->refusal(['candidateConsented' => true, 'vacancyId' => ' ']));
	}//end testAReferralWithoutAVacancyIsRefused()

	/**
	 * Only referrals with an id whose status differs follow the application.
	 *
	 * @return void
	 */
	public function testOnlyAChangedReferralFollowsTheApplication(): void {
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->method('findFiltered')->with('Referral', ['applicationId' => 'app-1'])->willReturn(
			[
				['candidateName' => 'no id', 'status' => 'nieuw'],
				['id' => 'ref-same', 'status' => 'gesprek'],
				['id' => 'ref-old', 'status' => 'nieuw', 'candidateName' => 'Sanne'],
			]
		);
		$gateway->expects(self::once())->method('save')
			->with(['status' => 'gesprek', 'candidateName' => 'Sanne'], 'Referral', 'ref-old')
			->willReturn(new \stdClass());

		(new ReferralService($gateway))->followStatus('app-1', 'gesprek');
	}//end testOnlyAChangedReferralFollowsTheApplication()
}//end class
