<?php

/**
 * Unit tests for CaoCorpus.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Standards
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
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Standards\CaoCorpus;
use OCA\Humaniq\Standards\CaoRegistry;
use PHPUnit\Framework\TestCase;

/**
 * The corpus reader returns what the CAO registry holds.
 *
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-001
 */
class CaoCorpusTest extends TestCase {

	/**
	 * Every CAO the registry lists can be fetched by id, and the list matches the registry's.
	 *
	 * @return void
	 */
	public function testEveryListedCaoCanBeFetched(): void {
		$corpus = new CaoCorpus();
		$available = $corpus->availableCaos();

		$this->assertSame(CaoRegistry::availableCaos(), $available);
		$this->assertNotEmpty($available);
		foreach (array_keys($available) as $caoId) {
			$this->assertIsArray($corpus->get((string)$caoId));
		}
	}//end testEveryListedCaoCanBeFetched()

	/**
	 * An unknown CAO has no document, no minimums and no components.
	 *
	 * @return void
	 */
	public function testAnUnknownCaoHasNothing(): void {
		$corpus = new CaoCorpus();

		$this->assertNull($corpus->get('no-such-cao'));
		$this->assertNull($corpus->minMonthlyWageCents('no-such-cao', 'A'));
		$this->assertNull($corpus->minLeaveHours('no-such-cao', 36.0));
		$this->assertSame([], $corpus->declaredComponents('no-such-cao'));
	}//end testAnUnknownCaoHasNothing()

	/**
	 * A stated scale minimum is the registry's figure.
	 *
	 * @return void
	 */
	public function testAStatedScaleMinimumIsTheRegistryFigure(): void {
		$this->assertSame(229440, (new CaoCorpus())->minMonthlyWageCents('cao-generiek', 'generiek'));
	}//end testAStatedScaleMinimumIsTheRegistryFigure()

}//end class
