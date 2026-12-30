<?php

/**
 * Tests for PreSaveEvents, the entity lookup and write refusal of the object listeners.
 *
 * Pins which object an event is about (the object of a create, the new object of an
 * update, nothing for any other event) and that a refusal stops the write and carries its
 * message, while an event that cannot carry both is left alone.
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
 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\PreSaveEvents;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * PreSaveEvents finds the entity of an object event and refuses a pre-save write.
 */
#[CoversClass(PreSaveEvents::class)]
class PreSaveEventsTest extends TestCase {

	/**
	 * A class that uses the trait and makes its helpers callable from the test.
	 *
	 * @return object
	 */
	private function subject(): object {
		return new class () {
			use PreSaveEvents {
				entityOf as public;
				refuse as public;
			}
		};
	}//end subject()

	/**
	 * A create event, before or after the save, is about the object it carries.
	 *
	 * @return void
	 */
	public function testACreateEventIsAboutItsObject(): void {
		$entity = new ObjectEntity();

		$this->assertSame($entity, $this->subject()->entityOf(new ObjectCreatingEvent($entity)));
		$this->assertSame($entity, $this->subject()->entityOf(new ObjectCreatedEvent($entity)));
	}//end testACreateEventIsAboutItsObject()

	/**
	 * An update event, before or after the save, is about the new object, not the old one.
	 *
	 * @return void
	 */
	public function testAnUpdateEventIsAboutTheNewObject(): void {
		$old = new ObjectEntity();
		$new = new ObjectEntity();

		$this->assertSame($new, $this->subject()->entityOf(new ObjectUpdatingEvent($new, $old)));
		$this->assertSame($new, $this->subject()->entityOf(new ObjectUpdatedEvent($new, $old)));
	}//end testAnUpdateEventIsAboutTheNewObject()

	/**
	 * Any other event is about no entity.
	 *
	 * @return void
	 */
	public function testAnotherEventIsAboutNoEntity(): void {
		$this->assertNull($this->subject()->entityOf(new class () extends Event {
		}));
	}//end testAnotherEventIsAboutNoEntity()

	/**
	 * A refusal sets the message as the error and stops the write.
	 *
	 * @return void
	 */
	public function testARefusalStopsTheWriteAndCarriesItsMessage(): void {
		$event = new ObjectCreatingEvent(new ObjectEntity());

		$this->subject()->refuse($event, 'The split must add up to 100%.');

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(['message' => 'The split must add up to 100%.'], $event->getErrors());
	}//end testARefusalStopsTheWriteAndCarriesItsMessage()

	/**
	 * An event that can carry an error but cannot be stopped is left alone.
	 *
	 * @return void
	 */
	public function testAnEventThatCannotBeStoppedIsLeftAlone(): void {
		$event = new class () {

			/**
			 * @var array<string, mixed>
			 */
			public array $errors = [];

			/**
			 * @param array<string, mixed> $errors The errors.
			 *
			 * @return void
			 */
			public function setErrors(array $errors): void {
				$this->errors = $errors;
			}//end setErrors()

		};

		$this->subject()->refuse($event, 'Refused.');

		$this->assertSame([], $event->errors);
	}//end testAnEventThatCannotBeStoppedIsLeftAlone()

	/**
	 * An event that can be stopped but cannot carry an error is left alone.
	 *
	 * @return void
	 */
	public function testAnEventThatCannotCarryAnErrorIsLeftAlone(): void {
		$event = new class () {

			/**
			 * @var bool
			 */
			public bool $stopped = false;

			/**
			 * @return void
			 */
			public function stopPropagation(): void {
				$this->stopped = true;
			}//end stopPropagation()

		};

		$this->subject()->refuse($event, 'Refused.');

		$this->assertFalse($event->stopped);
	}//end testAnEventThatCannotCarryAnErrorIsLeftAlone()
}//end class
