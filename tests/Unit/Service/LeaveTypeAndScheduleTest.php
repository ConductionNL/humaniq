<?php

/**
 * Leave type, schedule and coverage tests
 *
 * Three services in one file because they answer one question between them:
 * what a leave type asks for, who is away when, and what approving one more
 * request would leave the department with.
 *
 * Each group opens with the case that must NOT warn or refuse. Without that
 * control, an assertion that a refusal fired cannot be told apart from a
 * service that refuses everything.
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

use DateTimeImmutable;
use OCA\Humaniq\Service\DepartmentLeaveScheduleService;
use OCA\Humaniq\Service\LeaveCoverageService;
use OCA\Humaniq\Service\LeaveSubmissionConditionService;
use OCA\Humaniq\Service\LeaveTypeResolver;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the leave type, schedule and coverage services.
 */
class LeaveTypeAndScheduleTest extends TestCase {

	/**
	 * The resolver.
	 *
	 * @var LeaveTypeResolver
	 */
	private LeaveTypeResolver $resolver;

	/**
	 * The submit conditions.
	 *
	 * @var LeaveSubmissionConditionService
	 */
	private LeaveSubmissionConditionService $conditions;

	/**
	 * The schedule.
	 *
	 * @var DepartmentLeaveScheduleService
	 */
	private DepartmentLeaveScheduleService $schedule;

	/**
	 * The coverage warning.
	 *
	 * @var LeaveCoverageService
	 */
	private LeaveCoverageService $coverage;

	/**
	 * Build the four subjects.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->resolver = new LeaveTypeResolver();
		$this->conditions = new LeaveSubmissionConditionService();
		$this->schedule = new DepartmentLeaveScheduleService();
		$this->coverage = new LeaveCoverageService($this->schedule);
	}//end setUp()

	/**
	 * The administered types this instance offers.
	 *
	 * @return array<int, array<string, mixed>> The types.
	 */
	private function types(): array {
		return [
			['id' => 'type-holiday', 'code' => 'holiday', 'label' => 'Vakantie', 'drawsFromBalance' => true, 'active' => true],
			['id' => 'type-unpaid', 'code' => 'unpaid', 'label' => 'Onbetaald verlof', 'drawsFromBalance' => false, 'requiresReason' => true, 'active' => true],
			['id' => 'type-sabbatical', 'code' => 'sabbatical', 'label' => 'Sabbatical', 'drawsFromBalance' => false, 'active' => false],
		];
	}//end types()

	/**
	 * A request written while `leaveType` was an enum still resolves, by code.
	 *
	 * @return void
	 */
	public function testAnOldRequestResolvesItsTypeByCode(): void {
		$byCode = $this->resolver->resolve(request: ['leaveType' => 'holiday'], types: $this->types());
		$byUuid = $this->resolver->resolve(request: ['leaveType' => 'type-holiday'], types: $this->types());

		$this->assertSame('Vakantie', ($byCode['label'] ?? null), 'The stored enum value must still find its type');
		$this->assertSame('Vakantie', ($byUuid['label'] ?? null), 'A uuid reference resolves too');
		$this->assertNull($this->resolver->resolve(request: ['leaveType' => 'zorgverlof'], types: $this->types()));
		$this->assertNull($this->resolver->resolve(request: ['leaveType' => '  '], types: [['id' => '', 'code' => '']]), 'A request without a leave type resolves none, not a type without an id.');
	}//end testAnOldRequestResolvesItsTypeByCode()

	/**
	 * A retired type is absent from the picker and still resolves on the
	 * requests that carry it.
	 *
	 * @return void
	 */
	public function testARetiredTypeIsNotOfferedButStillResolves(): void {
		$offerable = array_column($this->resolver->offerable(types: $this->types()), 'code');

		$this->assertSame(['holiday', 'unpaid'], $offerable);
		$this->assertSame(
			'Sabbatical',
			($this->resolver->resolve(request: ['leaveType' => 'sabbatical'], types: $this->types())['label'] ?? null),
			'A request carrying a retired type must not lose its meaning'
		);
	}//end testARetiredTypeIsNotOfferedButStillResolves()

	/**
	 * A type that draws no balance posts nothing, and an unadministered type
	 * keeps the behaviour every request had before types existed.
	 *
	 * @return void
	 */
	public function testDrawsFromBalanceFollowsTheType(): void {
		$types = $this->types();

		$this->assertTrue($this->resolver->drawsFromBalance($types[0]));
		$this->assertFalse($this->resolver->drawsFromBalance($types[1]));
		$this->assertTrue($this->resolver->drawsFromBalance(null), 'An unknown type is not a reason to stop counting holiday');
	}//end testDrawsFromBalanceFollowsTheType()

