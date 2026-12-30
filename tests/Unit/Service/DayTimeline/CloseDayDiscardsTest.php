<?php

/**
 * Humaniq CloseDayDiscards unit tests.
 *
 * @category Tests
 * @package  OCA\Humaniq\Tests\Unit\Service\DayTimeline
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
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service\DayTimeline;

use DateTimeImmutable;
use OCA\Humaniq\Service\DayTimeline\CloseDayDiscards;
use OCA\Humaniq\Service\DayTimeline\UserDay;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the per-user list of discarded close-day rows.
 */
#[CoversClass(CloseDayDiscards::class)]
#[UsesClass(UserDay::class)]
class CloseDayDiscardsTest extends TestCase {

	/**
	 * Build the service over an in-memory user preference.
	 *
	 * @param string $stored The stored preference value.
	 *
	 * @return array{0: CloseDayDiscards, 1: \ArrayObject} The service and the stored value holder.
	 */
	private function serviceWith(string $stored = ''): array {
		$store  = new \ArrayObject(['value' => $stored]);
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(static fn (): string => $store['value']);
		$config->method('setUserValue')->willReturnCallback(
			static function (string $uid, string $app, string $key, string $value) use ($store): void {
				$store['value'] = $value;
			}
		);

		return [new CloseDayDiscards(config: $config), $store];
	}//end serviceWith()

	/**
	 * A discard is kept, repeated discards change nothing, and restore shows it again.
	 *
	 * @return void
	 */
	public function testDiscardAndRestoreRoundTrip(): void {
		[$service] = $this->serviceWith();
		$day = new UserDay(uid: 'u1', at: new DateTimeImmutable('2026-12-29 10:00:00'));

		$this->assertSame(expected: ['a'], actual: $service->discard(day: $day, object: 'a'));
		$this->assertSame(expected: ['a'], actual: $service->discard(day: $day, object: 'a'));
		$this->assertSame(expected: ['a', 'b'], actual: $service->discard(day: $day, object: 'b'));
		$this->assertSame(expected: ['a', 'b'], actual: $service->forDay(day: $day));
		$this->assertSame(expected: ['b'], actual: $service->restore(day: $day, object: 'a'));
		$this->assertSame(expected: ['b'], actual: $service->restore(day: $day, object: 'zzz'));
	}//end testDiscardAndRestoreRoundTrip()

	/**
	 * An empty or over-long key is not stored.
	 *
	 * @return void
	 */
	public function testAnEmptyOrTooLongKeyIsIgnored(): void {
		[$service, $store] = $this->serviceWith();
		$day = new UserDay(uid: 'u1', at: new DateTimeImmutable('2026-12-29 10:00:00'));

		$this->assertSame(expected: [], actual: $service->discard(day: $day, object: ''));
		$this->assertSame(expected: [], actual: $service->discard(day: $day, object: str_repeat('x', 256)));
		$this->assertSame(expected: '', actual: $store['value']);
	}//end testAnEmptyOrTooLongKeyIsIgnored()

	/**
	 * A damaged stored value reads as none.
	 *
	 * @return void
	 */
	public function testADamagedValueReadsAsNone(): void {
		[$service] = $this->serviceWith(stored: 'not json');
		$day = new UserDay(uid: 'u1', at: new DateTimeImmutable('2026-12-29 10:00:00'));

		$this->assertSame(expected: [], actual: $service->forDay(day: $day));
	}//end testADamagedValueReadsAsNone()

	/**
	 * A discard on a day older than the kept window still answers its list instead of failing.
	 *
	 * @return void
	 */
	public function testDiscardOnADayOlderThanTheKeptWindowAnswersItsList(): void {
		$kept = [];
		for ($i = 0; $i < CloseDayDiscards::DAYS_KEPT; $i++) {
			$kept[(new DateTimeImmutable('2026-12-29'))->modify("-$i days")->format('Y-m-d')] = ['k'];
		}

		[$service, $store] = $this->serviceWith(stored: (string) json_encode($kept));
		$old = new UserDay(uid: 'u1', at: new DateTimeImmutable('2025-01-01 09:00:00'));

		$this->assertSame(expected: ['x'], actual: $service->discard(day: $old, object: 'x'));
		$saved = json_decode($store['value'], true);
		$this->assertCount(expectedCount: CloseDayDiscards::DAYS_KEPT, haystack: $saved);
		$this->assertArrayNotHasKey(key: '2025-01-01', array: $saved);
	}//end testDiscardOnADayOlderThanTheKeptWindowAnswersItsList()
}//end class
