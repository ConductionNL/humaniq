<?php

/**
 * Unit tests for ReferenceAuditRun: the owner ids one audit run knows.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Command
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
 * @spec openspec/specs/multi-administratie/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use OCA\Humaniq\Command\ReferenceAuditRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Every owner id under any identity key is known; nothing else is.
 */
#[CoversClass(\OCA\Humaniq\Command\ReferenceAuditRun::class)]
class ReferenceAuditRunTest extends TestCase {

	/**
	 * Owner ids from every identity key are known, and the run keeps its inputs.
	 *
	 * @return void
	 */
	public function testEveryOwnerIdIsKnown(): void {
		$output = new BufferedOutput();
		$run = new ReferenceAuditRun(objectService: null, output: $output, write: true, owners: ['EMP-0001' => ['emp-1'], 'emp-2' => ['emp-2', 'emp-2b']]);

		self::assertTrue($run->knowsOwner('emp-1'));
		self::assertTrue($run->knowsOwner('emp-2b'));
		self::assertFalse($run->knowsOwner('EMP-0001'), 'an identity key is not itself an owner id');
		self::assertFalse($run->knowsOwner('emp-3'));
		self::assertTrue($run->write);
		self::assertSame($output, $run->output);
	}//end testEveryOwnerIdIsKnown()

	/**
	 * Without a readable owner register no owner is known.
	 *
	 * @return void
	 */
	public function testWithoutOwnersNothingIsKnown(): void {
		$run = new ReferenceAuditRun(objectService: null, output: new BufferedOutput(), write: false, owners: []);

		self::assertFalse($run->knowsOwner('emp-1'));
		self::assertSame([], $run->owners);
	}//end testWithoutOwnersNothingIsKnown()

}//end class
