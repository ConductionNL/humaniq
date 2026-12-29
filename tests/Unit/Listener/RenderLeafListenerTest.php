<?php

/**
 * Tests for RenderLeafListener.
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

use OCA\Humaniq\Listener\RegisterAgendaLeafListener;
use OCA\Humaniq\Listener\RegisterHoursLeafListener;
use OCA\Humaniq\Listener\RenderLeafListener;
use OCA\OpenRegister\Event\RegisterLeafProvidersEvent;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use OCP\EventDispatcher\Event;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A render-only leaf is registered with the leaf catalogue under its own identity, and a
 * failure in one leaf never takes the catalogue down.
 */
#[CoversClass(\OCA\Humaniq\Listener\RenderLeafListener::class)]
#[UsesClass(\OCA\Humaniq\Listener\RegisterHoursLeafListener::class)]
#[UsesClass(\OCA\Humaniq\Listener\RegisterAgendaLeafListener::class)]
class RenderLeafListenerTest extends TestCase {

	/**
	 * A translator that marks what it translated.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:' . $text);

		return $l10n;
	}//end l10n()

	/**
	 * The hours leaf is registered once, with its id, translated label, icon, group and app.
	 *
	 * @return void
	 */
	public function testTheHoursLeafIsRegisteredWithItsOwnIdentity(): void {
		$event = new RegisterLeafProvidersEvent();
		(new RegisterHoursLeafListener($this->l10n(), $this->createMock(LoggerInterface::class)))->handle($event);

		$leaves = $event->getLeaves();
		$this->assertCount(1, $leaves);
		$this->assertNull($leaves[0]['provider'], 'a render-only leaf has no integration provider');
		$descriptor = $leaves[0]['descriptor'];
		$this->assertInstanceOf(LeafDescriptor::class, $descriptor);
		$this->assertSame('humaniq-hours', $descriptor->id);
		$this->assertSame('nl:Hours', $descriptor->label);
		$this->assertSame('ClockOutline', $descriptor->icon);
		$this->assertSame('workflow', $descriptor->group);
		$this->assertSame('humaniq', $descriptor->requiredApp);
		$this->assertSame('hours', $descriptor->referenceType);
		$this->assertSame(RegisterHoursLeafListener::SURFACES, $descriptor->surfaces);
	}//end testTheHoursLeafIsRegisteredWithItsOwnIdentity()

	/**
	 * The agenda leaf is its own leaf, not a copy of the hours one.
	 *
	 * @return void
	 */
	public function testTheAgendaLeafIsRegisteredUnderItsOwnId(): void {
		$event = new RegisterLeafProvidersEvent();
		(new RegisterAgendaLeafListener($this->l10n(), $this->createMock(LoggerInterface::class)))->handle($event);

		$descriptor = $event->getLeaves()[0]['descriptor'];
		$this->assertSame('humaniq-agenda', $descriptor->id);
		$this->assertSame('nl:Agenda', $descriptor->label);
		$this->assertSame('agenda', $descriptor->referenceType);
	}//end testTheAgendaLeafIsRegisteredUnderItsOwnId()

	/**
	 * Any other event is ignored: nothing is registered and nothing is logged.
	 *
	 * @return void
	 */
	public function testAnotherEventRegistersNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$listener = new RegisterHoursLeafListener($this->l10n(), $logger);

		$listener->handle(new Event());

		$this->addToAssertionCount(1);
	}//end testAnotherEventRegistersNothing()

	/**
	 * A leaf that cannot be described is logged and skipped; the event is left alone.
	 *
	 * @return void
	 */
	public function testAFailingLeafIsLoggedAndSkippedWithoutThrowing(): void {
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(static function (string $message) use (&$logged): void {
			$logged[] = $message;
		});
		$listener = new class($this->l10n(), $logger) extends RenderLeafListener {

			public const LEAF_ID = 'humaniq-broken';

			/**
			 * Always fails, as a leaf whose descriptor cannot be built would.
			 *
			 * @param array $arguments The identity, kinds and availability.
			 * @param array $rendering The surfaces and reference type.
			 *
			 * @return LeafDescriptor
			 */
			protected function describe(array $arguments, array $rendering): LeafDescriptor {
				throw new RuntimeException('no descriptor today');
			}//end describe()
		};
		$event = new RegisterLeafProvidersEvent();

		$listener->handle($event);

		$this->assertSame([], $event->getLeaves());
		$this->assertSame(['Humaniq could not register the humaniq-broken leaf: no descriptor today'], $logged);
	}//end testAFailingLeafIsLoggedAndSkippedWithoutThrowing()
}//end class
