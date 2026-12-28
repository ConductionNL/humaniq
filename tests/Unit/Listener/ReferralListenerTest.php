<?php

/**
 * Unit tests for ReferralListener.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Listener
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

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Kernel\Contracts\ReferralServiceInterface;
use OCA\Humaniq\Listener\ReferralListener;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\OrgLookupInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Humaniq's own writes and failures after a save.
 */
#[CoversClass(\OCA\Humaniq\Listener\ReferralListener::class)]
#[UsesClass(\OCA\Humaniq\Service\InternalWriteMarker::class)]
final class ReferralListenerTest extends TestCase {

	/**
	 * A referral entity.
	 *
	 * @return ObjectEntity
	 */
	private static function referral(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('ref-1');
		$entity->setSchema('referral');
		$entity->setObject(['vacancyId' => 'vac-1', 'candidateName' => 'Sanne']);
		return $entity;
	}//end referral()

	/**
	 * Humaniq's own write of a referral is neither checked nor stamped.
	 *
	 * @return void
	 */
	public function testAnInternalWriteIsIgnored(): void {
		$referrals = $this->createMock(ReferralServiceInterface::class);
		$referrals->expects(self::never())->method('refusal');
		$referrals->expects(self::never())->method('stamp');
		$gateway = $this->createMock(OrgLookupInterface::class);
		$gateway->expects(self::never())->method('resolveSchemaSlug');
		$marker   = new InternalWriteMarker();
		$listener = new ReferralListener($referrals, $gateway, $this->createMock(IUserSession::class), $marker, $this->createMock(LoggerInterface::class));
		$event    = new ObjectCreatingEvent(self::referral());

		$marker->runInternal(static fn () => $listener->handle($event));

		self::assertSame([], $event->getModifiedData());
		self::assertFalse($event->isPropagationStopped());
	}//end testAnInternalWriteIsIgnored()

	/**
	 * A referral whose application cannot be created is logged, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingApplicationIsLogged(): void {
		$referrals = $this->createMock(ReferralServiceInterface::class);
		$referrals->expects(self::once())->method('createApplication')
			->with(['vacancyId' => 'vac-1', 'candidateName' => 'Sanne'], 'ref-1')
			->willThrowException(new \RuntimeException('register offline'));
		$gateway = $this->createMock(OrgLookupInterface::class);
		$gateway->method('resolveSchemaSlug')->willReturn('Referral');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'humaniq: a referral could not create or follow its application',
			['exception' => 'register offline']
		);
		$listener = new ReferralListener($referrals, $gateway, $this->createMock(IUserSession::class), new InternalWriteMarker(), $logger);

		$listener->handle(new ObjectCreatedEvent(self::referral()));
	}//end testAFailingApplicationIsLogged()
}//end class
