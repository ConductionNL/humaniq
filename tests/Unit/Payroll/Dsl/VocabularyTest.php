<?php

/**
 * Unit tests for Vocabulary, the closed DSL vocabulary a pack runs on.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll\Dsl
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
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll\Dsl;

use OCA\Humaniq\Payroll\Dsl\DslException;
use OCA\Humaniq\Payroll\Dsl\StepContext;
use OCA\Humaniq\Payroll\Dsl\Vocabulary;
use OCA\Humaniq\Payroll\JurisdictionStepHandlerInterface;
use OCA\Humaniq\Payroll\StepHandlerRegistry;
use OCA\Humaniq\Payroll\TaxTables;
use PHPUnit\Framework\TestCase;

/**
 * The vocabulary holds exactly the eleven ops, one shared set of helpers,
 * and only the phpStep handlers it was built with.
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-002
 */
class VocabularyTest extends TestCase {

	/**
	 * The op registry holds exactly the closed set of eleven ops.
	 *
	 * @return void
	 */
	public function testTheOpRegistryHoldsExactlyTheClosedSet(): void {
		$names = (new Vocabulary())->ops()->names();
		sort($names);

		$this->assertSame(
			[
				'band',
				'bracket',
				'cappedRate',
				'clamp',
				'expr',
				'match',
				'phpStep',
				'piecewiseAccrue',
				'quantize',
				'rate',
				'taper',
			],
			$names
		);

	}//end testTheOpRegistryHoldsExactlyTheClosedSet()

	/**
	 * Every accessor hands out the one instance the vocabulary built.
	 *
	 * @return void
	 */
	public function testEveryAccessorReturnsTheSameInstance(): void {
		$vocabulary = new Vocabulary();

		$this->assertSame($vocabulary->ops(), $vocabulary->ops());
		$this->assertSame($vocabulary->refs(), $vocabulary->refs());
		$this->assertSame($vocabulary->predicates(), $vocabulary->predicates());
		$this->assertSame($vocabulary->rounder(), $vocabulary->rounder());
		$this->assertSame($vocabulary->expr(), $vocabulary->expr());

	}//end testEveryAccessorReturnsTheSameInstance()

	/**
	 * Two vocabularies share nothing: each builds its own helpers.
	 *
	 * @return void
	 */
	public function testTwoVocabulariesDoNotShareHelpers(): void {
		$first = new Vocabulary();
		$second = new Vocabulary();

		$this->assertNotSame($first->ops(), $second->ops());
		$this->assertNotSame($first->refs(), $second->refs());

	}//end testTwoVocabulariesDoNotShareHelpers()

	/**
	 * An op from the registry resolves references in the run context.
	 *
	 * @return void
	 */
	public function testARegisteredOpResolvesReferences(): void {
		$ctx = $this->context();
		$ctx->setStep('gross', 100000);

		$value = (new Vocabulary())->ops()->get('rate')->evaluate(
			[
				'base' => '@step.gross',
				'rate' => 8,
			],
			$ctx
		);

		$this->assertSame(8000, $value);

	}//end testARegisteredOpResolvesReferences()

	/**
	 * Without a registry, phpStep has no handlers and refuses every name.
	 *
	 * @return void
	 */
	public function testTheDefaultVocabularyAllowsNoPhpStepHandler(): void {
		$this->expectException(DslException::class);
		$this->expectExceptionMessage('onbekende phpStep-handler "anything"');

		(new Vocabulary())->ops()->get('phpStep')->evaluate(['handler' => 'anything'], $this->context());

	}//end testTheDefaultVocabularyAllowsNoPhpStepHandler()

	/**
	 * A handler in the registry given to the vocabulary is the one phpStep runs.
	 *
	 * @return void
	 */
	public function testPhpStepRunsAHandlerFromTheGivenRegistry(): void {
		$handler = new class implements JurisdictionStepHandlerInterface {

			/**
			 * @return string
			 */
			public function name(): string {
				return 'double';
			}//end name()

			/**
			 * @param array<string, mixed> $params The params.
			 * @param StepContext $ctx The run context.
			 *
			 * @return int|float
			 */
			public function handle(array $params, StepContext $ctx): int|float {
				return ((int) $params['value'] * 2);
			}//end handle()
		};

		$vocabulary = new Vocabulary(new StepHandlerRegistry([$handler]));

		$value = $vocabulary->ops()->get('phpStep')->evaluate(
			[
				'handler' => 'double',
				'params'  => ['value' => 21],
			],
			$this->context()
		);

		$this->assertSame(42, $value);

	}//end testPhpStepRunsAHandlerFromTheGivenRegistry()

	/**
	 * A run context on the shipped 2026 tables.
	 *
	 * @return StepContext
	 */
	private function context(): StepContext {
		return new StepContext([], TaxTables::load('nl-2026'), '2026-05', ['currency' => 'EUR']);

	}//end context()
}//end class
