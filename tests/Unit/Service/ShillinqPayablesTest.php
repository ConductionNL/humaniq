<?php

/**
 * Unit tests for ShillinqPayables.
 *
 * The duck-typed probe of shillinq, the read that never fails the caller, and
 * the row shapes an ObjectService can hand back.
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Service\ShillinqPayables;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Probe, failing reads and row shapes.
 */
#[CoversClass(\OCA\Humaniq\Service\ShillinqPayables::class)]
class ShillinqPayablesTest extends TestCase {

	/**
	 * A payables helper over an ObjectService whose findAll() throws.
	 *
	 * @param LoggerInterface|null $logger The logger, a plain mock when null.
	 *
	 * @return ShillinqPayables
	 */
	private function failingPayables(?LoggerInterface $logger = null): ShillinqPayables {
		$objects = new class {
			/**
			 * @param string $register The register.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}//end setRegister()

			/**
			 * @param string $schema The schema.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				return $this;
			}//end setSchema()

			/**
			 * @param array<string, mixed> $options The query.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $options = []): array {
				throw new \RuntimeException('register shillinq not found');
			}//end findAll()
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn(true);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		return new ShillinqPayables($container, $apps, $settings, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end failingPayables()

	/**
	 * Shillinq installed but its payables unreadable is not available.
	 *
	 * @return void
	 */
	public function testAnUnreadableShillinqIsNotAvailable(): void {
		$this->assertFalse($this->failingPayables()->available());
	}//end testAnUnreadableShillinqIsNotAvailable()

	/**
	 * A failing read is logged and reads as no rows, so no payee is known.
	 *
	 * @return void
	 */
	public function testAFailingReadIsLoggedAndKnowsNoPayee(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('ShillinqPayables: could not read shillinq Payee: register shillinq not found');

		$this->assertFalse($this->failingPayables($logger)->hasPayee('payee-1'));
	}//end testAFailingReadIsLoggedAndKnowsNoPayee()

	/**
	 * An entity without an id in its data takes its uuid; an entity with one
	 * keeps it; anything else is an empty row.
	 *
	 * @return void
	 */
	public function testToArrayFillsTheIdFromTheUuidOnlyWhenMissing(): void {
		$entity = static fn (array $data): object => new class($data) {
			/**
			 * @param array<string, mixed> $data The object data.
			 */
			public function __construct(private array $data) {
			}//end __construct()

			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->data;
			}//end getObject()

			/**
			 * @return string
			 */
			public function getUuid(): string {
				return 'uuid-1';
			}//end getUuid()
		};
		$payables = $this->failingPayables();

		$this->assertSame(['amount' => 5, 'id' => 'uuid-1'], $payables->toArray($entity(['amount' => 5])));
		$this->assertSame(['@self' => ['id' => 'own']], $payables->toArray($entity(['@self' => ['id' => 'own']])));
		$this->assertSame([], $payables->toArray('not a row'));
		$this->assertSame([], $payables->toArray(new \stdClass()));
	}//end testToArrayFillsTheIdFromTheUuidOnlyWhenMissing()
}//end class
