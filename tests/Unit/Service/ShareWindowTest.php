<?php

/**
 * ShareWindow: a window of whole days.
 *
 * @category Tests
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use Error;
use OCA\Humaniq\Service\ShareWindow;
use PHPUnit\Framework\TestCase;

/**
 * A window holds its first and last day and has no default for either.
 *
 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
 */
class ShareWindowTest extends TestCase {

	/**
	 * The first and last day stay as set.
	 *
	 * @return void
	 */
	public function testKeepsItsFirstAndLastDay(): void {
		$window = new ShareWindow();
		$window->start = new DateTimeImmutable('2026-03-01 00:00:00');
		$window->end = new DateTimeImmutable('2026-03-31 00:00:00');

		self::assertSame('2026-03-01', $window->start->format('Y-m-d'));
		self::assertSame('2026-03-31', $window->end->format('Y-m-d'));
		self::assertGreaterThan($window->start, $window->end);
	}//end testKeepsItsFirstAndLastDay()

	/**
	 * Reading a day that was never set fails, so a half-built window is noticed.
	 *
	 * @return void
	 */
	public function testAnUnsetDayCannotBeRead(): void {
		$window = new ShareWindow();

		$this->expectException(Error::class);
		$window->start->format('Y-m-d');
	}//end testAnUnsetDayCannotBeRead()
}//end class