	/**
	 * The control: a request meeting its type's conditions submits.
	 *
	 * @return void
	 */
	public function testARequestMeetingItsConditionsSubmits(): void {
		$refusal = $this->conditions->refusal(
			request: ['leaveType' => 'unpaid', 'reason' => 'Verbouwing', 'startDate' => '2026-10-01'],
			type: $this->types()[1],
			today: new DateTimeImmutable('2026-09-18')
		);

		$this->assertNull($refusal);
	}//end testARequestMeetingItsConditionsSubmits()

	/**
	 * A type needing a reason refuses a submit without one, and the refusal
	 * says which condition failed.
	 *
	 * @return void
	 */
	public function testAMissingReasonIsRefusedByName(): void {
		$refusal = $this->conditions->refusal(
			request: ['leaveType' => 'unpaid', 'reason' => '   ', 'startDate' => '2026-10-01'],
			type: $this->types()[1],
			today: new DateTimeImmutable('2026-09-18')
		);

		$this->assertNotNull($refusal);
		$this->assertStringContainsString('reden', (string)$refusal, 'The refusal must name the missing reason');
		$this->assertStringContainsString('Onbetaald verlof', (string)$refusal);
	}//end testAMissingReasonIsRefusedByName()

	/**
	 * A type needing a document refuses a submit without one.
	 *
	 * @return void
	 */
	public function testAMissingDocumentIsRefusedByName(): void {
		$type = ['code' => 'parental', 'label' => 'Ouderschapsverlof', 'requiresDocument' => true];

		$without = $this->conditions->refusal(
			request: ['leaveType' => 'parental', 'startDate' => '2026-10-01'],
			type: $type,
			today: new DateTimeImmutable('2026-09-18')
		);
		$with = $this->conditions->refusal(
			request: ['leaveType' => 'parental', 'startDate' => '2026-10-01', 'documentId' => 'doc-7'],
			type: $type,
			today: new DateTimeImmutable('2026-09-18')
		);

		$this->assertStringContainsString('document', (string)$without);
		$this->assertNull($with);
	}//end testAMissingDocumentIsRefusedByName()

	/**
	 * A request starting further ahead than the type allows is refused, and
	 * one inside the window is not.
	 *
	 * @return void
	 */
	public function testANoticePeriodFurtherAheadThanAllowedIsRefused(): void {
		$type = ['code' => 'calamiteit', 'label' => 'Calamiteitenverlof', 'maxNoticeDays' => 2];
		$today = new DateTimeImmutable('2026-09-18');

		$tooFar = $this->conditions->refusal(
			request: ['startDate' => '2026-10-01'],
			type: $type,
			today: $today
		);
		$inTime = $this->conditions->refusal(
			request: ['startDate' => '2026-09-19'],
			type: $type,
			today: $today
		);

		$this->assertStringContainsString('13 dagen', (string)$tooFar, 'The refusal says how far ahead it actually is');
		$this->assertStringContainsString('maximaal 2 dagen', (string)$tooFar);
		$this->assertNull($inTime);
	}//end testANoticePeriodFurtherAheadThanAllowedIsRefused()

	/**
	 * An unadministered type carries no conditions, so a submit is not refused
	 * by an instance that has written no types yet.
	 *
	 * @return void
	 */
	public function testAnUnadministeredTypeRefusesNothing(): void {
		$this->assertNull(
			$this->conditions->refusal(
				request: ['leaveType' => 'zorgverlof', 'startDate' => '2030-01-01'],
				type: null,
				today: new DateTimeImmutable('2026-09-18')
			)
		);
	}//end testAnUnadministeredTypeRefusesNothing()

