<?php

/**
 * Unit tests for the retro correction value object.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RetroCorrection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A retro correction keeps its identity while trimming and re-grossing.
 *
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
 */
#[CoversClass(RetroCorrection::class)]
class RetroCorrectionTest extends TestCase {

	public function testTrimmedStripsPeriodEmployeeAndReferenceAndKeepsGross(): void {
		$trimmed = (new RetroCorrection(' 2026-03 ', "\temp-1\n", ' ref-9 ', 3250.5))->trimmed();

		self::assertSame('2026-03', $trimmed->originalPeriod);
		self::assertSame('emp-1', $trimmed->employeeId);
		self::assertSame('ref-9', $trimmed->correctionRef);
		self::assertSame(3250.5, $trimmed->correctedGrossMonthlySalary);
	}

	public function testWithGrossReplacesOnlyTheGrossAndLeavesTheOriginalUntouched(): void {
		$original = new RetroCorrection('2026-03', 'emp-1', 'ref-9', 3000.0);
		$changed  = $original->withGross(3100.0);

		self::assertSame(3100.0, $changed->correctedGrossMonthlySalary);
		self::assertSame(3000.0, $original->correctedGrossMonthlySalary);
		self::assertSame(['2026-03', 'emp-1', 'ref-9'], [$changed->originalPeriod, $changed->employeeId, $changed->correctionRef]);
	}

	public function testWithGrossNullMeansReuseTheExistingAdjustment(): void {
		$changed = (new RetroCorrection('2026-03', 'emp-1', 'ref-9', 3000.0))->withGross(null);

		self::assertNull($changed->correctedGrossMonthlySalary);
	}

	public function testGrossDefaultsToNull(): void {
		self::assertNull((new RetroCorrection('2026-03', 'emp-1', 'ref-9'))->correctedGrossMonthlySalary);
	}
}
