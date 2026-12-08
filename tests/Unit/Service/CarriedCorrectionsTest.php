<?php

/**
 * Unit tests for CarriedCorrections::stamp().
 *
 * A correction is stamped with the return that carries it once, and never
 * without a return.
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
 * @spec openspec/specs/loonaangifte-correction/spec.md#REQ-LHC-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CarriedCorrections;
use OCA\Humaniq\Service\RecordStoreInterface;
use PHPUnit\Framework\TestCase;

/**
 * Stamping the carrying return.
 *
 * @covers \OCA\Humaniq\Service\CarriedCorrections
 */
class CarriedCorrectionsTest extends TestCase {

	/**
	 * A correction is stamped with its carrier; one already stamped with the
	 * same return, or a stamp without a return, writes nothing.
	 *
	 * @return void
	 */
	public function testAStampIsWrittenOnceAndNeverWithoutAReturn(): void {
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->expects($this->once())->method('save')
			->with(['period' => '2026-03', 'carriedBy' => 'filing-apr'], 'LoonaangifteFiling', 'corr-1')
			->willReturn(new \stdClass());
		$corrections = new CarriedCorrections($gateway);

		$corrections->stamp(['id' => 'corr-1', 'period' => '2026-03'], '');
		$corrections->stamp(['id' => 'corr-1', 'period' => '2026-03', 'carriedBy' => 'filing-apr'], 'filing-apr');
		$corrections->stamp(['id' => 'corr-1', 'period' => '2026-03'], 'filing-apr');
	}//end testAStampIsWrittenOnceAndNeverWithoutAReturn()
}//end class
