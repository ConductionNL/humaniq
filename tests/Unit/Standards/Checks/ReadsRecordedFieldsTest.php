<?php

/**
 * The shared field readers of the standards checks (present, numeric, rate equality).
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Standards\Checks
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
 * @spec openspec/specs/hrm-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards\Checks;

use OCA\Humaniq\Standards\Checks\ReadsRecordedFields;
use PHPUnit\Framework\TestCase;

/**
 * ReadsRecordedFields is a trait of private statics; a host class exposes them for the test.
 */
class ReadsRecordedFieldsTest extends TestCase {

	/**
	 * The trait's three readers through a public host.
	 *
	 * @return object
	 */
	private function host(): object {
		return new class() {
			use ReadsRecordedFields;

			/**
			 * @param array<string, mixed> $object The record.
			 * @param string $key The field.
			 *
			 * @return bool
			 */
			public function isPresent(array $object, string $key): bool {
				return self::present($object, $key);
			}//end isPresent()

			/**
			 * @param array<string, mixed> $object The record.
			 * @param string $key The field.
			 *
			 * @return bool
			 */
			public function isNumeric(array $object, string $key): bool {
				return self::numeric($object, $key);
			}//end isNumeric()

			/**
			 * @param float $first One rate.
			 * @param float $second Another rate.
			 *
			 * @return bool
			 */
			public function equal(float $first, float $second): bool {
				return self::ratesEqual($first, $second);
			}//end equal()
		};
	}//end host()

	/**
	 * A field is present when set and not blank after trimming; zero counts, null and blanks do not.
	 *
	 * @return void
	 */
	public function testPresent(): void {
		$host = $this->host();

		self::assertTrue($host->isPresent(['a' => 'x'], 'a'));
		self::assertTrue($host->isPresent(['a' => 0], 'a'));
		self::assertTrue($host->isPresent(['a' => '0'], 'a'));
		self::assertFalse($host->isPresent(['a' => '   '], 'a'));
		self::assertFalse($host->isPresent(['a' => ''], 'a'));
		self::assertFalse($host->isPresent(['a' => null], 'a'));
		self::assertFalse($host->isPresent([], 'a'));
	}//end testPresent()

	/**
	 * A field is numeric when set, not the empty string and numeric; zero counts.
	 *
	 * @return void
	 */
	public function testNumeric(): void {
		$host = $this->host();

		self::assertTrue($host->isNumeric(['a' => 5], 'a'));
		self::assertTrue($host->isNumeric(['a' => '5.25'], 'a'));
		self::assertTrue($host->isNumeric(['a' => 0], 'a'));
		self::assertTrue($host->isNumeric(['a' => '0'], 'a'));
		self::assertFalse($host->isNumeric(['a' => ''], 'a'));
		self::assertFalse($host->isNumeric(['a' => 'abc'], 'a'));
		self::assertFalse($host->isNumeric(['a' => null], 'a'));
		self::assertFalse($host->isNumeric([], 'a'));
	}//end testNumeric()

	/**
	 * Two rates are equal when they agree to two decimals, rounded half up.
	 *
	 * @return void
	 */
	public function testRatesEqual(): void {
		$host = $this->host();

		self::assertTrue($host->equal(2.0, 2.00));
		self::assertTrue($host->equal(2.001, 2.0));
		self::assertTrue($host->equal(2.004, 2.0));
		self::assertFalse($host->equal(2.01, 2.0));
		self::assertFalse($host->equal(2.005, 2.0), '2.005 rounds to 2.01');
	}//end testRatesEqual()

}//end class
