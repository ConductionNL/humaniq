<?php

/**
 * Numeric Ops
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The step ops that turn a number into a number: rates, brackets, bands,
 * tapers, accruals, quantising and clamping. `Vocabulary` adds the match,
 * expression and PHP step ops to them.
 *
 * @category Payroll
 * @package  OCA\Humaniq\Payroll\Dsl\Ops
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll\Dsl\Ops;

use OCA\Humaniq\Payroll\Dsl\RefResolver;
use OCA\Humaniq\Payroll\Dsl\Rounder;

/**
 * Builds the numeric step ops of the DSL vocabulary.
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-002
 */
final class NumericOps {

	/**
	 * @param RefResolver $refs    Resolves `$ref` operands against the run context.
	 * @param Rounder     $rounder The shared cent rounder.
	 */
	public function __construct(
		private readonly RefResolver $refs,
		private readonly Rounder $rounder,
	) {

	}//end __construct()

	/**
	 * The numeric ops, in registration order.
	 *
	 * @return array<int, StepOpInterface>
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-002
	 */
	public function ops(): array {
		return [
			new RateOp($this->refs),
			new CappedRateOp($this->refs),
			new BracketOp($this->refs),
			new BandOp($this->refs),
			new TaperOp($this->refs),
			new PiecewiseAccrueOp($this->refs, $this->rounder),
			new QuantizeOp($this->refs),
			new ClampOp($this->refs),
		];
	}//end ops()

}//end class
