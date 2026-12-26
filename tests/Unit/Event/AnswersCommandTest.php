<?php

/**
 * The answer-or-refuse state of a command event.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Event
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

namespace OCA\Humaniq\Tests\Unit\Event;

use OCA\Humaniq\Event\AnswersCommand;
use PHPUnit\Framework\TestCase;

/**
 * A command is unhandled until it is answered or refused, and the last of the two wins.
 */
class AnswersCommandTest extends TestCase {

	/**
	 * A fresh command that uses the trait.
	 *
	 * @return object
	 */
	private function command(): object {
		return new class {

			use AnswersCommand;
		};
	}//end command()

	public function testAFreshCommandIsUnhandled(): void {
		$command = $this->command();

		$this->assertFalse($command->isHandled());
		$this->assertNull($command->getResult());
		$this->assertNull($command->getRefusal());
	}

	public function testAnAnswerIsHandledAndReadable(): void {
		$command = $this->command();
		$command->setAnswer(['ok' => true]);

		$this->assertTrue($command->isHandled());
		$this->assertSame(['ok' => true], $command->getResult());
		$this->assertNull($command->getRefusal());
	}

	public function testARefusalIsHandledAndCarriesCodeAndReason(): void {
		$command = $this->command();
		$command->refuse('no-access', 'Not allowed.');

		$this->assertTrue($command->isHandled());
		$this->assertSame(['code' => 'no-access', 'reason' => 'Not allowed.'], $command->getRefusal());
		$this->assertNull($command->getResult());
	}

	public function testARefusalAfterAnAnswerReplacesIt(): void {
		$command = $this->command();
		$command->setAnswer(['ok' => true]);
		$command->refuse('late', 'Too late.');

		$this->assertNull($command->getResult());
		$this->assertSame('late', $command->getRefusal()['code']);
	}

	public function testAnAnswerAfterARefusalReplacesIt(): void {
		$command = $this->command();
		$command->refuse('early', 'Too early.');
		$command->setAnswer([]);

		$this->assertNull($command->getRefusal());
		$this->assertSame([], $command->getResult());
		$this->assertTrue($command->isHandled());
	}
}
