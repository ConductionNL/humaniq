<?php

/**
 * Tests for SurveyOpening, the state of one survey being opened.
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

use OCA\Humaniq\Service\SurveyOpening;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/engagement-surveys/spec.md#REQ-SRV-001
 */
class SurveyOpeningTest extends TestCase {

	/**
	 * A fresh opening has invited nobody and holds no survey.
	 *
	 * @return void
	 */
	public function testFreshOpeningIsEmpty(): void {
		$opening = new SurveyOpening();

		$this->assertSame('', $opening->surveyId);
		$this->assertSame([], $opening->survey);
		$this->assertSame('', $opening->today);
		$this->assertSame(0, $opening->invited);
		$this->assertSame(0, $opening->withoutAccount);
	}//end testFreshOpeningIsEmpty()

	/**
	 * The counters are recorded as the invitations go out.
	 *
	 * @return void
	 */
	public function testCountersAndSurveyAreRecorded(): void {
		$opening           = new SurveyOpening();
		$opening->surveyId = 's-1';
		$opening->survey   = ['title' => 'Pulse'];
		$opening->today    = '2027-01-01';
		$opening->invited++;
		$opening->invited++;
		$opening->withoutAccount++;

		$this->assertSame('s-1', $opening->surveyId);
		$this->assertSame(['title' => 'Pulse'], $opening->survey);
		$this->assertSame('2027-01-01', $opening->today);
		$this->assertSame(2, $opening->invited);
		$this->assertSame(1, $opening->withoutAccount);
	}//end testCountersAndSurveyAreRecorded()
}//end class
