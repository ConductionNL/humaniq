<?php

/**
 * StampsProcessFields: the shared dispatch and refusal of the process-stamp listeners.
 *
 * @category Tests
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

use OCA\Humaniq\Listener\StampsProcessFields;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A host for the trait that records which stamp ran, or fails on demand.
 */
final class ProcessStampHost {
	use StampsProcessFields {
		stampOrRefuse as public;
		now as public;
		nullableTrim as public;
	}

	private const STAMP_FAILURE = 'stamp failed';

	private const STAMP_REFUSAL = 'The record could not be stamped.';

	/**
	 * The stamps that ran, in order.
	 *
	 * @var array<int, string>
	 */
	public array $ran = [];

	/**
	 * Build the host.
	 *
	 * @param LoggerInterface $logger The logger.
	 * @param bool $fail Whether a stamp throws.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly bool $fail = false,
	) {
	}//end __construct()

	/**
	 * Record the creating stamp.
	 *
	 * @param ObjectCreatingEvent $event The event.
	 *
	 * @return void
	 */
	private function stampCreating(ObjectCreatingEvent $event): void {
		if ($this->fail === true) {
			throw new \RuntimeException('no schema');
		}

		$this->ran[] = 'creating';
	}//end stampCreating()

	/**
	 * Record the updating stamp.
	 *
	 * @param ObjectUpdatingEvent $event The event.
	 *
	 * @return void
	 */
	private function stampUpdating(ObjectUpdatingEvent $event): void {
		if ($this->fail === true) {
			throw new \RuntimeException('no schema');
		}

		$this->ran[] = 'updating';
	}//end stampUpdating()
}//end class

/**
 * Which stamp a pre-save event gets, and what a failing stamp does.
 */
class StampsProcessFieldsTest extends TestCase {

	/**
	 * A creating event runs the creating stamp only, and stays open.
	 *
	 * @return void
	 */
	public function testCreatingEventRunsTheCreatingStamp(): void {
		$host = new ProcessStampHost(logger: $this->createMock(LoggerInterface::class));
		$event = new ObjectCreatingEvent(new ObjectEntity());

		$host->stampOrRefuse($event);

		self::assertSame(['creating'], $host->ran);
		self::assertFalse($event->isPropagationStopped());
		self::assertSame([], $event->getErrors());
	}//end testCreatingEventRunsTheCreatingStamp()

	/**
	 * An updating event runs the updating stamp only.
	 *
	 * @return void
	 */
	public function testUpdatingEventRunsTheUpdatingStamp(): void {
		$host = new ProcessStampHost(logger: $this->createMock(LoggerInterface::class));

		$host->stampOrRefuse(new ObjectUpdatingEvent(new ObjectEntity()));

		self::assertSame(['updating'], $host->ran);
	}//end testUpdatingEventRunsTheUpdatingStamp()

	/**
	 * Any other event is left alone.
	 *
	 * @return void
	 */
	public function testOtherEventIsIgnored(): void {
		$host = new ProcessStampHost(logger: $this->createMock(LoggerInterface::class));

		$host->stampOrRefuse(new Event());

		self::assertSame([], $host->ran);
	}//end testOtherEventIsIgnored()

	/**
	 * A failing stamp is logged and refuses the save with the refusal message.
	 *
	 * @return void
	 */
	public function testFailingStampRefusesTheSave(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with('stamp failed', ['exception' => 'no schema']);
		$host = new ProcessStampHost(logger: $logger, fail: true);
		$event = new ObjectCreatingEvent(new ObjectEntity());

		$host->stampOrRefuse($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(['message' => 'The record could not be stamped.'], $event->getErrors());
	}//end testFailingStampRefusesTheSave()

	/**
	 * The stamp time is UTC in the stored ISO form.
	 *
	 * @return void
	 */
	public function testNowIsUtcIso(): void {
		$host = new ProcessStampHost(logger: $this->createMock(LoggerInterface::class));

		$now = $host->now();

		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $now);
		self::assertEqualsWithDelta(time(), strtotime($now), 5);
	}//end testNowIsUtcIso()

	/**
	 * Blank values become null, others are trimmed.
	 *
	 * @return void
	 */
	public function testNullableTrim(): void {
		self::assertNull(ProcessStampHost::nullableTrim(null));
		self::assertNull(ProcessStampHost::nullableTrim('   '));
		self::assertSame('alice', ProcessStampHost::nullableTrim(' alice '));
		self::assertSame('42', ProcessStampHost::nullableTrim(42));
	}//end testNullableTrim()
}//end class
