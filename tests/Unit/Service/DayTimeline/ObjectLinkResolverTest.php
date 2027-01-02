<?php

/**
 * Unit tests for ObjectLinkResolver.
 *
 * @category Tests
 * @package  OCA\Humaniq\Tests\Unit\Service\DayTimeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service\DayTimeline;

use OCA\Humaniq\AppInfo\ShellRegistrations;
use OCA\Humaniq\Service\DayTimeline\ObjectLinkResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * An object key that is not register/schema/id in numbers gets no address, and nothing is read for it.
 */
#[CoversClass(ObjectLinkResolver::class)]
#[UsesClass(ShellRegistrations::class)]
final class ObjectLinkResolverTest extends TestCase {

	/**
	 * Keys that cannot name a registered object.
	 *
	 * @return array<string, array{string}>
	 */
	public static function unresolvableKeys(): array {
		return [
			'two parts'       => ['cal/m'],
			'slugs'           => ['r/case/a'],
			'empty id'        => ['1/2/'],
			'too many parts'  => ['1/2/3/4'],
			'empty'           => [''],
		];
	}//end unresolvableKeys()

	/**
	 * Such a key has no address and the container is never asked for anything.
	 *
	 * @param string $key The object key.
	 *
	 * @return void
	 */
	#[DataProvider('unresolvableKeys')]
	public function testAKeyThatIsNotNumericRegisterSchemaAndIdGetsNoAddress(string $key): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		self::assertNull((new ObjectLinkResolver(container: $container))->urlFor(object: $key));
	}//end testAKeyThatIsNotNumericRegisterSchemaAndIdGetsNoAddress()

	/**
	 * Without OpenRegister installed the address is null, never an error.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheAddressIsNull(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('missing'));

		self::assertNull((new ObjectLinkResolver(container: $container))->urlFor(object: '1/2/abc'));
	}//end testWithoutOpenRegisterTheAddressIsNull()

	/**
	 * A numeric key reads the object by its id and hands register, schema and object data to the registry.
	 *
	 * @return void
	 */
	public function testANumericKeyResolvesThroughTheRegistryWithItsRegisterSchemaAndObject(): void {
		$objects  = 'OCA\\OpenRegister\\Service\\ObjectService';
		$registry = 'OCA\\OpenRegister\\Service\\DeepLinkRegistryService';
		if (class_exists($objects) === false || class_exists($registry) === false) {
			self::markTestSkipped('OpenRegister is not installed.');
		}

		$entity = new class() {
			public function getObject(): array {
				return ['id' => 'abc'];
			}
		};

		$objectService = $this->getMockBuilder($objects)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$objectService->expects($this->once())->method('find')->with(id: 'abc')->willReturn($entity);
		$registryService = $this->getMockBuilder($registry)->disableOriginalConstructor()->onlyMethods(['resolveUrl'])->getMock();
		$registryService->expects($this->once())->method('resolveUrl')->with(registerId: 3, schemaId: 7, objectData: ['id' => 'abc'])->willReturn('/apps/x/abc');

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([[$objects, $objectService], [$registry, $registryService]]);

		self::assertSame('/apps/x/abc', (new ObjectLinkResolver(container: $container))->urlFor(object: '3/7/abc'));
	}//end testANumericKeyResolvesThroughTheRegistryWithItsRegisterSchemaAndObject()
}//end class
