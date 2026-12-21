<?php

/**
 * The keep-in-step write of an app-booked time entry.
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
 * @spec openspec/specs/time-entry-capture/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\Humaniq\Service\TimeEntryKeptInStep;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * TimeEntryKeptInStep creates, updates, leaves alone or refuses, and never touches a hand-booked entry.
 */
class TimeEntryKeptInStepTest extends TestCase {

	/**
	 * A record store holding at most one stored entry and recording every save.
	 *
	 * @param array<string, mixed>|null $stored The stored entry, or null for none.
	 * @param \Throwable|null $failure What save() throws, if anything.
	 *
	 * @return RecordStoreInterface&object{saves: array<int, array<string, mixed>>}
	 */
	private function store(?array $stored, ?\Throwable $failure=null): RecordStoreInterface {
		return new class($stored, $failure) implements RecordStoreInterface {

			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $saves = [];

			/**
			 * @param array<string, mixed>|null $stored The stored entry.
			 * @param \Throwable|null $failure What save() throws.
			 */
			public function __construct(private readonly ?array $stored, private readonly ?\Throwable $failure) {
			}//end __construct()

			/**
			 * Stub.
			 *
			 * @return array<string, mixed>|null
			 */
			public function findObjectData(string $uuid, string $schema): ?array {
				return $this->stored;
			}//end findObjectData()

			/**
			 * Stub.
			 *
			 * @return array<string, mixed>|null
			 */
			public function findObjectDataAsCaller(string $uuid, string $schema): ?array {
				return $this->stored;
			}//end findObjectDataAsCaller()

			/**
			 * Stub.
			 *
			 * @return array<int, mixed>
			 */
			public function loadAll(string $schema): array {
				return [];
			}//end loadAll()

			/**
			 * Stub.
			 *
			 * @return array<int, mixed>
			 */
			public function findFiltered(string $schema, array $filters, bool $asCaller=false): array {
				return [];
			}//end findFiltered()

			/**
			 * Records the payload.
			 *
			 * @return object
			 */
			public function save(array $payload, string $schema, ?string $uuid=null): object {
				if ($this->failure !== null) {
					throw $this->failure;
				}

				$this->saves[] = $payload;

				return new class($payload) implements \JsonSerializable {

					/**
					 * @param array<string, mixed> $payload The saved payload.
					 */
					public function __construct(private readonly array $payload) {
					}//end __construct()

					/**
					 * @return array<string, mixed>
					 */
					public function jsonSerialize(): array {
						return $this->payload;
					}//end jsonSerialize()
				};
			}//end save()

			/**
			 * Stub.
			 *
			 * @return object
			 */
			public function createUnowned(array $payload, string $schema): object {
				return new \stdClass();
			}//end createUnowned()

			/**
			 * Stub.
			 *
			 * @return void
			 */
			public function delete(string $uuid, string $schema): void {
			}//end delete()
		};
	}//end store()

	/**
	 * An app-booked stored entry.
	 *
	 * @param array<string, mixed> $over Field overrides.
	 *
	 * @return array<string, mixed>
	 */
	private function stored(array $over=[]): array {
		return array_merge(['@self' => ['id' => 'x'], 'id' => 'te-1', 'origin' => 'import', 'hours' => '8', 'note' => 'a'], $over);
	}//end stored()

	/**
	 * With nothing stored, a write creates the entry under the given id.
	 *
	 * @return void
	 */
	public function testWriteCreatesAMissingEntry(): void {
		$store = $this->store(null);
		$out = (new TimeEntryKeptInStep($store, 'te-1'))->write(['hours' => 8]);

		self::assertTrue($out['created']);
		self::assertFalse($out['updated']);
		self::assertSame('te-1', $out['id']);
		self::assertSame(['hours' => 8], $out['row']);
		self::assertSame([['hours' => 8]], $store->saves);
	}//end testWriteCreatesAMissingEntry()

