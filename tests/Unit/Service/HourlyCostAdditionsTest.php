<?php

/**
 * Unit tests for HourlyCostAdditions.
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Humaniq\Service\HourlyCostAdditions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Hourly cost additions on top of the wage base.
 */
#[CoversClass(\OCA\Humaniq\Service\HourlyCostAdditions::class)]
final class HourlyCostAdditionsTest extends TestCase {

	/**
	 * Entries that are not arrays or carry no amount are dropped; the source defaults to manual.
	 *
	 * @return void
	 */
	public function testNormaliseDropsUnusableEntries(): void {
		$additions = (new HourlyCostAdditions())->normalise(
			[
				'not an entry',
				['key' => 'travel', 'basis' => 'no amount'],
				['key' => ' pension ', 'percentageOfWage' => '12.5', 'basis' => ' CAO art. 4 '],
				['key' => 'tools', 'centsPerHour' => 35, 'basis' => 'kit', 'source' => ' import '],
			],
			2000
		);

		self::assertSame(
			[
				['key' => 'pension', 'centsPerHour' => 250, 'source' => 'manual', 'basis' => 'CAO art. 4'],
				['key' => 'tools', 'centsPerHour' => 35, 'source' => 'import', 'basis' => 'kit'],
			],
			$additions
		);
		self::assertSame(285, (new HourlyCostAdditions())->total($additions));
	}//end testNormaliseDropsUnusableEntries()

	/**
	 * An entry without a key is refused.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAKeyIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('an hourly cost addition must carry a key');
		(new HourlyCostAdditions())->normalise([['key' => ' ', 'centsPerHour' => 10, 'basis' => 'x']], 2000);
	}//end testAnEntryWithoutAKeyIsRefused()

	/**
	 * An overtime addition on a base that already blends overtime is refused;
	 * on any other base it is accepted.
	 *
	 * @return void
	 */
	public function testOvertimeOnABlendedBaseIsRefused(): void {
		$additions = [['key' => 'pension', 'centsPerHour' => 10], ['key' => 'overtime', 'centsPerHour' => 50]];
		(new HourlyCostAdditions())->assertCompatible($additions, false);
		(new HourlyCostAdditions())->assertCompatible([['key' => 'pension', 'centsPerHour' => 10]], true);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('an "overtime" addition cannot be applied to a wage base that already blends overtime');
		(new HourlyCostAdditions())->assertCompatible($additions, true);
	}//end testOvertimeOnABlendedBaseIsRefused()

	/**
	 * An entry without a basis, or with two readings of its amount, is refused.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutBasisOrWithTwoAmountsIsRefused(): void {
		try {
			(new HourlyCostAdditions())->normalise([['key' => 'tools', 'centsPerHour' => 10]], 2000);
			self::fail('a missing basis must be refused');
		} catch (InvalidArgumentException $e) {
			self::assertSame('the hourly cost addition "tools" must carry a basis explaining the amount', $e->getMessage());
		}

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('the hourly cost addition "tools" states both a fixed centsPerHour and a percentageOfWage');
		(new HourlyCostAdditions())->normalise([['key' => 'tools', 'centsPerHour' => 10, 'percentageOfWage' => 5, 'basis' => 'x']], 2000);
	}//end testAnEntryWithoutBasisOrWithTwoAmountsIsRefused()
}//end class
