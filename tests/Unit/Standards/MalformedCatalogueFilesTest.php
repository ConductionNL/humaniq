<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Standards\CaoRegistry;
use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * A rule file or CAO file that is not well formed is skipped; the rest of
 * the catalogue still loads.
 */
#[CoversClass(\OCA\Humaniq\Standards\RuleCatalogue::class)]
#[CoversClass(\OCA\Humaniq\Standards\CaoRegistry::class)]
#[UsesClass(\OCA\Humaniq\Standards\CaoFileShape::class)]
class MalformedCatalogueFilesTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->clearCaches();
	}//end setUp()

	protected function tearDown(): void {
		FunctionShadow::reset();
		$this->clearCaches();
		parent::tearDown();
	}//end tearDown()

	private function clearCaches(): void {
		(new ReflectionProperty(RuleCatalogue::class, 'cache'))->setValue(null, null);
		CaoRegistry::reset();
	}//end clearCaches()

	public function testMalformedRuleFilesAndRulesAreSkipped(): void {
		$full = RuleCatalogue::all();
		$labour = array_values(array_filter($full, static fn (array $rule): bool => in_array($rule, (json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Standards/rules/labour.json'), true)['rules']), true)));
		self::assertNotSame([], $labour, 'labour.json ships well-formed rules');
		$this->clearCaches();

		FunctionShadow::override(
			'file_get_contents',
			static function (array $args, callable $real): string|false {
				$name = basename((string)$args[0]);
				if ($name === 'labour.json') {
					return '{not json';
				}

				if ($name === 'loonbeslag.json') {
					$decoded = json_decode($real(...$args), true);
					$valid = $decoded['rules'][0];
					$noSource = $valid;
					$noSource['source'] = '';
					$decoded['rules'] = ['not a rule', $noSource, $valid];
					return json_encode($decoded);
				}

				return $real(...$args);
			}
		);

		$rules = RuleCatalogue::all();
		$ids = array_column($rules, 'id');

		foreach ($labour as $rule) {
			self::assertNotContains($rule['id'], $ids, 'the unparsable labour.json contributes nothing');
		}

		self::assertNotContains('not a rule', $rules);
		self::assertCount(count(array_unique($ids)), $ids, 'the rule without a source is skipped, only the valid copy remains');
	}//end testMalformedRuleFilesAndRulesAreSkipped()

	public function testAMalformedCaoFileIsSkipped(): void {
		$available = CaoRegistry::availableCaos();
		self::assertNotSame([], $available, 'the app ships CAO files');
		$first = (string)array_key_first($available);
		$this->clearCaches();

		FunctionShadow::override('file_get_contents', static fn (array $args, callable $real): string|false => str_starts_with(basename((string)$args[0]), 'cao-') && json_decode($real(...$args), true)['id'] === $first ? '{"id": "' . $first . '"}' : $real(...$args));

		self::assertNull(CaoRegistry::get($first));
		self::assertCount(count($available) - 1, CaoRegistry::availableCaos());
	}//end testAMalformedCaoFileIsSkipped()
}//end class
