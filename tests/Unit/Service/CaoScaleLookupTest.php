<?php

/**
 * Tests for CaoScaleLookup.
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
 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CaoScaleLookup;
use PHPUnit\Framework\TestCase;

/**
 * The lookup answers what the shipped CAO corpus sources, and nothing else.
 */
final class CaoScaleLookupTest extends TestCase {

	/**
	 * A sourced scale gives its monthly minimum; an unsourced one gives null.
	 *
	 * @return void
	 */
	public function testASourcedScaleHasAMinimumAndAnUnsourcedOneHasNone(): void {
		$lookup = new CaoScaleLookup();

		self::assertSame(229440, $lookup->minimumCents('cao-generiek', 'generiek'));
		self::assertNull($lookup->minimumCents('cao-metaal-techniek', 'B'));
		self::assertNull($lookup->minimumCents('cao-does-not-exist', 'A'));
	}//end testASourcedScaleHasAMinimumAndAnUnsourcedOneHasNone()

}//end class
