<?php

/**
 * Tests for ChecksShillinqAvailability.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Support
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
 * @spec exclude helper trait, no behavioural spec surface.
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use OCA\Humaniq\Support\ChecksShillinqAvailability;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for ChecksShillinqAvailability.
 */
#[CoversTrait(ChecksShillinqAvailability::class)]
class ChecksShillinqAvailabilityTest extends TestCase {

	/**
	 * A host of the trait with the given app state and lookup behaviour.
	 *
	 * @param bool $installed Whether shillinq is installed.
	 * @param bool $failing   Whether the schema lookup throws.
	 *
	 * @return object
	 */
	private function host(bool $installed, bool $failing): object {
		$appManager = $this->createStub(IAppManager::class);
		$appManager->method('isInstalled')->willReturn($installed);

		$service = new class ($failing) {
			/**
			 * Number of schema lookups made.
			 *
			 * @var integer
			 */
			public int $lookups = 0;

			/**
			 * Keep the failure flag.
			 *
			 * @param bool $failing Whether findAll throws.
			 */
			public function __construct(private bool $failing) {
			}//end __construct()

			/**
			 * Chain step.
			 *
			 * @param mixed $value Ignored.
			 *
			 * @return static
			 */
			public function setRegister(mixed $value): static {
				return $this;
			}//end setRegister()

			/**
			 * Chain step.
			 *
			 * @param mixed $value Ignored.
			 *
			 * @return static
			 */
			public function setSchema(mixed $value): static {
				return $this;
			}//end setSchema()

			/**
			 * Answer, or throw when failing.
			 *
			 * @param array<string, mixed> $query Ignored.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $query): array {
				$this->lookups++;
				if ($this->failing === true) {
					throw new RuntimeException('no schema');
				}

				return [];
			}//end findAll()
		};

		return new class ($appManager, $service) {
			use ChecksShillinqAvailability;

			private const SHILLINQ_APP_ID   = 'shillinq';
			private const SHILLINQ_REGISTER = 'shillinq';
			private const SHILLINQ_SCHEMA   = 'journalEntry';

			/**
			 * Keep the collaborators.
			 *
			 * @param IAppManager $appManager The app manager.
			 * @param object      $service    The object service.
			 */
			public function __construct(public IAppManager $appManager, public object $service) {
			}//end __construct()

			/**
			 * The object service.
			 *
			 * @return object
			 */
			private function objectService(): object {
				return $this->service;
			}//end objectService()

			/**
			 * Public door to the trait method.
			 *
			 * @return bool
			 */
			public function run(): bool {
				return $this->shillinqAvailable();
			}//end run()
		};
	}//end host()

	/**
	 * Installed with a resolving schema is available.
	 *
	 * @return void
	 */
	public function testInstalledAndResolvingIsAvailable(): void {
		$host = $this->host(true, false);
		$this->assertTrue($host->run());
		$this->assertSame(1, $host->service->lookups);
	}//end testInstalledAndResolvingIsAvailable()

	/**
	 * A missing app is unavailable and the schema is never read.
	 *
	 * @return void
	 */
	public function testNotInstalledIsUnavailableWithoutLookup(): void {
		$host = $this->host(false, false);
		$this->assertFalse($host->run());
		$this->assertSame(0, $host->service->lookups);
	}//end testNotInstalledIsUnavailableWithoutLookup()

	/**
	 * An installed app whose schema fails to resolve is unavailable.
	 *
	 * @return void
	 */
	public function testFailingLookupIsUnavailable(): void {
		$this->assertFalse($this->host(true, true)->run());
	}//end testFailingLookupIsUnavailable()
}//end class
