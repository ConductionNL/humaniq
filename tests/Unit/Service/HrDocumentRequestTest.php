<?php

/**
 * The document request: the subject fields and the optional sick leave case.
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
 * @spec openspec/specs/payslip-pdf-docudesk/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HrDocumentRequest;
use OCA\Humaniq\Service\HrDocumentSubject;
use PHPUnit\Framework\TestCase;

/**
 * HrDocumentRequest flattens its subject into the fields a generated document stores.
 */
class HrDocumentRequestTest extends TestCase {

	/**
	 * Every subject id and the document type reach the stored fields.
	 *
	 * @return void
	 */
	public function testDocumentFieldsCarryTheSubject(): void {
		$request = new HrDocumentRequest(
			new HrDocumentSubject('emp-1', 'con-1', 'ps-1', 'ja-1'),
			'payslip',
			'jan',
			['sickLeaveCaseId' => 'case-7']
		);

		self::assertSame(
			[
				'documentType' => 'payslip',
				'employeeId' => 'emp-1',
				'contractId' => 'con-1',
				'payslipId' => 'ps-1',
				'jaaropgaafId' => 'ja-1',
				'sickLeaveCaseId' => 'case-7',
			],
			$request->documentFields()
		);
		self::assertSame('case-7', $request->sickLeaveCaseId());
	}//end testDocumentFieldsCarryTheSubject()

	/**
	 * Without extras the optional ids are null and the user defaults to none.
	 *
	 * @return void
	 */
	public function testOptionalFieldsDefaultToNull(): void {
		$request = new HrDocumentRequest(new HrDocumentSubject('emp-1'), 'employment-statement');

		self::assertNull($request->userId);
		self::assertNull($request->sickLeaveCaseId());
		self::assertSame(
			['documentType' => 'employment-statement', 'employeeId' => 'emp-1', 'contractId' => null, 'payslipId' => null, 'jaaropgaafId' => null, 'sickLeaveCaseId' => null],
			$request->documentFields()
		);
	}//end testOptionalFieldsDefaultToNull()

	/**
	 * Normalising the subject trims the employee and blanks the contract id to null.
	 *
	 * @return void
	 */
	public function testSubjectNormalisation(): void {
		$subject = (new HrDocumentSubject('  emp-1 ', '  ', 'ps-1'))->normalised();
		self::assertSame('emp-1', $subject->employeeId);
		self::assertNull($subject->contractId);
		self::assertSame('ps-1', $subject->payslipId);

		self::assertSame('con-1', (new HrDocumentSubject('e', ' con-1 '))->normalised()->contractId);
		self::assertNull((new HrDocumentSubject('e'))->normalised()->contractId);
	}//end testSubjectNormalisation()

}//end class
