<?php

/**
 * LeaveSubmissionConditionService unit tests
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
 * @spec openspec/specs/leave-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Humaniq\Service\LeaveSubmissionConditionService;
use PHPUnit\Framework\TestCase;

/**
 * A leave request is refused when its type's reason, document or notice conditions are not met.
 */
class LeaveSubmissionConditionServiceTest extends TestCase {

	/**
	 * The subject.
	 *
	 * @var LeaveSubmissionConditionService
	 */
	private LeaveSubmissionConditionService $service;

	/**
	 * The day the request is submitted.
	 *
	 * @var DateTimeImmutable
	 */
	private DateTimeImmutable $today;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = new LeaveSubmissionConditionService();
		$this->today   = new DateTimeImmutable('2026-03-01 15:30:00');

	}//end setUp()

	/**
	 * A request for a type nobody administered carries no conditions.
	 *
	 * @return void
	 */
	public function testUnknownTypeIsNeverRefused(): void {
		self::assertNull($this->service->refusal([], null, $this->today));

	}//end testUnknownTypeIsNeverRefused()

	/**
	 * A type that requires a reason refuses a request with an empty one.
	 *
	 * @return void
	 */
	public function testMissingReasonIsRefused(): void {
		$type = ['label' => ' Bijzonder verlof ', 'requiresReason' => true];

		self::assertSame(
			'Voor Bijzonder verlof is een reden verplicht. Vul de reden in en dien de aanvraag opnieuw in.',
			$this->service->refusal(['reason' => '   '], $type, $this->today)
		);
		self::assertNull($this->service->refusal(['reason' => 'Verhuizing'], $type, $this->today));

	}//end testMissingReasonIsRefused()

	/**
	 * A type that requires a document refuses a request without one; the code labels it without a label.
	 *
	 * @return void
	 */
	public function testMissingDocumentIsRefusedUnderTheCode(): void {
		$type = ['code' => 'ZWANGER', 'requiresDocument' => true];

		self::assertSame(
			'Voor ZWANGER is een document verplicht. Voeg het document toe en dien de aanvraag opnieuw in.',
			$this->service->refusal([], $type, $this->today)
		);
		self::assertNull($this->service->refusal(['documentId' => 'doc-1'], $type, $this->today));

	}//end testMissingDocumentIsRefusedUnderTheCode()

	/**
	 * The reason is checked before the document, and a flag must be exactly true.
	 *
	 * @return void
	 */
	public function testReasonComesFirstAndFlagsMustBeTrue(): void {
		$both = ['requiresReason' => true, 'requiresDocument' => true];

		self::assertStringContainsString('een reden verplicht', (string)$this->service->refusal([], $both, $this->today));
		self::assertStringStartsWith('Voor dit verlof ', (string)$this->service->refusal([], $both, $this->today));
		self::assertNull($this->service->refusal([], ['requiresReason' => 'yes', 'requiresDocument' => 1], $this->today));

	}//end testReasonComesFirstAndFlagsMustBeTrue()

	/**
	 * A start further ahead than the maximum notice is refused; on the limit it is accepted.
	 *
	 * @return void
	 */
	public function testNoticeLimit(): void {
		$type = ['label' => 'Vakantie', 'maxNoticeDays' => '30'];

		self::assertNull($this->service->refusal(['startDate' => '2026-03-31'], $type, $this->today));
		self::assertSame(
			'Voor Vakantie kan maximaal 30 dagen vooruit verlof worden aangevraagd; deze aanvraag begint over 31 dagen.',
			$this->service->refusal(['startDate' => '2026-04-01T09:00:00+02:00'], $type, $this->today)
		);

	}//end testNoticeLimit()

	/**
	 * A start in the past, a missing start or a non-numeric limit is not refused on notice.
	 *
	 * @return void
	 */
	public function testNoticeIsSkippedWhenItCannotBeMeasured(): void {
		$type = ['label' => 'Vakantie', 'maxNoticeDays' => 0];

		self::assertNull($this->service->refusal(['startDate' => '2026-02-01'], $type, $this->today));
		self::assertNull($this->service->refusal([], $type, $this->today));
		self::assertNull($this->service->refusal(['startDate' => '2027-01-01'], ['maxNoticeDays' => 'lots'], $this->today));
		self::assertNotNull($this->service->refusal(['startDate' => '2026-03-02'], $type, $this->today));

	}//end testNoticeIsSkippedWhenItCannotBeMeasured()
}//end class