	/**
	 * The August requests used by the schedule tests.
	 *
	 * @return array<int, array<string, mixed>> The requests.
	 */
	private function augustRequests(): array {
		return [
			['id' => 'req-1', 'employeeId' => 'emp-1', 'startDate' => '2026-08-03', 'endDate' => '2026-08-07', 'status' => 'approved', 'leaveType' => 'holiday'],
			['id' => 'req-2', 'employeeId' => 'emp-2', 'startDate' => '2026-08-03', 'endDate' => '2026-08-14', 'status' => 'submitted', 'leaveType' => 'holiday'],
			['id' => 'req-3', 'employeeId' => 'emp-3', 'startDate' => '2026-08-24', 'endDate' => '2026-08-28', 'status' => 'draft', 'leaveType' => 'holiday'],
			['id' => 'req-4', 'employeeId' => 'emp-4', 'startDate' => '2026-08-10', 'endDate' => '2026-08-12', 'status' => 'rejected', 'leaveType' => 'holiday'],
			['id' => 'req-5', 'employeeId' => 'emp-outsider', 'startDate' => '2026-08-03', 'endDate' => '2026-08-07', 'status' => 'approved', 'leaveType' => 'holiday'],
			['id' => 'req-6', 'employeeId' => 'emp-1', 'startDate' => '2026-07-01', 'endDate' => '2026-07-05', 'status' => 'approved', 'leaveType' => 'holiday'],
		];
	}//end augustRequests()

	/**
	 * August is read in one view: the unit's submitted and approved requests
	 * inside the month, and nothing else.
	 *
	 * @return void
	 */
	public function testTheScheduleHoldsTheUnitsSubmittedAndApprovedRequests(): void {
		$entries = $this->schedule->compose(
			requests: $this->augustRequests(),
			memberEmployeeIds: ['emp-1', 'emp-2', 'emp-3', 'emp-4'],
			from: new DateTimeImmutable('2026-08-01'),
			to: new DateTimeImmutable('2026-08-31')
		);

		$this->assertSame(['req-1', 'req-2'], array_column($entries, 'requestId'));
		$this->assertSame('approved', $entries[0]['status'], 'A full entry carries its status');
		$this->assertSame('holiday', $entries[0]['leaveType']);
	}//end testTheScheduleHoldsTheUnitsSubmittedAndApprovedRequests()

	/**
	 * A withdrawn request leaves the schedule at once, because the schedule is
	 * the requests rather than a copy of them.
	 *
	 * @return void
	 */
	public function testAWithdrawnRequestIsGoneFromTheNextRead(): void {
		$requests = $this->augustRequests();
		$before = $this->schedule->compose(
			requests: $requests,
			memberEmployeeIds: ['emp-1', 'emp-2'],
			from: new DateTimeImmutable('2026-08-01'),
			to: new DateTimeImmutable('2026-08-31')
		);

		$requests[1]['status'] = 'draft';
		$after = $this->schedule->compose(
			requests: $requests,
			memberEmployeeIds: ['emp-1', 'emp-2'],
			from: new DateTimeImmutable('2026-08-01'),
			to: new DateTimeImmutable('2026-08-31')
		);

		$this->assertSame(['req-1', 'req-2'], array_column($before, 'requestId'));
		$this->assertSame(['req-1'], array_column($after, 'requestId'), 'No sync stands between the two reads');
	}//end testAWithdrawnRequestIsGoneFromTheNextRead()

	/**
	 * The window's edges count, a request without dates or employee does
	 * not, and the entries sort by start date, then employee.
	 *
	 * @return void
	 */
	public function testTheScheduleWindowEdgesAndOrder(): void {
		$request = static fn (string $id, string $employee, string $start, string $end, string $status = 'approved'): array => ['id' => $id, 'employeeId' => $employee, 'status' => $status, 'startDate' => $start, 'endDate' => $end, 'leaveType' => ' holiday '];
		$entries = $this->schedule->compose(
			requests: [
				$request('ends-on-first', 'emp-2', '2026-07-20', '2026-08-01T00:00:00Z'),
				$request('starts-on-last', 'emp-1', '2026-08-31', '2026-09-04'),
				$request('after', 'emp-1', '2026-09-01', '2026-09-02'),
				$request('before', 'emp-1', '2026-07-01', '2026-07-31'),
				$request('no-end', 'emp-1', '2026-08-10', ''),
				$request('no-employee', ' ', '2026-08-10', '2026-08-11'),
				$request('stranger', 'emp-9', '2026-08-10', '2026-08-11'),
				$request('same-day-b', 'emp-2', '2026-08-31', '2026-08-31', ' submitted '),
			],
			memberEmployeeIds: ['emp-1', 'emp-2'],
			from: new DateTimeImmutable('2026-08-01'),
			to: new DateTimeImmutable('2026-08-31')
		);

		$this->assertSame(['ends-on-first', 'starts-on-last', 'same-day-b'], array_column($entries, 'requestId'));
		$this->assertSame(['requestId' => 'same-day-b', 'employeeId' => 'emp-2', 'startDate' => '2026-08-31', 'endDate' => '2026-08-31', 'redacted' => false, 'status' => 'submitted', 'leaveType' => 'holiday'], $entries[2]);
	}//end testTheScheduleWindowEdgesAndOrder()

