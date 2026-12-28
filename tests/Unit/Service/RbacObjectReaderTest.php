<?php

/**
 * Unit tests for RbacObjectReader: the one-object read that answers null, never an exception.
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
 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RbacObjectReader;
use OCA\Humaniq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for RbacObjectReader.
 */
#[CoversClass(\OCA\Humaniq\Service\RbacObjectReader::class)]
class RbacObjectReaderTest extends TestCase {

	/**
	 * A found entity answers its payload, with the uuid filled in as `id` when the payload has none.
	 *
	 * @return void
	 */
	public function testAFoundEntityAnswersItsPayloadWithItsUuidAsId(): void {
		$this->assertSame(
			['name' => 'Anna', 'id' => 'uuid-1'],
			$this->reader($this->entity(['name' => 'Anna'], 'uuid-1'))->findOrNull('uuid-1', 'Employee')
		);
		$this->assertSame(
			['id' => 'own-id'],
			$this->reader($this->entity(['id' => 'own-id'], 'uuid-1'))->findOrNull('uuid-1', 'Employee'),
			'a payload id is never overwritten'
		);
		$this->assertSame(
			['name' => 'Anna'],
			$this->reader($this->entity(['name' => 'Anna'], ''))->findOrNull('x', 'Employee'),
			'no uuid, no id added'
		);

	}//end testAFoundEntityAnswersItsPayloadWithItsUuidAsId()

	/**
	 * No entity, or an entity without an array payload, answers null.
	 *
	 * @return void
	 */
	public function testNoEntityOrNoPayloadAnswersNull(): void {
		$this->assertNull($this->reader(null)->findOrNull('x', 'Employee'));
		$this->assertNull($this->reader($this->entity(null, 'uuid-1'))->findOrNull('uuid-1', 'Employee'));

	}//end testNoEntityOrNoPayloadAnswersNull()

	/**
	 * A read that throws (for instance a refused RBAC check) is logged and answers null.
	 *
	 * @return void
	 */
	public function testAFailingReadIsLoggedAndAnswersNull(): void {
		$objects = new class {
			/**
			 * @param mixed ...$args The call's arguments.
			 *
			 * @return mixed
			 */
			public function find(mixed ...$args): mixed {
				throw new \RuntimeException('not permitted');
			}//end find()
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($objects);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('info')
			->with('RbacObjectReader: LeaveRequest lr-1 kon niet worden gelezen: not permitted');

		$this->assertNull((new RbacObjectReader($container, $settings, $logger))->findOrNull('lr-1', 'LeaveRequest'));

	}//end testAFailingReadIsLoggedAndAnswersNull()

	/**
	 * A reader over a fake ObjectService whose find() answers the given entity.
	 *
	 * @param object|null $entity The entity find() answers.
	 *
	 * @return RbacObjectReader
	 */
	private function reader(?object $entity): RbacObjectReader {
		$objects = new class($entity) {
			/**
			 * @param object|null $entity The entity to answer.
			 */
			public function __construct(private readonly ?object $entity) {

			}//end __construct()

			/**
			 * @param mixed ...$args The call's arguments.
			 *
			 * @return object|null
			 */
			public function find(mixed ...$args): ?object {
				return $this->entity;
			}//end find()
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($objects);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');

		return new RbacObjectReader($container, $settings, $this->createMock(LoggerInterface::class));

	}//end reader()

	/**
	 * An ObjectEntity double.
	 *
	 * @param array<string, mixed>|null $data The payload (null for a non-array payload).
	 * @param string                    $uuid The uuid.
	 *
	 * @return object
	 */
	private function entity(?array $data, string $uuid): object {
		return new class($data, $uuid) {
			/**
			 * @param array<string, mixed>|null $data The payload.
			 * @param string                    $uuid The uuid.
			 */
			public function __construct(private readonly ?array $data, private readonly string $uuid) {

			}//end __construct()

			/**
			 * @return array<string, mixed>|null
			 */
			public function getObject(): ?array {
				return $this->data;
			}//end getObject()

			/**
			 * @return string
			 */
			public function getUuid(): string {
				return $this->uuid;
			}//end getUuid()
		};

	}//end entity()
}//end class
