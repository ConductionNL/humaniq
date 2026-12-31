<?php

/**
 * Tests for the KeepsReadableRows trait.
 *
 * Pins what an ObjectService answer is reduced to: the arrays and the serialised entities
 * stay, anything else is left out, and an answer that is no list gives an empty list.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Support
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
 * @spec exclude object row plumbing shared by services, no behavioural spec surface.
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use OCA\Humaniq\Support\KeepsReadableRows;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * KeepsReadableRows keeps the rows of an answer that can be read as arrays.
 */
#[CoversTrait(KeepsReadableRows::class)]
class KeepsReadableRowsTest extends TestCase {

	/**
	 * A host of the trait that exposes its private method.
	 *
	 * @return object
	 */
	private function host(): object {
		return new class () {
			use KeepsReadableRows;

			/**
			 * @param mixed $rows The answer.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function rows(mixed $rows): array {
				return $this->normaliseRows($rows);
			}//end rows()

		};
	}//end host()

	/**
	 * An entity that serialises to a row.
	 *
	 * @param array<string, mixed> $data What it serialises to.
	 *
	 * @return object
	 */
	private function entity(array $data): object {
		return new class ($data) implements \JsonSerializable {

			/**
			 * @param array<string, mixed> $data What it serialises to.
			 */
			public function __construct(private readonly array $data) {
			}//end __construct()

			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}//end jsonSerialize()

		};
	}//end entity()

	/**
	 * Arrays stay as they are and entities are serialised, in the order given.
	 *
	 * @return void
	 */
	public function testArraysStayAndEntitiesAreSerialised(): void {
		$rows = $this->host()->rows([['id' => 'a'], $this->entity(['id' => 'b']), ['id' => 'c']]);

		$this->assertSame([['id' => 'a'], ['id' => 'b'], ['id' => 'c']], $rows);
	}//end testArraysStayAndEntitiesAreSerialised()

	/**
	 * Anything that is neither an array nor a serialisable entity is left out, and the list is renumbered.
	 *
	 * @return void
	 */
	public function testOtherValuesAreLeftOutAndTheListIsRenumbered(): void {
		$rows = $this->host()->rows(['text', 7, null, new \stdClass(), ['id' => 'a'], true]);

		$this->assertSame([['id' => 'a']], $rows);
	}//end testOtherValuesAreLeftOutAndTheListIsRenumbered()

	/**
	 * An answer that is no list gives an empty list.
	 *
	 * @return void
	 */
	public function testAnAnswerThatIsNoListGivesAnEmptyList(): void {
		$host = $this->host();

		$this->assertSame([], $host->rows(null));
		$this->assertSame([], $host->rows('rows'));
		$this->assertSame([], $host->rows($this->entity(['id' => 'a'])));
		$this->assertSame([], $host->rows([]));
	}//end testAnAnswerThatIsNoListGivesAnEmptyList()
}//end class