	/**
	 * A reader who may not see a request sees that the person is unavailable
	 * and nothing further: no type, no status, no reason.
	 *
	 * @return void
	 */
	public function testARequestTheReaderMayNotSeeIsRedactedToUnavailability(): void {
		$requests = $this->augustRequests();
		$requests[1]['status'] = 'approved';

		$entries = $this->schedule->compose(
			requests: $requests,
			memberEmployeeIds: ['emp-1', 'emp-2'],
			from: new DateTimeImmutable('2026-08-01'),
			to: new DateTimeImmutable('2026-08-31'),
			visibleRequestIds: ['req-1']
		);

		$redacted = $entries[1];

		$this->assertTrue($redacted['redacted']);
		$this->assertSame('emp-2', $redacted['employeeId'], 'Unavailability is still readable');
		$this->assertSame('2026-08-03', $redacted['startDate']);
		$this->assertArrayNotHasKey('leaveType', $redacted, 'The kind of leave is not availability');
		$this->assertArrayNotHasKey('status', $redacted);
		$this->assertFalse($entries[0]['redacted'], 'The control: the request this reader may see is not redacted');
	}//end testARequestTheReaderMayNotSeeIsRedactedToUnavailability()

	/**
	 * A colleague's request that is only submitted does not show to a reader who
	 * may not see it in full, not even as unavailability; their approved leave
	 * does, and so does the reader's own submitted request.
	 *
	 * @return void
	 */
	public function testASubmittedRequestOfAColleagueIsNotShownToAReaderWhoMayNotSeeIt(): void {
		$requests = $this->augustRequests();
		$requests[] = ['id' => 'req-7', 'employeeId' => 'emp-2', 'startDate' => '2026-08-17', 'endDate' => '2026-08-18', 'status' => 'submitted', 'leaveType' => 'holiday'];
		$requests[] = ['id' => 'req-8', 'employeeId' => 'emp-1', 'startDate' => '2026-08-19', 'endDate' => '2026-08-20', 'status' => 'submitted', 'leaveType' => 'holiday'];

		$entries = $this->schedule->compose(
			requests: $requests,
			memberEmployeeIds: ['emp-1', 'emp-2'],
			from: new DateTimeImmutable('2026-08-01'),
			to: new DateTimeImmutable('2026-08-31'),
			visibleRequestIds: ['req-1', 'req-8']
		);

		$this->assertSame(['req-1', 'req-8'], array_column($entries, 'requestId'), 'The pending requests of a colleague (req-2, req-7) are not shown');
		$this->assertFalse($entries[1]['redacted'], 'The control: the reader sees their own pending request in full');
	}//end testASubmittedRequestOfAColleagueIsNotShownToAReaderWhoMayNotSeeIt()

	/**
	 * Leave of someone outside the reader's scope does not show, approved or not.
	 *
	 * @return void
	 */
	public function testLeaveOfAnotherUnitIsNotShown(): void {
		$entries = $this->schedule->compose(
			requests: $this->augustRequests(),
			memberEmployeeIds: ['emp-1'],
			from: new DateTimeImmutable('2026-08-01'),
			to: new DateTimeImmutable('2026-08-31'),
			visibleRequestIds: []
		);

		$this->assertSame(['req-1'], array_column($entries, 'requestId'), 'Only the member of the unit: emp-outsider (req-5, approved) and the other members are absent');
		$this->assertTrue($entries[0]['redacted']);
		$this->assertArrayNotHasKey('leaveType', $entries[0]);
	}//end testLeaveOfAnotherUnitIsNotShown()

	/**
	 * A reader who may see every request, such as a manager or HR, sees the
	 * type and the status of approved and pending leave alike.
	 *
	 * @return void
	 */
	public function testAReaderWhoMaySeeEverythingSeesTypeAndStatusOfPendingLeave(): void {
		$entries = $this->schedule->compose(
			requests: $this->augustRequests(),
			memberEmployeeIds: ['emp-1', 'emp-2'],
			from: new DateTimeImmutable('2026-08-01'),
			to: new DateTimeImmutable('2026-08-31'),
			visibleRequestIds: null
		);

		$this->assertSame(['req-1', 'req-2'], array_column($entries, 'requestId'));
		$this->assertSame(['approved', 'submitted'], array_column($entries, 'status'));
		$this->assertSame(['holiday', 'holiday'], array_column($entries, 'leaveType'));
		$this->assertSame([false, false], array_column($entries, 'redacted'));
	}//end testAReaderWhoMaySeeEverythingSeesTypeAndStatusOfPendingLeave()

