<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\DemoDataService;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\LoonrunFlowRepairService;
use OCA\Humaniq\Service\RegisterConfigReader;
use OCA\Humaniq\Service\ShippedFlowPublisher;
use OCA\Humaniq\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * The shipped settings files (register config, register.d fragments, the
 * demo dataset) answer a failed read or glob with their documented fallback.
 */
#[CoversClass(\OCA\Humaniq\Service\RegisterConfigReader::class)]
#[CoversClass(\OCA\Humaniq\Service\LoonrunFlowRepairService::class)]
#[CoversClass(\OCA\Humaniq\Service\ShippedFlowPublisher::class)]
#[CoversClass(\OCA\Humaniq\Service\DemoDataService::class)]
#[CoversClass(\OCA\Humaniq\Service\RegisterImporter::class)]
class ServiceFileReadFailureTest extends TestCase {

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Make file_get_contents answer $answer for paths ending in $suffix.
	 */
	private static function readOf(string $suffix, string|false $answer): void {
		FunctionShadow::override('file_get_contents', static fn (array $args, callable $real): string|false => str_ends_with((string)$args[0], $suffix) ? $answer : $real(...$args));
	}//end readOf()

	public function testAMissingRegisterConfigIsALoggedFailure(): void {
		FunctionShadow::override('file_exists', static fn (array $args, callable $real): bool => str_ends_with((string)$args[0], '/humaniq_register.json') ? false : $real(...$args));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('humaniq_register.json not found at'));

		$result = (new RegisterConfigReader($logger))->read();

		self::assertFalse($result['success']);
		self::assertSame('Configuration file humaniq_register.json not found.', $result['message']);
		self::assertArrayNotHasKey('data', $result);
	}//end testAMissingRegisterConfigIsALoggedFailure()

	public function testAnUnreadableRegisterConfigIsALoggedFailure(): void {
		self::readOf('/humaniq_register.json', false);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Humaniq: failed to read humaniq_register.json');

		$result = (new RegisterConfigReader($logger))->read();

		self::assertFalse($result['success']);
		self::assertSame('Failed to read configuration file.', $result['message']);
	}//end testAnUnreadableRegisterConfigIsALoggedFailure()

	public function testWithoutAFragmentDirectoryTheBaseIsUnchanged(): void {
		FunctionShadow::override('is_dir', static fn (array $args, callable $real): bool => str_ends_with((string)$args[0], '/register.d') ? false : $real(...$args));
		$reader = new RegisterConfigReader($this->createMock(LoggerInterface::class));

		$merged = (new ReflectionMethod($reader, 'mergeFragments'))->invoke($reader, ['schemas' => ['a' => 1]]);

		self::assertSame([['schemas' => ['a' => 1]], ''], $merged);
	}//end testWithoutAFragmentDirectoryTheBaseIsUnchanged()

	public function testAnUnreadableFragmentIsSkipped(): void {
		self::readOf('/register.d/hr-objects.json', false);
		$reader = new RegisterConfigReader($this->createMock(LoggerInterface::class));

		[$withSkip] = (new ReflectionMethod($reader, 'mergeFragments'))->invoke($reader, []);
		FunctionShadow::reset();
		[$full] = (new ReflectionMethod($reader, 'mergeFragments'))->invoke($reader, []);

		self::assertNotSame($full, $withSkip, 'hr-objects.json contributes when readable');
		self::assertIsArray($withSkip);
	}//end testAnUnreadableFragmentIsSkipped()

	private function repair(): LoonrunFlowRepairService {
		return (new ReflectionClass(LoonrunFlowRepairService::class))->newInstanceWithoutConstructor();
	}//end repair()

	public function testAnUnreadableShippedDeclarationNeverMatches(): void {
		self::readOf('/register.d/hr-objects.json', false);
		$repair = $this->repair();

		self::assertNull((new ReflectionMethod($repair, 'shippedDeclaration'))->invoke($repair));
		self::assertFalse((new ReflectionMethod($repair, 'matchesShippedV1'))->invoke($repair, []));
	}//end testAnUnreadableShippedDeclarationNeverMatches()

	public function testAShippedDeclarationThatIsNotJsonIsAbsent(): void {
		self::readOf('/register.d/hr-objects.json', '{not json');
		$repair = $this->repair();

		self::assertNull((new ReflectionMethod($repair, 'shippedDeclaration'))->invoke($repair));
	}//end testAShippedDeclarationThatIsNotJsonIsAbsent()

	public function testAFailedGlobDeclaresNoFlows(): void {
		FunctionShadow::override('glob', static fn (array $args, callable $real): array|false => str_ends_with((string)$args[0], '/register.d/*.json') ? false : $real(...$args));
		$publisher = (new ReflectionClass(ShippedFlowPublisher::class))->newInstanceWithoutConstructor();

		self::assertSame([], $publisher->declaredFlows());
		FunctionShadow::reset();
		self::assertNotSame([], $publisher->declaredFlows(), 'the shipped fragments declare flows');
	}//end testAFailedGlobDeclaresNoFlows()

	public function testAnUnreadableDemoDatasetCannotBeInstalled(): void {
		self::readOf('/lib/Settings/humaniq_mock_register.json', false);
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));
		$service = new DemoDataService($appManager, $this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class), new InternalWriteMarker());

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The demo dataset could not be read: ');
		$service->install();
	}//end testAnUnreadableDemoDatasetCannotBeInstalled()

	public function testTheImporterReturnsTheReadersFailureUntouched(): void {
		self::readOf('/humaniq_register.json', false);
		$settings = $this->createMock(\OCA\Humaniq\Service\SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$result = (new \OCA\Humaniq\Service\RegisterImporter($settings, $container, $this->createMock(LoggerInterface::class)))->loadConfigurationForced();

		self::assertSame(['success' => false, 'message' => 'Failed to read configuration file.'], $result);
	}//end testTheImporterReturnsTheReadersFailureUntouched()
}//end class
