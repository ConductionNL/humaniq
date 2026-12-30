<?php

/**
 * Humaniq GeneralTimePolicy tests.
 *
 * @category Tests
 * @package  OCA\Humaniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\GeneralTimePolicy;
use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Listener\TimeEntryWrite;
use OCA\Humaniq\Service\RecordStoreInterface;
use PHPUnit\Framework\TestCase;

/**
 * An administration can ask for the host object on a hand-made booking.
 */
class GeneralTimePolicyTest extends TestCase {

	/**
	 * A policy over an administration row (or none, or a failing read).
	 *
	 * @param array<int, array<string, mixed>>|\Throwable $rows The administrations found.
	 *
	 * @return GeneralTimePolicy
	 */
	private function policy(array|\Throwable $rows): GeneralTimePolicy {
		$store = $this->createMock(RecordStoreInterface::class);
		if ($rows instanceof \Throwable) {
			$store->method('findFiltered')->willThrowException($rows);
		} else {
			$store->method('findFiltered')->willReturn($rows);
		}

		return new GeneralTimePolicy($store);
	}//end policy()

	/**
	 * A write as the listener hands it over.
	 *
	 * @param array<string, mixed>      $incoming         The values sent.
	 * @param array<string, mixed>|null $stored           The stored entry, null on create.
	 * @param string                    $administrationId The employee's administration.
	 *
	 * @return TimeEntryWrite
	 */
	private function write(array $incoming, ?array $stored, string $administrationId): TimeEntryWrite {
		$write = new TimeEntryWrite();
		$write->incoming = $incoming;
		$write->stored = $stored;
		$write->employee = ['administrationId' => $administrationId];

		return $write;
	}//end write()

	/**
	 * With general time off, a hand-made booking without an object is refused.
	 *
	 * @return void
	 */
	public function testRefusedWhenSwitchedOff(): void {
		$this->expectException(HoursWriteRefusedException::class);
		$this->policy([['allowGeneralTime' => false]])->assertAllowed($this->write(['date' => '2026-12-29', 'hours' => 2], null, 'ADM-001'));
	}//end testRefusedWhenSwitchedOff()

	/**
	 * Everything that must keep working with general time off.
	 *
	 * @return void
	 */
	public function testNeverRefusedOtherwise(): void {
		$off = $this->policy([['allowGeneralTime' => false]]);
		$off->assertAllowed($this->write(['domainObjectRef' => 'c-1', 'domainObjectType' => 'dossiq:case'], null, 'ADM-001'));
		$off->assertAllowed($this->write(['origin' => 'timer'], null, 'ADM-001'));
		$off->assertAllowed($this->write(['hours' => 2], ['id' => 'e-1'], 'ADM-001'));
		$off->assertAllowed($this->write(['hours' => 2], null, '  '));
		$this->policy([['allowGeneralTime' => true]])->assertAllowed($this->write(['hours' => 2], null, 'ADM-001'));
		$this->policy([['name' => 'no setting']])->assertAllowed($this->write(['hours' => 2], null, 'ADM-001'));
		$this->policy([])->assertAllowed($this->write(['hours' => 2], null, 'ADM-001'));
		$this->policy(new \RuntimeException('down'))->assertAllowed($this->write(['hours' => 2], null, 'ADM-001'));
		$this->addToAssertionCount(1);
	}//end testNeverRefusedOtherwise()
}//end class
