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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Referral refusals and status following.
 */
#[CoversClass(\OCA\Humaniq\Service\ReferralService::class)]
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

	/**
	 * A referral turns into one application whose payload is pinned, empty values left out.
	 *
	 * @return void
	 */
	public function testAReferralBecomesAnApplication(): void {
		$saved   = [];
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->method('findObjectData')->willReturnCallback(
			static fn (string $uuid, string $schema): ?array => ($schema === 'Vacancy' ? ['administrationId' => 'adm-1'] : ['id' => 'ref-1', 'status' => 'nieuw'])
		);
		$gateway->method('save')->willReturnCallback(
			function (array $payload, string $schema, ?string $uuid = null) use (&$saved): object {
				$saved[$schema] = $payload;
				return new class() {
					/**
					 * The saved object's uuid.
					 *
					 * @return string
					 */
					public function getUuid(): string {
						return 'app-9';
					}//end getUuid()
				};
			}
		);
		$referral = ['vacancyId' => 'vac-1', 'candidateName' => 'Sanne', 'email' => 's@x.nl', 'phone' => '', 'referrerUserId' => 'u1'];

		$id = (new ReferralService($gateway))->createApplication($referral, 'ref-1');

		self::assertSame('app-9', $id);
		self::assertSame(
			[
				'vacancyId' => 'vac-1',
				'candidateName' => 'Sanne',
				'email' => 's@x.nl',
				'status' => 'nieuw',
				'talentPoolOptIn' => false,
				'source' => 'referral',
				'referredByUserId' => 'u1',
				'candidateConsented' => true,
				'administrationId' => 'adm-1',
			],
			$saved['job-application']
		);
		self::assertSame('app-9', $saved['Referral']['applicationId']);
	}//end testAReferralBecomesAnApplication()

	/**
	 * A referral that already names its application is not turned into a second one.
	 *
	 * @return void
	 */
	public function testAReferralWithAnApplicationIsLeftAlone(): void {
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->expects(self::never())->method('save');

		self::assertSame('app-1', (new ReferralService($gateway))->createApplication(['applicationId' => ' app-1 '], 'ref-1'));
	}//end testAReferralWithAnApplicationIsLeftAlone()
}//end class
