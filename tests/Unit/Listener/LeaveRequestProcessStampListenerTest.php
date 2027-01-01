<?php

/**
 * LeaveRequestProcessStampListener: who decided a leave request and when,
 * per edge of design D1, inert to client input, history kept on resubmit.
 *
 * @category Tests
 * @package  OCA\Humaniq\Tests\Unit\Listener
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

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\LeaveRequestProcessStampListener;
use OCA\Humaniq\Support\HistoricImportScope;
use OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesQueryInterface;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\LeaveCoverageWarning;
use OCA\Humaniq\Service\OrgResolutionService;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use OCA\Humaniq\Tests\Unit\Support\FakeSchemaMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\Humaniq\Listener\LeaveRequestProcessStampListener::class)]
#[UsesClass(\OCA\Humaniq\Service\HoursRegisterGateway::class)]
#[UsesClass(\OCA\Humaniq\Service\OrgResolutionService::class)]
#[UsesClass(\OCA\Humaniq\Support\HistoricImportScope::class)]
#[UsesClass(\OCA\Humaniq\Support\ProcessFieldRepairScope::class)]
class LeaveRequestProcessStampListenerTest extends TestCase {

	private const EARLIER = ['step' => 'manager', 'decision' => 'rejected', 'by' => 'manager0', 'at' => '2026-10-01T09:00:00Z', 'remark' => 'Te kort dag'];

	/**
	 * What the coverage warning answers, or the exception it throws; null: no warning.
	 *
	 * @var string|RuntimeException|null
	 */
	private string|RuntimeException|null $warning = null;

	/**
	 * The requests the coverage warning was asked about.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $askedAbout = [];

	private ?LoggerInterface $logger = null;

	private ?FakeObjectStore $store = null;

	private const STATES_QUERY = 'OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesQueryInterface';

	/**
	 * What OpenRegister answers to isKeepingStates(); null: no answer registered.
	 */
	private ?LifecycleStatesQueryInterface $historic = null;

	private ?\OCA\Humaniq\Support\ProcessFieldRepairScope $repair = null;

	private function keepingStates(bool $keeping): LifecycleStatesQueryInterface {
		return new class($keeping) implements LifecycleStatesQueryInterface {
			public function __construct(private readonly bool $keeping) {
			}

			public function isKeepingStates(): bool {
				return $this->keeping;
			}
		};
	}

	private function listener(string $uid = 'manager1'): LeaveRequestProcessStampListener {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');

		return new LeaveRequestProcessStampListener(
			gateway: new HoursRegisterGateway(
				container: new FakeContainer(['OCA\OpenRegister\Service\ObjectService' => ($this->store ?? new FakeObjectStore()), 'OCA\OpenRegister\Db\SchemaMapper' => new FakeSchemaMapper()]),
				settingsService: $settings,
				orgResolution: new OrgResolutionService()
			),
			userSession: $session,
			logger: $this->logger ?? new NullLogger(),
			coverage: $this->coverageWarning(),
			historic: new HistoricImportScope(new FakeContainer($this->historic === null ? [] : [self::STATES_QUERY => $this->historic])),
			repair: $this->repair
		);
	}

	private function coverageWarning(): LeaveCoverageWarning {
		$coverage = $this->createMock(LeaveCoverageWarning::class);
		$coverage->method('acceptedOnApproval')->willReturnCallback(function (array $request): ?string {
			$this->askedAbout[] = $request;
			if ($this->warning instanceof RuntimeException) {
				throw $this->warning;
			}

			return $this->warning;
		});
		return $coverage;
	}

	private static function entity(array $payload, string $schema = 'LeaveRequest'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setSchema($schema);
		$entity->setObject($payload);
		$entity->setUuid('lr-1');
		return $entity;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function update(array $incoming, array $stored, string $uid = 'manager1'): array {
		$event = new ObjectUpdatingEvent(self::entity($incoming), self::entity($stored));
		$this->listener($uid)->handle($event);
		$this->assertFalse($event->isPropagationStopped());
		return $event->getModifiedData();
	}

	public function testCreateStartsADraftWithNoProcessFields(): void {
		$event = new ObjectCreatingEvent(self::entity(['status' => 'approved', 'approvedBy' => 'attacker', 'decisions' => [self::EARLIER]]));
		$this->listener()->handle($event);

		$this->assertSame(
			['status' => 'draft', 'decisions' => [], 'submittedAt' => null, 'approvedBy' => null, 'approvedAt' => null, 'rejectionReason' => null, 'coverageWarningAccepted' => null],
			$event->getModifiedData()
		);
	}

	public function testAHistoricImportKeepsTheStateAndProcessFieldsItCarries(): void {
		$this->historic = $this->keepingStates(true);
		$event = new ObjectCreatingEvent(self::entity(['status' => 'approved', 'approvedBy' => 'hr1', 'decisions' => [self::EARLIER]]));
		$this->listener()->handle($event);

		$this->assertSame([], $event->getModifiedData(), 'inside the historic-import scope the create keeps what it carries');
	}

	public function testAHistoricImportUpdateMovesTheStateWithoutInventingAnApproval(): void {
		$this->historic = $this->keepingStates(true);
		$modified = $this->update(['status' => 'approved', 'approvedBy' => 'attacker'], ['status' => 'draft']);

		$this->assertArrayNotHasKey('status', $modified, 'the imported state is written as carried');
		$this->assertNull($modified['approvedBy']);
		$this->assertNull($modified['approvedAt']);
		$this->assertSame([], $modified['decisions'], 'an import adds no decision for the acting user');
	}

	public function testOutsideAHistoricImportAnApprovalIsStillStamped(): void {
		$this->historic = $this->keepingStates(false);
		$modified = $this->update(['status' => 'approved'], ['status' => 'submitted']);

		$this->assertSame('manager1', $modified['approvedBy']);
		$this->assertCount(1, $modified['decisions']);
	}

	public function testARepairWriteIsNotStamped(): void {
		$scope = new \OCA\Humaniq\Support\ProcessFieldRepairScope();
		$this->repair = $scope;
		$event = new ObjectUpdatingEvent(self::entity(['status' => 'approved', 'approvedBy' => null]), self::entity(['status' => 'approved', 'approvedBy' => 'admin']));
		$scope->run(fn () => $this->listener()->handle($event));

		$this->assertSame([], $event->getModifiedData(), 'inside the repair scope the write is left as it is');
	}

	public function testOutsideAHistoricImportTheCreateIsStillADraft(): void {
		$this->historic = $this->keepingStates(false);
		$event = new ObjectCreatingEvent(self::entity(['status' => 'approved', 'approvedBy' => 'attacker']));
		$this->listener()->handle($event);

		$this->assertSame('draft', $event->getModifiedData()['status']);
		$this->assertNull($event->getModifiedData()['approvedBy']);
	}

	/**
	 * A resubmit keeps the earlier decisions (scenario: History survives a resubmit).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-approval-steps/spec.md#REQ-LAS-001
	 */
	public function testSubmittingStampsTheTimeAndClearsTheVerdict(): void {
		$modified = $this->update(
			['status' => 'submitted', 'approvedBy' => 'attacker'],
			['status' => 'rejected', 'approvedBy' => 'manager0', 'approvedAt' => '2026-10-01T09:00:00Z', 'decisions' => [self::EARLIER]]
		);

		$this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $modified['submittedAt']);
		$this->assertNull($modified['approvedBy']);
		$this->assertNull($modified['approvedAt']);
		$this->assertSame([self::EARLIER], $modified['decisions'], 'a resubmit keeps the earlier decisions');
	}

	public function testTheManagerStepAppendsADecisionOnly(): void {
		$modified = $this->update(['status' => 'manager-approved', 'decisionRemark' => ' Akkoord '], ['status' => 'submitted', 'decisions' => [self::EARLIER]]);

		$this->assertNull($modified['approvedBy'], 'the final verdict is not stamped yet');
		$this->assertCount(2, $modified['decisions']);
		$this->assertSame(self::EARLIER, $modified['decisions'][0]);
		$this->assertSame(['manager', 'approved', 'manager1', 'Akkoord'], [$modified['decisions'][1]['step'], $modified['decisions'][1]['decision'], $modified['decisions'][1]['by'], $modified['decisions'][1]['remark']]);
	}

	/**
	 * A forged approver is overwritten with the signed-in user (scenario: A forged approver is overwritten).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-approval-steps/spec.md#REQ-LAS-001
	 */
	public function testApprovingStampsTheSessionUserNotTheClient(): void {
		$modified = $this->update(['status' => 'approved', 'approvedBy' => 'attacker', 'approvedAt' => '1999-01-01T00:00:00Z'], ['status' => 'submitted']);

		$this->assertSame('manager1', $modified['approvedBy']);
		$this->assertNotSame('1999-01-01T00:00:00Z', $modified['approvedAt']);
		$this->assertSame('manager', $modified['decisions'][0]['step']);
		$this->assertSame('approved', $modified['decisions'][0]['decision']);
	}

	/**
	 * The HR step is listed after the manager's (scenario: HR completes the approval).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-approval-steps/spec.md#REQ-LAS-002
	 */
	public function testTheHrStepIsRecordedAsHr(): void {
		$manager = ['step' => 'manager', 'decision' => 'approved', 'by' => 'manager1', 'at' => '2026-11-01T09:00:00Z', 'remark' => null];
		$modified = $this->update(['status' => 'approved'], ['status' => 'manager-approved', 'decisions' => [$manager]], 'hr-ellen');

		$this->assertSame('hr-ellen', $modified['approvedBy']);
		$this->assertSame([$manager['step'], 'hr'], array_column($modified['decisions'], 'step'));
		$this->assertSame('hr-ellen', $modified['decisions'][1]['by']);
	}

	/**
	 * A withdrawal is recorded in the decisions list with who withdrew it and when (scenario: History).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-W01
	 */
	public function testWithdrawingAppendsADecisionWithWhoAndWhen(): void {
		$modified = $this->update(['status' => 'withdrawn', 'decisionRemark' => ' Toch niet nodig '], ['status' => 'submitted', 'decisions' => [self::EARLIER]]);

		$this->assertCount(2, $modified['decisions']);
		$this->assertSame(self::EARLIER, $modified['decisions'][0]);
		$this->assertSame(['employee', 'withdrawn', 'manager1', 'Toch niet nodig'], [$modified['decisions'][1]['step'], $modified['decisions'][1]['decision'], $modified['decisions'][1]['by'], $modified['decisions'][1]['remark']]);
		$this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $modified['decisions'][1]['at']);
	}

	/**
	 * A rejection is stamped with its remark (scenario: An employee sees who rejected their leave).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-approval-steps/spec.md#REQ-LAS-001
	 */
	public function testRejectingKeepsTheReasonAsRemarkAndField(): void {
		$modified = $this->update(['status' => 'rejected', 'rejectionReason' => ' Geen bezetting '], ['status' => 'submitted']);

		$this->assertSame('Geen bezetting', $modified['rejectionReason']);
		$this->assertSame('Geen bezetting', $modified['decisions'][0]['remark']);
		$this->assertSame('rejected', $modified['decisions'][0]['decision']);
	}

	public function testAWriteWithoutAnEdgeRestoresTheStoredFields(): void {
		$stored = ['status' => 'approved', 'approvedBy' => 'manager1', 'approvedAt' => '2026-11-01T09:00:00Z', 'decisions' => [self::EARLIER], 'submittedAt' => '2026-10-31T08:00:00Z'];
		$modified = $this->update(['status' => 'approved', 'approvedBy' => 'attacker', 'decisions' => [], 'reason' => 'x'], $stored);

		$this->assertSame('manager1', $modified['approvedBy']);
		$this->assertSame([self::EARLIER], $modified['decisions']);
		$this->assertSame('2026-10-31T08:00:00Z', $modified['submittedAt']);
	}

	public function testOtherSchemasAreLeftAlone(): void {
		$event = new ObjectCreatingEvent(self::entity(['status' => 'approved'], 'Timesheet'));
		$this->listener()->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}

	public function testApprovingRecordsTheCoverageWarningThatWasThere(): void {
		$this->warning = 'Op maandag 3 augustus is 1 van de minimaal 2 aanwezig; Jansen is al afwezig.';
		$modified = $this->update(
			['status' => 'approved', 'coverageWarningAccepted' => 'client text'],
			['status' => 'submitted', 'employeeId' => 'emp-1', 'startDate' => '2026-08-03', 'endDate' => '2026-08-07']
		);

		$this->assertSame($this->warning, $modified['coverageWarningAccepted']);
		$this->assertCount(1, $this->askedAbout);
		$this->assertSame(['emp-1', '2026-08-03', '2026-08-07'], [$this->askedAbout[0]['employeeId'], $this->askedAbout[0]['startDate'], $this->askedAbout[0]['endDate']]);
	}

	public function testTheManagerStepRecordsTheWarningItAccepted(): void {
		$this->warning = 'Op maandag 3 augustus is 1 van de minimaal 2 aanwezig.';
		$modified = $this->update(['status' => 'manager-approved'], ['status' => 'submitted', 'employeeId' => 'emp-1']);

		$this->assertSame($this->warning, $modified['coverageWarningAccepted']);
	}

	public function testApprovingWithoutAWarningRecordsNoneWhateverTheClientSends(): void {
		$modified = $this->update(['status' => 'approved', 'coverageWarningAccepted' => 'client text'], ['status' => 'submitted']);

		$this->assertNull($modified['coverageWarningAccepted']);
	}

	public function testRejectingAsksNoWarningAndKeepsTheStoredOne(): void {
		$modified = $this->update(
			['status' => 'rejected', 'coverageWarningAccepted' => 'client text'],
			['status' => 'manager-approved', 'coverageWarningAccepted' => 'accepted by the manager']
		);

		$this->assertSame('accepted by the manager', $modified['coverageWarningAccepted']);
		$this->assertSame([], $this->askedAbout);
	}

	public function testAWarningThatCannotBeComposedDoesNotRefuseTheApproval(): void {
		$this->warning = new RuntimeException('register offline');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('coverage warning'));
		$this->logger = $logger;

		$modified = $this->update(['status' => 'approved'], ['status' => 'submitted']);

		$this->assertNull($modified['coverageWarningAccepted']);
		$this->assertSame('manager1', $modified['approvedBy']);
	}

	public function testAnUpdateOfAnotherSchemaIsLeftAlone(): void {
		$event = new ObjectUpdatingEvent(self::entity(['status' => 'approved'], 'Timesheet'), self::entity(['status' => 'draft'], 'Timesheet'));
		$this->listener()->handle($event);

		$this->assertSame([], $event->getModifiedData());
		$this->assertFalse($event->isPropagationStopped());
	}

	public function testWithoutTheOldObjectTheStoredRequestIsRead(): void {
		$this->store = new FakeObjectStore();
		$this->store->seed('LeaveRequest', 'lr-1', ['status' => 'approved', 'approvedBy' => 'manager1', 'decisions' => [self::EARLIER]]);
		$event = new ObjectUpdatingEvent(self::entity(['status' => 'approved', 'approvedBy' => 'attacker', 'decisions' => []]));

		$this->listener()->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame('manager1', $event->getModifiedData()['approvedBy']);
		$this->assertSame([self::EARLIER], $event->getModifiedData()['decisions']);
	}

	public function testAnUpdateWhoseStoredRequestCannotBeLoadedIsRefused(): void {
		$event = new ObjectUpdatingEvent(self::entity(['status' => 'approved']));

		$this->listener()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(['message' => 'De verlofaanvraag kon niet worden geladen; de wijziging is niet opgeslagen.'], $event->getErrors());
		$this->assertSame([], $event->getModifiedData());
	}
}
