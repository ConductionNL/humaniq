<?php

/**
 * Unit tests for OfferSignatureSync.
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
 * @spec openspec/specs/offer-esign/spec.md#REQ-OFFR-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\FilinqSigningGateway;
use OCA\Humaniq\Service\OfferApplicationRepository;
use OCA\Humaniq\Service\OfferLetterService;
use OCA\Humaniq\Service\OfferSignatureSync;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The poll reads the signing-request status onto the Application and nothing else.
 *
 * @spec openspec/specs/offer-esign/spec.md#REQ-OFFR-006
 */
class OfferSignatureSyncTest extends TestCase {

	/**
	 * @var FilinqSigningGateway&MockObject
	 */
	private FilinqSigningGateway $signing;

	/**
	 * @var OfferLetterService&MockObject
	 */
	private OfferLetterService $letters;

	/**
	 * @var OfferApplicationRepository&MockObject
	 */
	private OfferApplicationRepository $applications;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Fresh doubles; docudesk is available unless a test says otherwise.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->signing = $this->createMock(FilinqSigningGateway::class);
		$this->letters = $this->createMock(OfferLetterService::class);
		$this->applications = $this->createMock(OfferApplicationRepository::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->signing->method('available')->willReturn(true);
		$this->letters->method('available')->willReturn(true);
	}//end setUp()

	/**
	 * The poll under test over the doubles.
	 *
	 * @return OfferSignatureSync
	 */
	private function sync(): OfferSignatureSync {
		return new OfferSignatureSync($this->signing, $this->letters, $this->applications, $this->logger);
	}//end sync()

	/**
	 * An Application awaiting a signature.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed>
	 */
	private function application(array $overrides = []): array {
		return array_merge(['id' => 'app-1', 'offerSigningRequestId' => 'req-1', 'offerSigningStatus' => 'PENDING'], $overrides);
	}//end application()

	/**
	 * An explicit id that is not found is a usage error.
	 *
	 * @return void
	 */
	public function testAnExplicitIdThatIsNotFoundIsAUsageError(): void {
		$this->applications->method('find')->willReturn(null);

		$outcomes = $this->sync()->sync(' missing ');

		$this->assertCount(1, $outcomes);
		$this->assertSame('usage-error', $outcomes[0]['status']);
		$this->assertSame('missing', $outcomes[0]['applicationId']);
	}//end testAnExplicitIdThatIsNotFoundIsAUsageError()

	/**
	 * The default scope polls only pending or in-progress Applications that have a request id.
	 *
	 * @return void
	 */
	public function testTheDefaultScopePollsOnlyApplicationsAwaitingASignature(): void {
		$this->applications->method('loadAll')->willReturn(
			[
				$this->application(['id' => 'a']),
				$this->application(['id' => 'b', 'offerSigningStatus' => 'IN_PROGRESS', 'offerSigningRequestId' => 'req-2']),
				$this->application(['id' => 'c', 'offerSigningStatus' => 'COMPLETED']),
				$this->application(['id' => 'd', 'offerSigningRequestId' => '']),
			]
		);
		$this->signing->expects($this->exactly(2))->method('read')->willReturn(['status' => 'PENDING']);
		$this->applications->method('save')->willReturnArgument(0);

		$outcomes = $this->sync()->sync(null);

		$this->assertSame(['a', 'b'], array_column($outcomes, 'applicationId'));
	}//end testTheDefaultScopePollsOnlyApplicationsAwaitingASignature()

	/**
	 * Without docudesk every target is skipped and nothing is read or saved.
	 *
	 * @return void
	 */
	public function testWithoutDocudeskEveryTargetIsSkipped(): void {
		$this->signing = $this->createMock(FilinqSigningGateway::class);
		$this->signing->method('available')->willReturn(false);
		$this->applications->method('loadAll')->willReturn([$this->application()]);
		$this->signing->expects($this->never())->method('read');
		$this->applications->expects($this->never())->method('save');

		$outcomes = $this->sync()->sync(null);

		$this->assertSame('skipped-no-docudesk', $outcomes[0]['status']);
	}//end testWithoutDocudeskEveryTargetIsSkipped()

	/**
	 * A read that throws is logged, reported as not found, and saves nothing.
	 *
	 * @return void
	 */
	public function testAReadThatThrowsIsLoggedAndSavesNothing(): void {
		$this->applications->method('find')->willReturn($this->application());
		$this->signing->method('read')->willThrowException(new \RuntimeException('boom'));
		$this->logger->expects($this->once())->method('info');
		$this->applications->expects($this->never())->method('save');

		$outcomes = $this->sync()->sync('app-1');

		$this->assertSame('not-found', $outcomes[0]['status']);
	}//end testAReadThatThrowsIsLoggedAndSavesNothing()

	/**
	 * A request that cannot be read, or has no status, leaves the status unchanged.
	 *
	 * @return void
	 */
	public function testAMissingRequestOrAnEmptyStatusChangesNothing(): void {
		$this->applications->method('find')->willReturn($this->application());
		$this->signing->method('read')->willReturnOnConsecutiveCalls(null, ['status' => '']);
		$this->applications->expects($this->never())->method('save');

		$sync = $this->sync();

		$this->assertSame('not-found', $sync->sync('app-1')[0]['status']);
		$this->assertSame('not-found', $sync->sync('app-1')[0]['status']);
	}//end testAMissingRequestOrAnEmptyStatusChangesNothing()

	/**
	 * A read status is saved onto offerSigningStatus alone.
	 *
	 * @return void
	 */
	public function testAReadStatusIsSavedOntoTheApplication(): void {
		$application = $this->application();
		$this->applications->method('find')->willReturn($application);
		$this->signing->method('read')->willReturn(['status' => 'COMPLETED']);
		$this->applications->expects($this->once())->method('save')
			->with($application, ['offerSigningStatus' => 'COMPLETED'])
			->willReturn(array_merge($application, ['offerSigningStatus' => 'COMPLETED']));

		$outcome = $this->sync()->sync('app-1')[0];

		$this->assertSame('synced', $outcome['status']);
		$this->assertSame('COMPLETED', $outcome['offerSigningStatus']);
	}//end testAReadStatusIsSavedOntoTheApplication()

	/**
	 * An Application with no request id has nothing to synchronise.
	 *
	 * @return void
	 */
	public function testAnApplicationWithoutARequestIdHasNothingToSync(): void {
		$this->applications->method('find')->willReturn($this->application(['offerSigningRequestId' => ' ']));
		$this->signing->expects($this->never())->method('read');

		$this->assertSame('usage-error', $this->sync()->sync('app-1')[0]['status']);
	}//end testAnApplicationWithoutARequestIdHasNothingToSync()

}//end class
