<?php

/**
 * Unit tests for AwfReviewRun: the period, run id, progress and outcome of one AWF premium review.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-101
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AwfReviewRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * AwfReviewRun starts empty and keeps what it is given.
 *
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-101
 */
#[CoversClass(AwfReviewRun::class)]
final class AwfReviewRunTest extends TestCase {

	/**
	 * A new run has no period or id, nothing done, and an outcome that counts zero with nothing skipped.
	 *
	 * @return void
	 */
	public function testANewOneIsEmpty(): void {
		$run = new AwfReviewRun();

		$this->assertSame(expected: '', actual: $run->period);
		$this->assertSame(expected: '', actual: $run->runId);
		$this->assertSame(expected: [], actual: $run->done);
		$this->assertSame(expected: ['earlyEnd' => 0, 'extraHours' => 0, 'skipped' => []], actual: $run->outcome);
	}//end testANewOneIsEmpty()

	/**
	 * The period, run id, progress and outcome are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesWhatItIsGiven(): void {
		$run = new AwfReviewRun();

		$run->period  = '2026';
		$run->runId   = 'awf-2026-1';
		$run->done    = ['payslip-1' => true];
		$run->outcome = ['earlyEnd' => 1, 'extraHours' => 2, 'skipped' => [['payslipId' => 'payslip-4', 'reason' => 'no contract']]];

		$this->assertSame(expected: '2026', actual: $run->period);
		$this->assertSame(expected: 'awf-2026-1', actual: $run->runId);
		$this->assertSame(expected: ['payslip-1' => true], actual: $run->done);
		$this->assertSame(expected: ['earlyEnd' => 1, 'extraHours' => 2, 'skipped' => [['payslipId' => 'payslip-4', 'reason' => 'no contract']]], actual: $run->outcome);
	}//end testItCarriesWhatItIsGiven()
}//end class
