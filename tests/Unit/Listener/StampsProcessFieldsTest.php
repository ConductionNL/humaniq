<?php

/**
 * The shared dispatch, refusal, clock and trimming of the process-stamp listeners.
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
 * @spec openspec/specs/leave-approval-steps/spec.md#requirement-every-leave-decision-shall-be-stamped-on-the-request-by-the-server-req-las-001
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
 * Create and update events reach the right hook, a throwing hook refuses the write
 * and is logged, and the helpers trim, refuse and stamp the clock as documented.
 *
 * @spec openspec/specs/leave-approval-steps/spec.md#requirement-every-leave-decision-shall-be-stamped-on-the-request-by-the-server-req-las-001
 */
class StampsProcessFieldsTest extends TestCase {

	/**
	 * A host class that records which hook ran, optionally throwing from it.
	 *
	 * @param LoggerInterface $logger The logger the trait writes to.
	 * @param bool            $throw  Whether the hooks throw.
	 *
	 * @return object
	 */
	private function host(LoggerInterface $logger, bool $throw=false): object {
		return new class($logger, $throw) {

			use StampsProcessFields;

			private const STAMP_FAILURE = 'stamp failed';

			private const STAMP_REFUSAL = 'Could not stamp.';

			/** @var string[] */
			public array $calls = [];

			public function __construct(private readonly LoggerInterface $logger, private readonly bool $throw) {
			}

			private function stampCreating(Event $event): void {
				$this->calls[] = 'creating';
				if ($this->throw === true) {
					throw new \RuntimeException('boom');
				}
			}

			private function stampUpdating(Event $event): void {
				$this->calls[] = 'updating';
				if ($this->throw === true) {
					throw new \RuntimeException('boom');
				}
			}

			public function run(Event $event): void {
				$this->stampOrRefuse(event: $event);
			}

			public function clock(): string {
				return $this->now();
			}

			public function trim(mixed $value): ?string {
				return self::nullableTrim($value);
			}

			public function refuseWith(object $event, string $message): void {
				$this->refuse(event: $event, message: $message);
			}
		};
	}//end host()

	public function testACreateEventReachesStampCreatingOnly(): void {
		$host = $this->host($this->createMock(LoggerInterface::class));
		$host->run(new ObjectCreatingEvent(new ObjectEntity()));

		$this->assertSame(['creating'], $host->calls);
	}

	public function testAnUpdateEventReachesStampUpdatingOnly(): void {
		$host = $this->host($this->createMock(LoggerInterface::class));
		$host->run(new ObjectUpdatingEvent(new ObjectEntity(), new ObjectEntity()));

		$this->assertSame(['updating'], $host->calls);
	}

	public function testAnUnrelatedEventIsIgnored(): void {
		$host = $this->host($this->createMock(LoggerInterface::class));
		$host->run(new Event());

		$this->assertSame([], $host->calls);
	}

	public function testAThrowingHookIsLoggedAndRefusesTheWrite(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('stamp failed', ['exception' => 'boom']);
		$host  = $this->host($logger, true);
		$event = new ObjectCreatingEvent(new ObjectEntity());

		$host->run($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(['message' => 'Could not stamp.'], $event->getErrors());
	}

	public function testRefuseStopsPropagationOnAnEventThatCanBeStopped(): void {
		$host  = $this->host($this->createMock(LoggerInterface::class));
		$event = new ObjectCreatingEvent(new ObjectEntity());

		$host->refuseWith($event, 'No.');

		$this->assertTrue($event->isPropagationStopped());
	}

	public function testRefuseToleratesAnObjectWithoutRefusalMethods(): void {
		$host = $this->host($this->createMock(LoggerInterface::class));

		$host->refuseWith(new \stdClass(), 'No.');

		$this->addToAssertionCount(1);
	}

	public function testNowIsAnIsoUtcTimestamp(): void {
		$host = $this->host($this->createMock(LoggerInterface::class));

		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $host->clock());
	}

	public function testNullableTrimTrimsAndTurnsEmptyIntoNull(): void {
		$host = $this->host($this->createMock(LoggerInterface::class));

		$this->assertSame('abc', $host->trim('  abc '));
		$this->assertNull($host->trim('   '));
		$this->assertNull($host->trim(null));
		$this->assertSame('7', $host->trim(7));
	}
}
