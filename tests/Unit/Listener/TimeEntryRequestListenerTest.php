<?php

/**
 * TimeEntryRequestListener unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Listener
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Event\TimeEntriesRequestedEvent;
use OCA\Humaniq\Event\TimeEntryRequestedEvent;
use OCA\Humaniq\Listener\TimeEntryRequestListener;
use OCA\Humaniq\Service\TimeEntryRequestService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * The listener routes each command to its seam and ignores other events.
 */
class TimeEntryRequestListenerTest extends TestCase {

	/**
	 * A booking goes to book(), a read to read(), anything else nowhere.
	 *
	 * @return void
	 */
	public function testEachCommandReachesItsSeam(): void {
		$booking = new TimeEntryRequestedEvent('pipelinq', []);
		$query = new TimeEntriesRequestedEvent('pipelinq', ['a']);

		$service = $this->createMock(TimeEntryRequestService::class);
		$service->expects($this->once())->method('book')->with($booking);
		$service->expects($this->once())->method('read')->with($query);

		$listener = new TimeEntryRequestListener($service);
		$listener->handle($booking);
		$listener->handle($query);
		$listener->handle(new Event());
	}//end testEachCommandReachesItsSeam()
}//end class
