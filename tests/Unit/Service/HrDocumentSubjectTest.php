<?php

/**
 * Unit tests for HrDocumentSubject: the register objects an HR document
 * renders, with its employee and optional contract trimmed.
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
 * @spec openspec/specs/payslip-pdf-docudesk/spec.md#REQ-PPD-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HrDocumentSubject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for HrDocumentSubject.
 */
class HrDocumentSubjectTest extends TestCase {

	/**
	 * The employee and the contract are trimmed, and the other references are kept as given.
	 *
	 * @return void
	 */
	public function testNormalisedTrimsTheEmployeeAndTheContract(): void {
		$subject = (new HrDocumentSubject(employeeId: '  emp-1 ', contractId: ' c-1  ', payslipId: 'ps-1', jaaropgaafId: 'ja-1'))->normalised();

		$this->assertSame('emp-1', $subject->employeeId);
		$this->assertSame('c-1', $subject->contractId);
		$this->assertSame('ps-1', $subject->payslipId);
		$this->assertSame('ja-1', $subject->jaaropgaafId);
	}//end testNormalisedTrimsTheEmployeeAndTheContract()

	/**
	 * A blank or missing contract becomes no contract at all.
	 *
	 * @return void
	 */
	public function testNormalisedTurnsABlankContractIntoNone(): void {
		$this->assertNull((new HrDocumentSubject(employeeId: 'emp-1', contractId: '   '))->normalised()->contractId);
		$this->assertNull((new HrDocumentSubject(employeeId: 'emp-1', contractId: ''))->normalised()->contractId);
		$this->assertNull((new HrDocumentSubject(employeeId: 'emp-1'))->normalised()->contractId);
	}//end testNormalisedTurnsABlankContractIntoNone()

	/**
	 * Normalising answers a new subject and leaves the original untouched.
	 *
	 * @return void
	 */
	public function testNormalisedLeavesTheOriginalAsItWas(): void {
		$original = new HrDocumentSubject(employeeId: ' emp-1 ', contractId: ' c-1 ');
		$clean    = $original->normalised();

		$this->assertNotSame($original, $clean);
		$this->assertSame(' emp-1 ', $original->employeeId);
		$this->assertSame(' c-1 ', $original->contractId);
	}//end testNormalisedLeavesTheOriginalAsItWas()

}//end class
