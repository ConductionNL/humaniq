<?php

/**
 * EmployeeFieldFill unit tests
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
 * @spec openspec/specs/hire-to-employee/spec.md#REQ-HTE-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\EmployeeFieldFill;
use PHPUnit\Framework\TestCase;

/**
 * Values read from a document, split into employee fields to write and fields HR already filled.
 */
class EmployeeFieldFillTest extends TestCase {

	/**
	 * Each read field maps to its employee field, trimmed, and empty values are dropped.
	 *
	 * @return void
	 */
	public function testCandidatesMapTrimAndDropEmptyValues(): void {
		$candidates = (new EmployeeFieldFill())->candidates(
			targets: ['givenName' => 'firstName', 'familyName' => 'lastName', 'city' => 'residence', 'iban' => 'iban'],
			fields: ['givenName' => ['value' => ' Sanne '], 'familyName' => ['value' => 'Visser'], 'city' => ['value' => '   ']]
		);

		self::assertSame(expected: ['firstName' => 'Sanne', 'lastName' => 'Visser'], actual: $candidates);
	}//end testCandidatesMapTrimAndDropEmptyValues()

	/**
	 * A BSN fills the field only when it passes the elfproef.
	 *
	 * @return void
	 */
	public function testABsnMustPassTheElfproef(): void {
		$subject = new EmployeeFieldFill();

		self::assertSame(
			expected: ['bsn' => '111222333'],
			actual: $subject->candidates(targets: ['number' => 'bsn'], fields: ['number' => ['value' => '111222333']])
		);
		self::assertSame(
			expected: [],
			actual: $subject->candidates(targets: ['number' => 'bsn'], fields: ['number' => ['value' => '123456789']])
		);
		self::assertSame(
			expected: ['personnelNumber' => '123456789'],
			actual: $subject->candidates(targets: ['number' => 'personnelNumber'], fields: ['number' => ['value' => '123456789']]),
			message: 'only the bsn field is held to the elfproef'
		);
	}//end testABsnMustPassTheElfproef()

	/**
	 * Empty employee fields take the candidates; fields HR already filled are reported, not overwritten.
	 *
	 * @return void
	 */
	public function testSplitWritesEmptyFieldsAndReportsHeldOnes(): void {
		$split = (new EmployeeFieldFill())->split(
			employee: ['firstName' => 'Sanne', 'lastName' => ' ', 'residence' => null],
			candidates: ['firstName' => 'Susanne', 'lastName' => 'Visser', 'residence' => 'Utrecht']
		);

		self::assertSame(expected: ['lastName' => 'Visser', 'residence' => 'Utrecht'], actual: $split['writes']);
		self::assertSame(expected: ['firstName'], actual: $split['notApplied']);
	}//end testSplitWritesEmptyFieldsAndReportsHeldOnes()

}//end class
