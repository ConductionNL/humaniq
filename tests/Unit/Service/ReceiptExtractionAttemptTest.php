<?php

/**
 * ReceiptExtractionAttempt unit tests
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
 * @spec openspec/specs/receipt-ocr/spec.md#REQ-RCPT-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ReceiptExtractionAttempt;
use PHPUnit\Framework\TestCase;

/**
 * The state of one receipt extraction attempt starts empty and fills in step by step.
 */
class ReceiptExtractionAttemptTest extends TestCase {

	/**
	 * A new attempt knows nothing yet: no id, no user, no expense, no receipt and no row.
	 *
	 * @return void
	 */
	public function testANewAttemptStartsEmpty(): void {
		$attempt = new ReceiptExtractionAttempt();

		$this->assertSame('', $attempt->expenseId);
		$this->assertNull($attempt->userId);
		$this->assertNull($attempt->expense);
		$this->assertSame('', $attempt->receiptFile);
		$this->assertSame([], $attempt->row);
	}//end testANewAttemptStartsEmpty()

	/**
	 * Each step of the extraction records its result on the attempt.
	 *
	 * @return void
	 */
	public function testEachStepRecordsItsResult(): void {
		$attempt            = new ReceiptExtractionAttempt();
		$attempt->expenseId = 'exp-1';
		$attempt->userId    = 'els';
		$attempt->expense   = ['id' => 'exp-1', 'amount' => 12.5];
		$attempt->receiptFile = 'receipts/lunch.pdf';
		$attempt->row         = ['id' => 'row-1', 'status' => 'pending'];

		$this->assertSame('exp-1', $attempt->expenseId);
		$this->assertSame('els', $attempt->userId);
		$this->assertSame(['id' => 'exp-1', 'amount' => 12.5], $attempt->expense);
		$this->assertSame('receipts/lunch.pdf', $attempt->receiptFile);
		$this->assertSame(['id' => 'row-1', 'status' => 'pending'], $attempt->row);
	}//end testEachStepRecordsItsResult()

	/**
	 * Two attempts never share state, so one expense's attempt cannot leak into another's.
	 *
	 * @return void
	 */
	public function testAttemptsDoNotShareState(): void {
		$first            = new ReceiptExtractionAttempt();
		$first->expenseId = 'exp-1';
		$first->row       = ['id' => 'row-1'];

		$second = new ReceiptExtractionAttempt();

		$this->assertSame('', $second->expenseId);
		$this->assertSame([], $second->row);
	}//end testAttemptsDoNotShareState()
}//end class
