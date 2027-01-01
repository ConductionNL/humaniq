<?php

/**
 * Wire-contract tests for the agenda and leave-schedule endpoints
 *
 * Three endpoints went live with no test that calls them: `GET /api/agenda`,
 * `GET /api/leave/schedule` and `GET /api/leave/coverage`. What is pinned here
 * is the part of a wire contract a consumer actually depends on and a refactor
 * can silently change: the status code a bad request answers with, and the key
 * set of a good one.
 *
 * The refusals are asserted with the LEAST privileged input that should be
 * refused, so a widening of the guard shows up as a 200 where a 400 belongs.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Controller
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
 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use OCA\Humaniq\Controller\AgendaController;
use OCA\Humaniq\Controller\LeaveScheduleController;
use OCA\Humaniq\Service\AgendaComposer;
use OCA\Humaniq\Service\AgendaReadAccess;
use OCA\Humaniq\Service\AvailabilityService;
use OCA\Humaniq\Service\DepartmentLeaveScheduleService;
use OCA\Humaniq\Service\ForwardCapacityService;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\LeaveCoverageService;
use OCA\Humaniq\Service\LeaveCoverageWarning;
use OCA\Humaniq\Service\OrgResolutionService;
use OCA\Humaniq\Service\RbacObjectReader;
use OCA\Humaniq\Service\WorkingCalendarReader;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * The three endpoints answer the shape their consumers read.
 */
class AgendaAndLeaveScheduleContractTest extends TestCase {

	/**
	 * Build the agenda controller with every collaborator doubled.
	 *
	 * @param AgendaComposer|null $composer The composer double, or null for one that answers no entries.
	 *
	 * @return AgendaController The subject.
	 */
	private function agendaController(?AgendaComposer $composer = null): AgendaController {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('loadAll')->willReturn([]);
		$gateway->method('findFiltered')->willReturn([]);

		if ($composer === null) {
			$composer = $this->createMock(AgendaComposer::class);
			$composer->method('compose')->willReturn([]);
		}

		$calendar = $this->createMock(WorkingCalendarReader::class);
		$calendar->method('nonWorkingDates')->willReturn(
			[
				'dates' => null,
				'resolved' => false,
				'reason' => 'no-working-calendar-service',
			]
		);

		$access = $this->createMock(AgendaReadAccess::class);
		$access->method('grant')->willReturn(['all' => true, 'full' => []]);
		$access->method('visibleEntries')->willReturnArgument(0);

		return new AgendaController(
			$this->createMock(IRequest::class),
			$gateway,
			$composer,
			$this->createMock(AvailabilityService::class),
			$this->createMock(ForwardCapacityService::class),
			$access,
			$calendar
		);
	}//end agendaController()

	/**
	 * Build the leave-schedule controller with every collaborator doubled.
	 *
	 * @param array<string, mixed>|null $resolved What the caller-scoped read answers with.
	 * @param array<string, mixed>|null $scope    What the unit agenda rule answers, null for a refusal.
	 *
	 * @return LeaveScheduleController The subject.
	 */
	private function leaveController(?array $resolved = null, ?array $scope = ['ids' => ['employee-1'], 'all' => true, 'full' => []]): LeaveScheduleController {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('loadAll')->willReturn([]);
		$gateway->method('findFiltered')->willReturn([]);
		$gateway->method('findObjectData')->willReturn([]);

		$schedule = $this->createMock(DepartmentLeaveScheduleService::class);
		$schedule->method('compose')->willReturn([]);

		$rbac = $this->createMock(RbacObjectReader::class);
		$rbac->method('findOrNull')->willReturn($resolved);

		$access = $this->createMock(AgendaReadAccess::class);
		$access->method('employeeScope')->willReturn($scope);

		return new LeaveScheduleController(
			$this->createMock(IRequest::class),
			$gateway,
			$schedule,
			new LeaveCoverageWarning(
				gateway: $gateway,
				coverage: $this->createMock(LeaveCoverageService::class),
				orgResolution: $this->createMock(OrgResolutionService::class)
			),
			$rbac,
			$access
		);
	}//end leaveController()

	/**
	 * `GET /api/agenda` hands the composer the trimmed subject and the days asked for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-001
	 */
	public function testTheAgendaAsksTheComposerForTheRequestedSubjectAndDays(): void {
		$composer = $this->createMock(AgendaComposer::class);
		$composer->expects($this->once())
			->method('compose')
			->with(
				$this->callback(callback: 'is_array'),
				['subjectType' => 'employee', 'subjectId' => 'emp-1', 'from' => '2026-09-01', 'to' => '2026-09-07', 'memberEmployeeIds' => []]
			)
			->willReturn([['kind' => 'leave']]);

		$response = $this->agendaController($composer)->agenda(
			subjectType: ' employee ',
			subjectId: 'emp-1',
			from: '2026-09-01',
			to: '2026-09-07'
		);

		$this->assertSame([['kind' => 'leave']], $response->getData()['entries']);
	}//end testTheAgendaAsksTheComposerForTheRequestedSubjectAndDays()

