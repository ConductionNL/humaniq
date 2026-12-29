<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use OCA\Humaniq\Repair\MigrateHoursProcess;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\TimesheetAggregationService;
use OCA\Humaniq\Support\RegisterSlugLookup;
use OCA\Humaniq\Support\ResolvesObjectServiceByClass;
use OCA\Humaniq\Tests\Support\FunctionShadow;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * Without OpenRegister installed, every class that reaches its services
 * says so (ADR-083) instead of asking the container, which would fail fatally.
 */
#[CoversTrait(\OCA\Humaniq\Support\ResolvesObjectServiceByClass::class)]
#[CoversClass(\OCA\Humaniq\Support\RegisterSlugLookup::class)]
#[CoversClass(\OCA\Humaniq\Service\HoursRegisterGateway::class)]
#[CoversClass(\OCA\Humaniq\Service\TimesheetAggregationService::class)]
#[CoversClass(\OCA\Humaniq\Repair\MigrateHoursProcess::class)]
class OpenRegisterAbsentGuardsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$absent = static fn (array $args, callable $real): bool => str_starts_with((string)$args[0], 'OCA\\OpenRegister\\') ? false : $real(...$args);
		FunctionShadow::override('class_exists', $absent);
		FunctionShadow::override('interface_exists', $absent);
	}//end setUp()

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A container that must not be asked.
	 */
	private function untouchedContainer(): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		return $container;
	}//end untouchedContainer()

	private function callPrivate(object $target, string $method): mixed {
		return (new ReflectionMethod($target, $method))->invoke($target);
	}//end callPrivate()

	public function testTheObjectServiceTraitRefusesWithoutOpenRegister(): void {
		$holder = new class($this->untouchedContainer()) {
			use ResolvesObjectServiceByClass;

			public function __construct(private readonly ContainerInterface $container) {
			}

			public function reach(): mixed {
				return $this->objectService();
			}
		};

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('humaniq requires the OpenRegister app');
		$holder->reach();
	}//end testTheObjectServiceTraitRefusesWithoutOpenRegister()

	public function testTheSlugLookupHasNoMapperAndNoResolverWithoutOpenRegister(): void {
		$lookup = new RegisterSlugLookup($this->untouchedContainer(), $this->createMock(IAppConfig::class));

		self::assertNull($this->callPrivate($lookup, 'registerMapper'));
		self::assertNull($this->callPrivate($lookup, 'resolver'));
	}//end testTheSlugLookupHasNoMapperAndNoResolverWithoutOpenRegister()

	public function testTheHoursGatewayRefusesWithoutOpenRegister(): void {
		$gateway = (new ReflectionClass(HoursRegisterGateway::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(HoursRegisterGateway::class, 'container'))->setValue($gateway, $this->untouchedContainer());

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('humaniq requires the OpenRegister app');
		$this->callPrivate($gateway, 'objects');
	}//end testTheHoursGatewayRefusesWithoutOpenRegister()

	public function testTheTimesheetAggregationRefusesWithoutOpenRegister(): void {
		$service = (new ReflectionClass(TimesheetAggregationService::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(TimesheetAggregationService::class, 'container'))->setValue($service, $this->untouchedContainer());

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('humaniq requires the OpenRegister app');
		$this->callPrivate($service, 'objects');
	}//end testTheTimesheetAggregationRefusesWithoutOpenRegister()

	public function testTheHoursMigrationIsSkippedWithoutOpenRegister(): void {
		$repair = (new ReflectionClass(MigrateHoursProcess::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(MigrateHoursProcess::class, 'container'))->setValue($repair, $this->untouchedContainer());

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')
			->with('humaniq: hours-process migration skipped (OpenRegister is not available).');

		$repair->run($output);
	}//end testTheHoursMigrationIsSkippedWithoutOpenRegister()
}//end class
