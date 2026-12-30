<?php

/**
 * OfferSigningAttempt: the values the steps of one offer signing request share.
 *
 * @category Tests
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

use OCA\Humaniq\Service\OfferSigningAttempt;
use PHPUnit\Framework\TestCase;
use TypeError;

/**
 * An attempt starts with no application or offer letter and keeps what the
 * signing steps write into it.
 *
 * @spec openspec/specs/offer-esign/spec.md
 */
class OfferSigningAttemptTest extends TestCase {

	/**
	 * A fresh attempt names no application, file or candidate.
	 *
	 * @return void
	 */
	public function testStartsEmpty(): void {
		$attempt = new OfferSigningAttempt();

		self::assertSame('', $attempt->applicationId);
		self::assertSame([], $attempt->application);
		self::assertSame(0, $attempt->fileId);
		self::assertSame('', $attempt->fileName);
		self::assertSame('', $attempt->candidateUserId);
	}//end testStartsEmpty()

	/**
	 * The application, the stored offer letter and the candidate stay as written.
	 *
	 * @return void
	 */
	public function testKeepsWhatTheStepsWrite(): void {
		$attempt = new OfferSigningAttempt();
		$attempt->applicationId = 'app-7';
		$attempt->application = ['status' => 'offer', 'candidateName' => 'Fatima'];
		$attempt->fileId = 4021;
		$attempt->fileName = 'offer-app-7.pdf';
		$attempt->candidateUserId = 'fatima';

		self::assertSame('app-7', $attempt->applicationId);
		self::assertSame('offer', $attempt->application['status']);
		self::assertSame(4021, $attempt->fileId);
		self::assertSame('offer-app-7.pdf', $attempt->fileName);
		self::assertSame('fatima', $attempt->candidateUserId);
	}//end testKeepsWhatTheStepsWrite()

	/**
	 * The file id is typed, so a non-numeric id from a failed upload is refused.
	 *
	 * @return void
	 */
	public function testRefusesANonNumericFileId(): void {
		$attempt = new OfferSigningAttempt();

		$this->expectException(TypeError::class);
		$attempt->fileId = 'not-a-number';
	}//end testRefusesANonNumericFileId()
}//end class
