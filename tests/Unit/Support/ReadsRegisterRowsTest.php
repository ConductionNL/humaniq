<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The register read trait: the register slug comes from the settings, and a
 * load asks for the register's rows capped at 10000 per type.
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Support\ReadsRegisterRows;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Read-only register access.
 */
#[CoversTrait(\OCA\Humaniq\Support\ReadsRegisterRows::class)]
class ReadsRegisterRowsTest extends TestCase {

	/**
	 * A load reads from the register named by the settings and asks for at
	 * most 10000 rows of the schema.
	 *
	 * @return void
	 */
	public function testALoadReadsTheSettingsRegisterCappedAtTenThousand(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->expects($this->once())->method('getRegisterSlug')->willReturn('hrmq');

		$objects = new class {
			/** @var array<string, mixed> */
			public array $seen = [];

			public function setRegister(string $register): self {
				$this->seen['register'] = $register;
				return $this;
			}

			public function setSchema(string $schema): self {
				$this->seen['schema'] = $schema;
				return $this;
			}

			public function findAll(array $options): array {
				$this->seen['options'] = $options;
				return [['id' => 'e1'], ['id' => 'e2']];
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		$reader = new class ($settings, $container) {
			use ReadsRegisterRows;

			public function __construct(private readonly SettingsService $settingsService, private readonly ContainerInterface $container) {
			}

			public function read(string $schema): array {
				return $this->loadAll($schema);
			}
		};

		$rows = $reader->read('employee');

		$this->assertSame([['id' => 'e1'], ['id' => 'e2']], $rows);
		$this->assertSame('hrmq', $objects->seen['register']);
		$this->assertSame('employee', $objects->seen['schema']);
		$this->assertSame(['limit' => 10000], $objects->seen['options']);
	}//end testALoadReadsTheSettingsRegisterCappedAtTenThousand()
}//end class
