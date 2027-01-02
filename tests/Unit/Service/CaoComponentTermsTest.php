<?php

/**
 * Unit tests for CaoComponentTerms: overrides that do not apply.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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
 * @spec openspec/specs/payroll-cao-components/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CaoComponentTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An override of a component the contract does not name, or one that is no
 * set of figures, is ignored and needs no reason.
 */
#[CoversClass(\OCA\Humaniq\Service\CaoComponentTerms::class)]
#[UsesClass(\OCA\Humaniq\Standards\CaoComponents::class)]
#[UsesClass(\OCA\Humaniq\Standards\CaoRegistry::class)]
#[UsesClass(\OCA\Humaniq\Standards\CaoFileShape::class)]
class CaoComponentTermsTest extends TestCase {

	/**
	 * Ignored overrides leave the agreement's figures and need no reason.
	 *
	 * @return void
	 */
	public function testOverridesThatDoNotApplyAreIgnored(): void {
		$terms = new CaoComponentTerms();
		$plain = $terms->resolve(['cao' => 'cao-voorbeeld', 'caoComponents' => ['ploegentoeslag']]);

		$ignored = $terms->resolve(
			[
				'cao' => 'cao-voorbeeld',
				'caoComponents' => ['ploegentoeslag'],
				'caoComponentOverrides' => ['nachttoeslag' => ['pct' => 50], 'ploegentoeslag' => '12%', 7 => []],
			]
		);

		self::assertSame([], $plain['unresolved']);
		self::assertCount(1, $plain['components']);
		self::assertSame($plain, $ignored);
	}//end testOverridesThatDoNotApplyAreIgnored()

}//end class