	/**
	 * A write that changes a field updates the entry, saving the merged values without the envelope.
	 *
	 * @return void
	 */
	public function testWriteUpdatesAChangedEntry(): void {
		$store = $this->store($this->stored());
		$out = (new TimeEntryKeptInStep($store, 'te-1'))->write(['hours' => 6]);

		self::assertFalse($out['created']);
		self::assertTrue($out['updated']);
		self::assertSame([['origin' => 'import', 'hours' => 6, 'note' => 'a']], $store->saves);
	}//end testWriteUpdatesAChangedEntry()

	/**
	 * A write that changes nothing, even numerically ('8' against 8.0), saves nothing.
	 *
	 * @return void
	 */
	public function testWriteLeavesAnUnchangedEntryAlone(): void {
		$store = $this->store($this->stored());
		$out = (new TimeEntryKeptInStep($store, 'te-1'))->write(['hours' => 8.0, 'note' => 'a']);

		self::assertFalse($out['created']);
		self::assertFalse($out['updated']);
		self::assertSame([], $store->saves);
		self::assertSame('te-1', $out['id']);
	}//end testWriteLeavesAnUnchangedEntryAlone()

	/**
	 * An entry booked by hand (any other origin) is not touched, by write or by mark.
	 *
	 * @return void
	 */
	public function testAHandBookedEntryIsNotAllowed(): void {
		foreach (['write' => [['hours' => 6]], 'mark' => ['verwerkt']] as $method => $args) {
			$store = $this->store($this->stored(['origin' => 'manual']));
			$out = (new TimeEntryKeptInStep($store, 'te-1'))->$method(...$args);

			self::assertSame(['not-allowed', 'Deze urenboeking is niet door een app geboekt.'], $out['refusal'], $method);
			self::assertSame([], $store->saves, $method);
		}
	}//end testAHandBookedEntryIsNotAllowed()

	/**
	 * Marking sets the source status on an app-booked entry, and is a no-op when it is already set.
	 *
	 * @return void
	 */
	public function testMarkSetsTheSourceStatusOnce(): void {
		$store = $this->store($this->stored());
		$out = (new TimeEntryKeptInStep($store, 'te-1'))->mark('verwerkt');
		self::assertTrue($out['updated']);
		self::assertSame('verwerkt', $store->saves[0]['sourceStatus']);

		$again = $this->store($this->stored(['sourceStatus' => 'verwerkt']));
		$out = (new TimeEntryKeptInStep($again, 'te-1'))->mark('verwerkt');
		self::assertFalse($out['updated']);
		self::assertSame([], $again->saves);
	}//end testMarkSetsTheSourceStatusOnce()

	/**
	 * Marking an entry that does not exist is refused, never created.
	 *
	 * @return void
	 */
	public function testMarkingAMissingEntryIsRefused(): void {
		$store = $this->store(null);
		$out = (new TimeEntryKeptInStep($store, 'te-9'))->mark('verwerkt');

		self::assertSame('not-allowed', $out['refusal'][0]);
		self::assertSame([], $store->saves);
	}//end testMarkingAMissingEntryIsRefused()

	/**
	 * A refused hours write carries its own message; any other failure reads as unavailable.
	 *
	 * @return void
	 */
	public function testStoreFailuresBecomeRefusals(): void {
		$refused = (new TimeEntryKeptInStep($this->store(null, new HoursWriteRefusedException('Periode is gesloten.')), 'te-1'))->write(['hours' => 1]);
		self::assertSame(['refused', 'Periode is gesloten.'], $refused['refusal']);

		$broken = (new TimeEntryKeptInStep($this->store(null, new RuntimeException('db down')), 'te-1'))->write(['hours' => 1]);
		self::assertSame(['unavailable', 'De urenboeking kon niet worden opgeslagen.'], $broken['refusal']);
	}//end testStoreFailuresBecomeRefusals()

}//end class
