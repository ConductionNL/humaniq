<?php

/**
 * Unit tests for AvgDsrRequestStore: what a DSAR request records, and that
 * an unknown or unreadable request records nothing.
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
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AvgDsrRequestStore;
use OCA\Humaniq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for AvgDsrRequestStore.
 */
#[CoversClass(\OCA\Humaniq\Service\AvgDsrRequestStore::class)]
#[UsesTrait(\OCA\Humaniq\Support\ConvertsRowsToArrays::class)]
#[UsesTrait(\OCA\Humaniq\Support\ResolvesObjectService::class)]
class AvgDsrRequestStoreTest extends TestCase {

	/**
	 * The store over a fake ObjectService holding the given requests.
	 *
	 * @param array<string, array<string, mixed>> $requests  Requests by id.
	 * @param bool                                $findFails Whether find() throws.
	 *
	 * @return array{0: AvgDsrRequestStore, 1: object}
	 */
	private function store(array $requests, bool $findFails = false): array {
		$fake = new class($requests, $findFails) {
			/**
			 * Every save, as `['uuid' => ..., 'object' => ...]`.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * @param array<string, array<string, mixed>> $requests  Requests by id.
			 * @param bool                                $findFails Whether find() throws.
			 */
			public function __construct(
				private readonly array $requests,
				private readonly bool $findFails,
			) {
			}//end __construct()

			/**
			 * @param string                 $id      The id.
			 * @param ObjectFindOptions|null $options The options.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): ?array {
				if ($this->findFails === true) {
					throw new \RuntimeException('register down');
				}

				return ($this->requests[$id] ?? null);
			}//end find()

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): array {
				$this->saved[] = ['uuid' => $options->uuid, 'schema' => $options->target->schema, 'object' => $object];
				return $object;
			}//end saveObject()
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($fake);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('hr-admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return [new AvgDsrRequestStore($container, $settings, $session, $this->createMock(LoggerInterface::class)), $fake];
	}//end store()

	/**
	 * An unknown or unreadable request records no preview and no export.
	 *
	 * @return void
	 */
	public function testAnUnknownOrUnreadableRequestRecordsNothing(): void {
		[$store, $fake] = $this->store([]);
		$store->recordPreview('dsr-ghost', ['wouldErase' => [], 'retained' => [], 'failed' => []]);
		$store->recordExportOutcome('dsr-ghost', 'inzage', 3);
		self::assertNull($store->load('dsr-ghost'));
		self::assertSame([], $fake->saved);

		[$store, $fake] = $this->store(['dsr-1' => ['id' => 'dsr-1', 'status' => 'ontvangen']], findFails: true);
		self::assertNull($store->load('dsr-1'));
		$store->recordExportOutcome('dsr-1', 'inzage', 3);
		self::assertSame([], $fake->saved);
	}//end testAnUnknownOrUnreadableRequestRecordsNothing()

	/**
	 * An export of a known request is recorded on it, by the caller.
	 *
	 * @return void
	 */
	public function testAnExportIsRecordedOnTheRequest(): void {
		[$store, $fake] = $this->store(['dsr-1' => ['id' => 'dsr-1', 'status' => 'ontvangen', '@self' => ['id' => 'dsr-1']]]);

		$store->recordExportOutcome('dsr-1', 'portabiliteit', 4);

		self::assertCount(1, $fake->saved);
		self::assertSame('dsr-1', $fake->saved[0]['uuid']);
		self::assertSame('DsrRequest', $fake->saved[0]['schema']);
		self::assertSame('Export (portabiliteit): 4 object(en) gevonden.', $fake->saved[0]['object']['outcomeSummary']);
		self::assertSame('hr-admin', $fake->saved[0]['object']['handledBy']);
		self::assertArrayNotHasKey('@self', $fake->saved[0]['object']);
	}//end testAnExportIsRecordedOnTheRequest()

	/**
	 * An erase with failures is rejected with the count; without failures it is done.
	 *
	 * @return void
	 */
	public function testAnEraseWithFailuresIsRejected(): void {
		[$store, $fake] = $this->store([]);

		$status = $store->recordEraseOutcome(['id' => 'dsr-1'], ['a', 'b'], ['c'], ['d']);

		self::assertSame('afgewezen', $status);
		$saved = $fake->saved[0]['object'];
		self::assertSame('afgewezen', $saved['status']);
		self::assertSame('1 object(en) konden niet worden verwijderd of geanonimiseerd.', $saved['rejectionReason']);
		self::assertSame('Verwijdering uitgevoerd: 2 verwijderd, 1 retained (wettelijke bewaarplicht), 1 mislukt.', $saved['outcomeSummary']);
		self::assertSame('["c"]', $saved['retainedObjectRefs']);

		self::assertSame('voldaan', $store->recordEraseOutcome(['id' => 'dsr-2'], ['a'], [], []));
		self::assertArrayNotHasKey('rejectionReason', $fake->saved[1]['object']);
	}//end testAnEraseWithFailuresIsRejected()

}//end class
