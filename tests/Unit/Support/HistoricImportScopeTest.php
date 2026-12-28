<?php

/**
 * HistoricImportScope: true only when OpenRegister says a create keeps its state.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-keeps-a-leave-requests-own-state-req-lvm-h01
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\Humaniq\Support\HistoricImportScope;
use OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesQueryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * ShellRegistrations is listed as used: its OpenRegister class loader, registered by an
 * earlier test in the same process, answers the missing-contract probe.
 *
 *
 * @spec openspec/changes/leave-stamp-keeps-historic-state/specs/leave-management/spec.md#requirement-a-historic-import-keeps-a-leave-requests-own-state-req-lvm-h01
 */
#[CoversClass(\OCA\Humaniq\Support\HistoricImportScope::class)]
#[UsesClass(\OCA\Humaniq\AppInfo\ShellRegistrations::class)]
final class HistoricImportScopeTest extends TestCase {

	private const QUERY = 'OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesQueryInterface';

	private static function answering(bool $keeping): LifecycleStatesQueryInterface {
		return new class($keeping) implements LifecycleStatesQueryInterface {
			public function __construct(private readonly bool $keeping) {
			}

			public function isKeepingStates(): bool {
				return $this->keeping;
			}
		};
	}

	public function testOpenRegisterKeepingStatesIsAHistoricImport(): void {
		self::assertTrue((new HistoricImportScope(new FakeContainer([self::QUERY => self::answering(true)])))->isActive());
	}

	public function testOpenRegisterNotKeepingStatesIsNotAHistoricImport(): void {
		self::assertFalse((new HistoricImportScope(new FakeContainer([self::QUERY => self::answering(false)])))->isActive());
	}

	public function testAnOpenRegisterWithoutTheContractIsNotAHistoricImport(): void {
		$missing = 'OCA\\OpenRegister\\Kernel\\Contracts\\Core\\NoSuchStatesQueryInterface';

		self::assertFalse((new HistoricImportScope(new FakeContainer([$missing => self::answering(true)]), $missing))->isActive());
	}

	public function testAContainerThatCannotAnswerIsNotAHistoricImport(): void {
		self::assertFalse((new HistoricImportScope(new FakeContainer([])))->isActive());
	}

	public function testAnAnswerWithoutTheMethodIsNotAHistoricImport(): void {
		self::assertFalse((new HistoricImportScope(new FakeContainer([self::QUERY => new \stdClass()])))->isActive());
	}

	public function testAThrowingLookupIsNotAHistoricImport(): void {
		$container = new class implements \Psr\Container\ContainerInterface {
			public function get(string $id): mixed {
				throw new RuntimeException('not registered');
			}

			public function has(string $id): bool {
				return false;
			}
		};

		self::assertFalse((new HistoricImportScope($container))->isActive());
	}
}
