<?php

/**
 * Unit tests for StepHandlerRegistry: the phpStep handler allow-list.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll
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

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\Dsl\DslException;
use OCA\Humaniq\Payroll\JurisdictionStepHandlerInterface;
use OCA\Humaniq\Payroll\StepHandlerRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for StepHandlerRegistry.
 */
#[CoversClass(\OCA\Humaniq\Payroll\StepHandlerRegistry::class)]
class StepHandlerRegistryTest extends TestCase {

	/**
	 * Registered handlers resolve by their own name and are listed.
	 *
	 * @return void
	 */
	public function testRegisteredHandlersResolveByName(): void {
		$first = $this->handler('nl-first');
		$second = $this->handler('nl-second');
		$registry = new StepHandlerRegistry([$first, $second]);

		$this->assertTrue($registry->has('nl-first'));
		$this->assertFalse($registry->has('nl-third'));
		$this->assertSame($second, $registry->get('nl-second'));
		$this->assertSame(['nl-first', 'nl-second'], $registry->names());

	}//end testRegisteredHandlersResolveByName()

	/**
	 * An unknown name is refused, naming the allow-list.
	 *
	 * @return void
	 */
	public function testAnUnknownHandlerIsRefusedNamingTheAllowList(): void {
		$registry = new StepHandlerRegistry([$this->handler('nl-first')]);

		$this->expectException(DslException::class);
		$this->expectExceptionMessage('Pack: onbekende phpStep-handler "nl-evil" — niet op de allow-list (toegestaan: nl-first).');
		$registry->get('nl-evil');

	}//end testAnUnknownHandlerIsRefusedNamingTheAllowList()

	/**
	 * The empty allow-list humaniq ships says so in the refusal.
	 *
	 * @return void
	 */
	public function testTheEmptyAllowListSaysSo(): void {
		$this->expectException(DslException::class);
		$this->expectExceptionMessage('de allow-list is leeg: humaniq levert geen enkele handler mee');
		(new StepHandlerRegistry())->get('anything');

	}//end testTheEmptyAllowListSaysSo()

	/**
	 * A handler double with a fixed name.
	 *
	 * @param string $name The handler name.
	 *
	 * @return JurisdictionStepHandlerInterface
	 */
	private function handler(string $name): JurisdictionStepHandlerInterface {
		$handler = $this->createMock(JurisdictionStepHandlerInterface::class);
		$handler->method('name')->willReturn($name);

		return $handler;

	}//end handler()
}//end class
