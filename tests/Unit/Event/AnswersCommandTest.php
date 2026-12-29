<?php

/**
 * AnswersCommand: the answer or refusal a command event carries back to its sender.
 *
 * @category Tests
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
 * An answer and a refusal replace each other; either one marks the command handled.
 */
class AnswersCommandTest extends TestCase {

	/**
	 * A command event using the trait.
	 *
	 * @return object
	 */
	private function command(): object {
		return new class {
			use AnswersCommand;
		};
	}//end command()

	/**
	 * A fresh command is unhandled and carries nothing.
	 *
	 * @return void
	 */
	public function testFreshCommandIsUnhandled(): void {
		$command = $this->command();

		self::assertFalse($command->isHandled());
		self::assertNull($command->getResult());
		self::assertNull($command->getRefusal());
	}//end testFreshCommandIsUnhandled()

	/**
	 * An answer marks it handled and clears an earlier refusal.
	 *
	 * @return void
	 */
	public function testAnswerReplacesARefusal(): void {
		$command = $this->command();
		$command->refuse('forbidden', 'Not your time entry.');

		$command->setAnswer(['id' => 'te-1']);

		self::assertTrue($command->isHandled());
		self::assertSame(['id' => 'te-1'], $command->getResult());
		self::assertNull($command->getRefusal());
	}//end testAnswerReplacesARefusal()

	/**
	 * A refusal marks it handled and clears an earlier answer.
	 *
	 * @return void
	 */
	public function testRefusalReplacesAnAnswer(): void {
		$command = $this->command();
		$command->setAnswer(['id' => 'te-1']);

		$command->refuse('locked', 'The period is closed.');

		self::assertTrue($command->isHandled());
		self::assertNull($command->getResult());
		self::assertSame(['code' => 'locked', 'reason' => 'The period is closed.'], $command->getRefusal());
	}//end testRefusalReplacesAnAnswer()
}//end class
