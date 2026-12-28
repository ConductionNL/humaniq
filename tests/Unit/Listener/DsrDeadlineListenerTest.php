<?php

/**
 * DsrDeadlineListener: the deadline is one calendar month after the received date.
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\DsrDeadlineListener;
use OCA\Humaniq\Service\OrgLookupInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/avg-dsr/spec.md#requirement-a-dsrrequest-schema-shall-model-the-avg-data-subject-rights-request-lifecycle-req-dsr-001
 */
class DsrDeadlineListenerTest extends TestCase {

	/**
	 * A listener whose gateway names every schema id as its own slug.
	 *
	 * @return DsrDeadlineListener
	 */
	private function listener(): DsrDeadlineListener {
		$gateway = $this->createMock(OrgLookupInterface::class);
		$gateway->method('resolveSchemaSlug')->willReturnArgument(0);

		return new DsrDeadlineListener(gateway: $gateway);
	}//end listener()

	/**
	 * An object of a schema.
	 *
	 * @param string               $schema The schema slug.
	 * @param array<string, mixed> $data   The object data.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('dsr-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * The scenario: received 2026-07-16, deadline 2026-08-16, whatever deadline the form sent.
	 *
	 * @return void
	 */
	public function testTheDeadlineIsOneCalendarMonthAfterTheReceivedDate(): void {
		$event = new ObjectCreatingEvent(self::entity('DsrRequest', ['right' => 'inzage', 'receivedDate' => '2026-07-16', 'deadlineDate' => '2026-12-31']));

		$this->listener()->handle($event);

		self::assertSame(['deadlineDate' => '2026-08-16'], $event->getModifiedData());
	}//end testTheDeadlineIsOneCalendarMonthAfterTheReceivedDate()

	/**
	 * A corrected received date moves the deadline with it.
	 *
	 * @return void
	 */
	public function testAnEditOfTheReceivedDateMovesTheDeadline(): void {
		$old   = self::entity('DsrRequest', ['receivedDate' => '2026-07-16', 'deadlineDate' => '2026-08-16']);
		$new   = self::entity('DsrRequest', ['receivedDate' => '2026-07-20', 'deadlineDate' => '2026-08-16']);
		$event = new ObjectUpdatingEvent($new, $old);

		$this->listener()->handle($event);

		self::assertSame(['deadlineDate' => '2026-08-20'], $event->getModifiedData());
	}//end testAnEditOfTheReceivedDateMovesTheDeadline()

	/**
	 * Another schema, a missing received date and another event change nothing.
	 *
	 * @return void
	 */
	public function testNothingElseIsTouched(): void {
		$other = new ObjectCreatingEvent(self::entity('LeaveRequest', ['receivedDate' => '2026-07-16']));
		$this->listener()->handle($other);
		self::assertSame([], $other->getModifiedData());

		$undated = new ObjectCreatingEvent(self::entity('DsrRequest', ['right' => 'inzage']));
		$this->listener()->handle($undated);
		self::assertSame([], $undated->getModifiedData());

		$this->listener()->handle(new Event());
		$this->addToAssertionCount(1);
	}//end testNothingElseIsTouched()

	/**
	 * Received dates and their deadlines, month ends included.
	 *
	 * @return array<string, array{string, string|null}>
	 */
	public static function dates(): array {
		return [
			'the scenario'               => ['2026-07-16', '2026-08-16'],
			'into the next year'         => ['2026-12-15', '2027-01-15'],
			'31 January, short February' => ['2026-01-31', '2026-02-28'],
			'31 January, leap February'  => ['2028-01-31', '2028-02-29'],
			'31 March into April'        => ['2026-03-31', '2026-04-30'],
			'a time part is ignored'     => ['2026-07-16T09:30:00+02:00', '2026-08-16'],
			'not a date'                 => ['yesterday', null],
			'an impossible date'         => ['2026-02-30', null],
			'empty'                      => ['', null],
		];
	}//end dates()

	/**
	 * One calendar month, clamped to the last day of a shorter month.
	 *
	 * @param string      $received The received date.
	 * @param string|null $deadline The expected deadline.
	 *
	 * @return void
	 */
	#[DataProvider('dates')]
	public function testDeadlineFor(string $received, ?string $deadline): void {
		self::assertSame($deadline, DsrDeadlineListener::deadlineFor(receivedDate: $received));
	}//end testDeadlineFor()
}//end class