	/**
	 * A unit with no administered minimum produces no warning at all.
	 *
	 * @return void
	 */
	public function testNoMinimumMeansNoWarning(): void {
		$warning = $this->coverage->warning(
			request: ['id' => 'req-new', 'employeeId' => 'emp-3', 'startDate' => '2026-08-03', 'endDate' => '2026-08-03'],
			orgUnit: ['name' => 'Burgerzaken'],
			memberEmployeeIds: ['emp-1', 'emp-2', 'emp-3'],
			otherRequests: $this->augustRequests()
		);

		$this->assertFalse($warning['belowMinimum']);
		$this->assertSame([], $warning['dates']);
		$this->assertSame('', $warning['message']);
	}//end testNoMinimumMeansNoWarning()

	/**
	 * The first week of August is said before it happens: the date, the count
	 * after approving, the minimum, and who else is away.
	 *
	 * @return void
	 */
	public function testThinCoverageIsWarnedWithDatesCountsAndNames(): void {
		// 2026-08-03 is a Monday. emp-1 and emp-2 are already away that day, so
		// approving emp-3 leaves nought of three present against a minimum of two.
		$warning = $this->coverage->warning(
			request: ['id' => 'req-new', 'employeeId' => 'emp-3', 'startDate' => '2026-08-03', 'endDate' => '2026-08-03'],
			orgUnit: ['name' => 'Burgerzaken', 'minimumPresentMonday' => 2],
			memberEmployeeIds: ['emp-1', 'emp-2', 'emp-3'],
			otherRequests: $this->augustRequests()
		);

		$this->assertTrue($warning['belowMinimum']);
		$this->assertSame('2026-08-03', $warning['dates'][0]['date']);
		$this->assertSame(0, $warning['dates'][0]['present']);
		$this->assertSame(2, $warning['dates'][0]['minimum']);
		$this->assertSame(['emp-1', 'emp-2'], $warning['dates'][0]['othersAway'], 'A manager needs the names, not only the count');
		$this->assertStringContainsString('Goedkeuren kan wel', $warning['message'], 'The warning says it does not block');
	}//end testThinCoverageIsWarnedWithDatesCountsAndNames()

	/**
	 * A minimum the unit still meets after the approval warns about nothing.
	 *
	 * @return void
	 */
	public function testAUnitThatStaysAboveItsMinimumIsNotWarnedAbout(): void {
		$warning = $this->coverage->warning(
			request: ['id' => 'req-new', 'employeeId' => 'emp-5', 'startDate' => '2026-08-17', 'endDate' => '2026-08-17'],
			orgUnit: ['minimumPresentMonday' => 2],
			memberEmployeeIds: ['emp-1', 'emp-2', 'emp-3', 'emp-5'],
			otherRequests: $this->augustRequests()
		);

		$this->assertFalse($warning['belowMinimum']);
	}//end testAUnitThatStaysAboveItsMinimumIsNotWarnedAbout()

	/**
	 * A zero minimum is "none administered", not "nobody need be present": a
	 * warning on every approval is a warning nobody reads.
	 *
	 * @return void
	 */
	public function testAZeroMinimumIsNoMinimum(): void {
		$this->assertNull(
			$this->coverage->minimumOn(orgUnit: ['minimumPresentMonday' => 0], date: new DateTimeImmutable('2026-08-03'))
		);
		$this->assertSame(
			2,
			$this->coverage->minimumOn(orgUnit: ['minimumPresentMonday' => 2], date: new DateTimeImmutable('2026-08-03'))
		);
	}//end testAZeroMinimumIsNoMinimum()

	/**
	 * A request without a start date is not measured against a notice period.
	 *
	 * @return void
	 */
	public function testARequestWithoutAStartIsNotMeasuredAgainstNotice(): void {
		self::assertNull($this->conditions->refusal(['leaveType' => 'holiday'], ['code' => 'holiday', 'maxNoticeDays' => 30], new \DateTimeImmutable('2026-06-01')));
	}//end testARequestWithoutAStartIsNotMeasuredAgainstNotice()

}//end class
