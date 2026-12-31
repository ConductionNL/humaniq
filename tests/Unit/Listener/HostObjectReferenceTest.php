<?php

/**
 * Humaniq HostObjectReference tests.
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

use OCA\Humaniq\Listener\HostObjectReference;
use OCA\Humaniq\Listener\HoursWriteRefusedException;
use PHPUnit\Framework\TestCase;

/**
 * A time entry names its host object whole or not at all.
 */
class HostObjectReferenceTest extends TestCase {

	/**
	 * Both fields, or neither, are accepted.
	 *
	 * @return void
	 */
	public function testAWholeReferenceOrNoneIsAccepted(): void {
		$guard = new HostObjectReference();

		$guard->assertWhole(incoming: ['domainObjectType' => 'dossiq:case', 'domainObjectRef' => 'c-1'], stored: null);
		$guard->assertWhole(incoming: ['hours' => 2], stored: null);
		$guard->assertWhole(incoming: ['domainObjectType' => '', 'domainObjectRef' => null], stored: null);
		$guard->assertWhole(incoming: ['domainObjectRef' => 'c-2'], stored: ['domainObjectType' => 'dossiq:case', 'domainObjectRef' => 'c-1']);

		$this->addToAssertionCount(1);
	}//end testAWholeReferenceOrNoneIsAccepted()

	/**
	 * Only a type, or only a uuid, is refused on create.
	 *
	 * @return void
	 */
	public function testHalfAReferenceIsRefused(): void {
		$this->expectException(HoursWriteRefusedException::class);

		(new HostObjectReference())->assertWhole(incoming: ['domainObjectType' => 'dossiq:case'], stored: null);
	}//end testHalfAReferenceIsRefused()

	/**
	 * An update that clears one half of a stored reference is refused.
	 *
	 * @return void
	 */
	public function testClearingOneHalfOnAnUpdateIsRefused(): void {
		$this->expectException(HoursWriteRefusedException::class);

		(new HostObjectReference())->assertWhole(
			incoming: ['domainObjectRef' => ''],
			stored: ['domainObjectType' => 'dossiq:case', 'domainObjectRef' => 'c-1']
		);
	}//end testClearingOneHalfOnAnUpdateIsRefused()

	/**
	 * An update that adds only a uuid to a general entry is refused.
	 *
	 * @return void
	 */
	public function testAddingOnlyAUuidToAGeneralEntryIsRefused(): void {
		$this->expectException(HoursWriteRefusedException::class);

		(new HostObjectReference())->assertWhole(incoming: ['domainObjectRef' => 'c-1'], stored: ['hours' => 1]);
	}//end testAddingOnlyAUuidToAGeneralEntryIsRefused()
}//end class
