<?php

/**
 * Unit tests for FilinqSigningGateway.
 *
 * The probe that reports filinq unavailable when its signing service does not
 * resolve, and the fail-soft cancel.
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
 * @spec openspec/specs/hr-document-signing/spec.md#REQ-HDS-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\FilinqSigningGateway;
use OCA\Humaniq\Service\OfferSigningRecoveryService;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Probe and cancel.
 */
#[CoversClass(\OCA\Humaniq\Service\FilinqSigningGateway::class)]
#[UsesClass(\OCA\Humaniq\Support\FleetAppId::class)]
class FilinqSigningGatewayTest extends TestCase {

	/**
	 * The gateway over the given services, with filinq installed.
	 *
	 * @param array<string, object> $services The container's services.
	 * @param LoggerInterface|null  $logger   The logger, a plain mock when null.
	 *
	 * @return FilinqSigningGateway
	 */
	private function gateway(array $services, ?LoggerInterface $logger = null): FilinqSigningGateway {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $app === 'filinq');

		return new FilinqSigningGateway(
			container: new FakeContainer($services),
			appManager: $apps,
			recovery: $this->createMock(OfferSigningRecoveryService::class),
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}//end gateway()

	/**
	 * Installed but without a resolvable signing service is not available;
	 * with one it is.
	 *
	 * @return void
	 */
	public function testInstalledWithoutASigningServiceIsNotAvailable(): void {
		$this->assertFalse($this->gateway([])->available());
		$this->assertTrue($this->gateway(['OCA\Filinq\Service\SigningService' => new \stdClass()])->available());
	}//end testInstalledWithoutASigningServiceIsNotAvailable()

	/**
	 * A cancel that filinq refuses is logged at info and never thrown.
	 *
	 * @return void
	 */
	public function testAFailingCancelIsLoggedAndSwallowed(): void {
		$signing = new class {
			/**
			 * @var array<int, string>
			 */
			public array $cancelled = [];

			/**
			 * @param string $requestId The request.
			 *
			 * @return void
			 */
			public function cancelRequest(string $requestId): void {
				$this->cancelled[] = $requestId;
				throw new \RuntimeException('already signed');
			}//end cancelRequest()
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')
			->with('FilinqSigningGateway: kon signing-request req-9 niet annuleren (wordt genegeerd): already signed');

		$this->gateway(['OCA\Filinq\Service\SigningService' => $signing], $logger)->cancel('req-9');

		$this->assertSame(['req-9'], $signing->cancelled);
	}//end testAFailingCancelIsLoggedAndSwallowed()
}//end class
