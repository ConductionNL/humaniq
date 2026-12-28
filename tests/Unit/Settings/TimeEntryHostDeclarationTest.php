<?php

/**
 * The shipped TimeEntry declares its host object with a checked format and one index over the pair.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Service\RegisterConfigReader;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Reads the register as it is imported (base plus every register.d fragment).
 *
 * @spec openspec/specs/time-entry-capture/spec.md#requirement-timeentry-declares-the-host-object-it-was-booked-on-req-tec-006
 */
#[CoversNothing]
class TimeEntryHostDeclarationTest extends TestCase {

	/**
	 * The merged TimeEntry schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function timeEntry(): array {
		$register = ((new RegisterConfigReader(new NullLogger()))->read()['data'] ?? []);

		return ($register['components']['schemas']['TimeEntry'] ?? []);
	}//end timeEntry()

	/**
	 * Whether a value passes the declared domainObjectType pattern, the way a JSON Schema validator reads it.
	 *
	 * @param string $value The candidate type literal.
	 *
	 * @return bool
	 */
	private static function typeMatches(string $value): bool {
		$pattern = (string)(self::timeEntry()['properties']['domainObjectType']['pattern'] ?? '');
		self::assertNotSame('', $pattern, 'domainObjectType declares a pattern');

		return preg_match('/' . str_replace('/', '\/', $pattern) . '/u', $value) === 1;
	}//end typeMatches()

	/**
	 * A filter on the pair runs on one composite index over both columns.
	 *
	 * @return void
	 */
	public function testThePairIsIndexedTogether(): void {
		$indexes = (self::timeEntry()['configuration']['x-openregister-indexes'] ?? []);

		self::assertContains(['domainObjectType', 'domainObjectRef'], $indexes);
	}//end testThePairIsIndexedTogether()

	/**
	 * The reference is a uuid, and both stay optional so an entry without a host remains valid.
	 *
	 * @return void
	 */
	public function testTheReferenceIsAUuidAndBothStayOptional(): void {
		$schema = self::timeEntry();

		self::assertSame('uuid', ($schema['properties']['domainObjectRef']['format'] ?? null));
		self::assertTrue($schema['properties']['domainObjectRef']['nullable'] ?? false);
		self::assertTrue($schema['properties']['domainObjectType']['nullable'] ?? false);
		self::assertNotContains('domainObjectType', ($schema['required'] ?? []));
		self::assertNotContains('domainObjectRef', ($schema['required'] ?? []));
	}//end testTheReferenceIsAUuidAndBothStayOptional()

	/**
	 * Type literals the pattern accepts and refuses.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public static function typeLiterals(): array {
		return [
			'a dossiq case'           => ['dossiq:case', true],
			'a camel-cased schema'    => ['pipelinq:billingTimeEntry', true],
			'a hyphenated app'        => ['open-register:object', true],
			'a wrongly cased app'     => ['Dossiq:Case', false],
			'no schema'               => ['dossiq:', false],
			'no separator'            => ['dossiqcase', false],
			'a second separator'      => ['dossiq:case:1', false],
			'a space in the app name' => ['dos siq:case', false],
		];
	}//end typeLiterals()

	/**
	 * The pattern accepts the `<app>:<schema>` literal and refuses a wrongly cased app id.
	 *
	 * @param string $value    The candidate type literal.
	 * @param bool   $accepted Whether the pattern should accept it.
	 *
	 * @return void
	 */
	#[DataProvider('typeLiterals')]
	public function testTheTypePatternAcceptsOnlyTheAppSchemaLiteral(string $value, bool $accepted): void {
		self::assertSame($accepted, self::typeMatches(value: $value));
	}//end testTheTypePatternAcceptsOnlyTheAppSchemaLiteral()
}//end class
