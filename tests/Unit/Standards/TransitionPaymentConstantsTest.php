<?php

/**
 * The transitievergoeding formula constants are corpus data, not code.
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
 * @spec openspec/specs/offboarding-wizard/spec.md#REQ-OFB-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use PHPUnit\Framework\TestCase;

/**
 * Inspects the nl-offboarding-transitievergoeding corpus entry and the PHP that reads it.
 */
class TransitionPaymentConstantsTest extends TestCase {

	/**
	 * The corpus entry's parameters.
	 *
	 * @return array<string, mixed>
	 */
	private function parameters(): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Standards/rules/labour.json');
		self::assertNotFalse($raw);
		$corpus = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		foreach ($corpus['rules'] as $rule) {
			if ($rule['id'] === 'nl-offboarding-transitievergoeding') {
				return $rule['parameters'];
			}
		}

		self::fail('nl-offboarding-transitievergoeding is not in the labour corpus');
	}//end parameters()

	/**
	 * The fraction, the cap, the annual-salary alternative and the reason list are all parameters.
	 *
	 * @return void
	 */
	public function testTheFormulaConstantsAreParameters(): void {
		$parameters = $this->parameters();
		self::assertSame('1/3', $parameters['wageFractionPerServiceYear']);
		self::assertIsInt($parameters['capEur']);
		self::assertGreaterThan(0, $parameters['capEur']);
		self::assertNotSame('', $parameters['capSource']);
		self::assertStringContainsString('annual salary', $parameters['capAlternative']);
		self::assertSame(['opzegging-werkgever', 'einde-contract'], $parameters['dismissalInitiatedReasons']);
	}//end testTheFormulaConstantsAreParameters()

	/**
	 * No PHP file under lib/ hardcodes the cap or the dismissal reasons.
	 *
	 * @return void
	 */
	public function testNoPhpFileHardcodesTheConstants(): void {
		$parameters = $this->parameters();
		$cap        = (string)$parameters['capEur'];
		$needles    = [$cap, number_format((float)$cap, 0, ',', '.'), number_format((float)$cap, 0, '.', ','), "'opzegging-werkgever'", "'einde-contract'"];
		$files      = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/lib', \FilesystemIterator::SKIP_DOTS));
		$scanned    = 0;
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$scanned++;
			$source = (string)file_get_contents($file->getPathname());
			foreach ($needles as $needle) {
				self::assertStringNotContainsString($needle, $source, $file->getPathname() . ' hardcodes ' . $needle);
			}
		}

		self::assertGreaterThan(100, $scanned);
	}//end testNoPhpFileHardcodesTheConstants()
}//end class