	/**
	 * `GET /api/agenda` refuses a subject kind it does not serve.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-001
	 */
	public function testTheAgendaRefusesAnUnknownSubjectKind(): void {
		$response = $this->agendaController()->agenda(
			subjectType: 'department',
			subjectId: 'unit-1',
			from: '2026-09-01',
			to: '2026-09-07'
		);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testTheAgendaRefusesAnUnknownSubjectKind()

	/**
	 * `GET /api/agenda` answers the window it was asked for, and the entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-001
	 */
	public function testTheAgendaAnswersTheWindowAndTheEntries(): void {
		$response = $this->agendaController()->agenda(
			subjectType: 'employee',
			subjectId: 'employee-1',
			from: '2026-09-01',
			to: '2026-09-07'
		);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['subjectType', 'subjectId', 'from', 'to', 'entries'],
			array_keys($response->getData())
		);
		$this->assertSame('2026-09-01', $response->getData()['from']);
		$this->assertSame('2026-09-07', $response->getData()['to']);
	}//end testTheAgendaAnswersTheWindowAndTheEntries()

	/**
	 * `GET /api/leave/schedule` without a unit covers the colleagues the caller may read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	public function testTheScheduleWithoutAnOrgUnitCoversTheCallersColleagues(): void {
		$response = $this->leaveController()->schedule(orgUnitId: '', from: '2026-09-01', to: '2026-09-07');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('', $response->getData()['orgUnitId']);
	}//end testTheScheduleWithoutAnOrgUnitCoversTheCallersColleagues()

	/**
	 * `GET /api/leave/schedule` without a unit refuses a caller who has no colleagues to read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	public function testTheScheduleWithoutAnOrgUnitRefusesACallerWithNoColleagues(): void {
		$response = $this->leaveController(scope: null)->schedule(orgUnitId: '', from: '2026-09-01', to: '2026-09-07');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testTheScheduleWithoutAnOrgUnitRefusesACallerWithNoColleagues()

	/**
	 * `GET /api/leave/schedule` refuses an unusable window with the window sentence.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	public function testTheScheduleRefusesAnUnusableWindowWithItsSentence(): void {
		$response = $this->leaveController()->schedule(orgUnitId: 'unit-1', from: '2026-09-07', to: '2026-09-01');

		$this->assertSame([Http::STATUS_BAD_REQUEST, ['error' => 'from en to moeten geldige datums zijn, met to op of na from.']], [$response->getStatus(), $response->getData()]);
	}//end testTheScheduleRefusesAnUnusableWindowWithItsSentence()

	/**
	 * `GET /api/leave/schedule` answers the member count beside the entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	public function testTheScheduleAnswersTheMemberCountAndTheEntries(): void {
		$response = $this->leaveController()->schedule(
			orgUnitId: 'unit-1',
			from: '2026-09-01',
			to: '2026-09-07'
		);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['orgUnitId', 'from', 'to', 'memberCount', 'entries'],
			array_keys($response->getData())
		);
	}//end testTheScheduleAnswersTheMemberCountAndTheEntries()

	/**
	 * `GET /api/leave/schedule` refuses a unit the caller may not read, and
	 * reads no leave for it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	public function testTheScheduleRefusesAUnitTheCallerMayNotRead(): void {
		$response = $this->leaveController(scope: null)->schedule(orgUnitId: 'unit-other', from: '2026-09-01', to: '2026-09-07');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertArrayNotHasKey('entries', $response->getData());
	}//end testTheScheduleRefusesAUnitTheCallerMayNotRead()

	/**
	 * The member count is the members the unit agenda rule admits.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	public function testTheScheduleCountsTheAdmittedMembers(): void {
		$response = $this->leaveController()->schedule(orgUnitId: 'unit-1', from: '2026-09-01', to: '2026-09-07');

		$this->assertSame(1, $response->getData()['memberCount']);
	}//end testTheScheduleCountsTheAdmittedMembers()

	/**
	 * `GET /api/leave/coverage` answers 404 for a request this caller may not
	 * see, and says nothing about whether it exists.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S02
	 */
	public function testCoverageAnswersNotFoundForARequestTheCallerMayNotSee(): void {
		$response = $this->leaveController(null)->coverage(leaveRequestId: 'request-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testCoverageAnswersNotFoundForARequestTheCallerMayNotSee()

	/**
	 * `GET /api/leave/coverage` says plainly that a requester with no org unit
	 * has no minimum, rather than answering that coverage is fine.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S02
	 */
	public function testCoverageNamesTheMissingOrgUnitRatherThanAnsweringFine(): void {
		$response = $this->leaveController(['id' => 'request-1', 'employeeId' => 'employee-1'])
			->coverage(leaveRequestId: 'request-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('no-org-unit', $response->getData()['reason']);
		$this->assertFalse($response->getData()['belowMinimum']);
	}//end testCoverageNamesTheMissingOrgUnitRatherThanAnsweringFine()
	/**
	 * `GET /api/leave/coverage` refuses a blank request id with 400.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S02
	 */
	public function testCoverageRefusesWithoutARequestId(): void {
		$response = $this->leaveController(['id' => 'request-1'])->coverage(leaveRequestId: '  ');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'leaveRequestId is verplicht.'], $response->getData());
	}//end testCoverageRefusesWithoutARequestId()

	/**
	 * The schedule hands the composer only the request ids the caller's own RBAC resolves; id-less requests are skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	public function testTheScheduleRedactsTheRequestsTheCallerMayNotSee(): void {
		$requests = [
			['id' => 'lr-visible', 'employeeId' => 'employee-1'],
			['id' => 'lr-hidden', 'employeeId' => 'employee-2'],
			['id' => ' ', 'employeeId' => 'employee-3'],
			['employeeId' => 'employee-4'],
		];
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('loadAll')->willReturnCallback(static fn (string $schema): array => ($schema === 'LeaveRequest') ? $requests : []);

		$rbac = $this->createMock(RbacObjectReader::class);
		$rbac->expects($this->exactly(2))
			->method('findOrNull')
			->willReturnCallback(static fn (string $id, string $schema): ?array => ($id === 'lr-visible' && $schema === 'LeaveRequest') ? ['id' => $id] : null);

		$schedule = $this->createMock(DepartmentLeaveScheduleService::class);
		$schedule->expects($this->once())
			->method('compose')
			->with($requests, ['employee-1'], $this->anything(), $this->anything(), ['lr-visible'])
			->willReturn([['requestId' => 'lr-visible']]);

		$access = $this->createMock(AgendaReadAccess::class);
		$access->method('employeeScope')->willReturn(['ids' => ['employee-1'], 'all' => true, 'full' => []]);

		$controller = $this->controllerOver(schedule: $schedule, access: $access, gateway: $gateway, rbac: $rbac);

		$response = $controller->schedule(orgUnitId: 'unit-1', from: '2026-09-01', to: '2026-09-07');

		$this->assertSame([['requestId' => 'lr-visible', 'employeeName' => '']], $response->getData()['entries']);
	}//end testTheScheduleRedactsTheRequestsTheCallerMayNotSee()

	/**
	 * A colleague's name reaches the schedule entry, and a missing name is empty rather than absent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-S01
	 */
	public function testTheScheduleEntriesCarryTheNameOfTheEmployeeWhoIsAway(): void {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('loadAll')->willReturnCallback(
			static fn (string $schema): array => ($schema === 'Employee')
				? [['id' => 'employee-1', 'firstName' => 'Anna', 'lastName' => 'de Vries'], ['id' => 'employee-2']]
				: []
		);

		$schedule = $this->createMock(DepartmentLeaveScheduleService::class);
		$schedule->method('compose')->willReturn(
			[
				['requestId' => 'lr-1', 'employeeId' => 'employee-1'],
				['requestId' => 'lr-2', 'employeeId' => 'employee-2'],
				['requestId' => 'lr-3', 'employeeId' => 'employee-9'],
			]
		);

		$access = $this->createMock(AgendaReadAccess::class);
		$access->method('employeeScope')->willReturn(['ids' => ['employee-1'], 'all' => true, 'full' => []]);

		$controller = $this->controllerOver(schedule: $schedule, access: $access, gateway: $gateway);

		$entries = $controller->schedule(orgUnitId: 'unit-1', from: '2026-09-01', to: '2026-09-07')->getData()['entries'];

		$this->assertSame('Anna de Vries', $entries[0]['employeeName']);
		$this->assertSame('', $entries[1]['employeeName']);
		$this->assertSame('', $entries[2]['employeeName']);
	}//end testTheScheduleEntriesCarryTheNameOfTheEmployeeWhoIsAway()
	/**
	 * A schedule controller over the given collaborators, with mocks for the rest.
	 *
	 * @param object      $schedule The schedule service mock.
	 * @param object      $access   The read-access mock.
	 * @param object      $gateway  The gateway mock.
	 * @param object|null $rbac     The RBAC reader mock, or a fresh one.
	 *
	 * @return LeaveScheduleController
	 */
	private function controllerOver(object $schedule, object $access, object $gateway, ?object $rbac = null): LeaveScheduleController {
		return new LeaveScheduleController(
			$this->createMock(IRequest::class),
			$gateway,
			$schedule,
			$this->createMock(LeaveCoverageWarning::class),
			($rbac ?? $this->createMock(RbacObjectReader::class)),
			$access
		);
	}//end controllerOver()

}//end class
