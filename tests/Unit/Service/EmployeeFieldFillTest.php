<?php

/**
 * Unit tests for EmployeeFieldFill.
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

use OCA\Humaniq\Service\EmployeeFieldFill;
use PHPUnit\Framework\TestCase;

/**
 * Extracted field values fill only empty employee fields, and only usable ones.
 */
class EmployeeFieldFillTest extends TestCase {

	/**
	 * Blank values are dropped and values are trimmed.
	 *
	 * @return void
	 */
	public function testCandidatesDropBlankAndTrimValues(): void {
		$fields  = ['last' => ['value' => '  Jansen '], 'city' => ['value' => ' '], 'zip' => []];
		$targets = ['last' => 'lastName', 'city' => 'city', 'zip' => 'postalCode', 'gone' => 'x'];

		$this->assertSame(['lastName' => 'Jansen'], (new EmployeeFieldFill())->candidates($targets, $fields));
	}//end testCandidatesDropBlankAndTrimValues()

	/**
	 * A BSN is a candidate only when it passes the elfproef.
	 *
	 * @return void
	 */
	public function testABsnMustPassTheElfproef(): void {
		$sut     = new EmployeeFieldFill();
		$targets = ['bsn' => 'bsn'];

		$this->assertSame(['bsn' => '111222333'], $sut->candidates($targets, ['bsn' => ['value' => '111222333']]));
		$this->assertSame([], $sut->candidates($targets, ['bsn' => ['value' => '123456789']]));
	}//end testABsnMustPassTheElfproef()

	/**
	 * Fields the employee already holds are reported, not overwritten.
	 *
	 * @return void
	 */
	public function testSplitNeverOverwritesAHeldField(): void {
		$result = (new EmployeeFieldFill())->split(
			['lastName' => 'Bakker', 'city' => ' '],
			['lastName' => 'Jansen', 'city' => 'Utrecht']
		);

		$this->assertSame(['city' => 'Utrecht'], $result['writes']);
		$this->assertSame(['lastName'], $result['notApplied']);
	}//end testSplitNeverOverwritesAHeldField()

	/**
	 * A BSN of the wrong length is not a candidate either.
	 *
	 * @return void
	 */
	public function testABsnOfEightDigitsIsDropped(): void {
		$this->assertSame([], (new EmployeeFieldFill())->candidates(['bsn' => 'bsn'], ['bsn' => ['value' => '11122233']]));
	}//end testABsnOfEightDigitsIsDropped()

	/**
	 * Only the bsn target is checked: a nine-digit value in another field is kept.
	 *
	 * @return void
	 */
	public function testTheElfproefAppliesToTheBsnFieldOnly(): void {
		$candidates = (new EmployeeFieldFill())->candidates(['personeelsnummer' => 'employeeNumber'], ['personeelsnummer' => ['value' => '123456789']]);

		$this->assertSame(['employeeNumber' => '123456789'], $candidates);
	}//end testTheElfproefAppliesToTheBsnFieldOnly()

	/**
	 * No candidates means nothing to write and nothing held back.
	 *
	 * @return void
	 */
	public function testSplitWithoutCandidatesIsEmpty(): void {
		$this->assertSame(['writes' => [], 'notApplied' => []], (new EmployeeFieldFill())->split(['lastName' => 'Bakker'], []));
	}//end testSplitWithoutCandidatesIsEmpty()
}//end class
