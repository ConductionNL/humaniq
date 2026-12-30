<?php

/**
 * Approving a payroll run credits its overtime, marks its claims reimbursed and settles its reserves.
 *
 * @category Test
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Kernel\Contracts\OvertimeCreditServiceInterface;
use OCA\Humaniq\Kernel\Contracts\PayrollExpenseFoldServiceInterface;
use OCA\Humaniq\Listener\PayrollRunApprovedListener;
use OCA\Humaniq\Service\ReservationPayoutApprovalService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Only the move from draft to approved starts the three steps, and a failing step does not stop the others.
 */
#[AllowMockObjectsWithoutExpectations]
#[CoversClass(\OCA\Humaniq\Listener\PayrollRunApprovedListener::class)]
class PayrollRunApprovedListenerTest extends TestCase {

	/**
	 * The overtime credit service.
	 *
	 * @var OvertimeCreditServiceInterface&MockObject
	 */
	private OvertimeCreditServiceInterface $credits;

	/**
	 * The expense fold service.
	 *
	 * @var PayrollExpenseFoldServiceInterface&MockObject
	 */
	private PayrollExpenseFoldServiceInterface $expenses;

	/**
	 * The reservation payout service.
	 *
	 * @var ReservationPayoutApprovalService&MockObject
	 */
	private ReservationPayoutApprovalService $reservations;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->credits = $this->createMock(OvertimeCreditServiceInterface::class);
		$this->expenses = $this->createMock(PayrollExpenseFoldServiceInterface::class);
		$this->reservations = $this->createMock(ReservationPayoutApprovalService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Build a payroll run in a status.
	 *
	 * @param string $status The run's status
	 *
	 * @return ObjectEntity
	 */
	private function payrollRun(string $status): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('run-5');
		$entity->setSchema('PayrollRun');
		$entity->setObject(['period' => '2026-05', 'status' => $status]);
		return $entity;
	}//end payrollRun()

	/**
	 * Build an update event from one status to another.
	 *
	 * @param string $from The status before
	 * @param string $to   The status after
	 *
	 * @return ObjectUpdatedEvent
	 */
	private function update(string $from, string $to): ObjectUpdatedEvent {
		return new ObjectUpdatedEvent($this->payrollRun($to), $this->payrollRun($from));
	}//end update()

	/**
	 * Build the listener with all three services.
	 *
	 * @return PayrollRunApprovedListener
	 */
	private function listener(): PayrollRunApprovedListener {
		return new PayrollRunApprovedListener($this->credits, $this->logger, $this->expenses, $this->reservations);
	}//end listener()

	/**
	 * Approving a draft run runs the three steps for that run.
	 *
	 * @return void
	 */
	public function testApprovingADraftRunRunsAllThreeSteps(): void {
		$this->credits->expects($this->once())->method('creditForRun')->with('run-5');
		$this->expenses->expects($this->once())->method('markReimbursed')->with('run-5');
		$this->reservations->expects($this->once())->method('onRunApproved')->with('run-5');

		$this->listener()->handle($this->update('draft', 'approved'));
	}//end testApprovingADraftRunRunsAllThreeSteps()

	/**
	 * Any other move of the status runs nothing.
	 *
	 * @return void
	 */
	public function testOtherStatusMovesRunNothing(): void {
		$this->credits->expects($this->never())->method('creditForRun');
		$this->expenses->expects($this->never())->method('markReimbursed');
		$this->reservations->expects($this->never())->method('onRunApproved');

		$listener = $this->listener();
		$listener->handle($this->update('approved', 'approved'));
		$listener->handle($this->update('draft', 'draft'));
		$listener->handle($this->update('approved', 'draft'));
		$listener->handle($this->update('approved', 'paid'));
	}//end testOtherStatusMovesRunNothing()

	/**
	 * An event that is not an object update is ignored.
	 *
	 * @return void
	 */
	public function testAnEventThatIsNotAnObjectUpdateIsIgnored(): void {
		$this->credits->expects($this->never())->method('creditForRun');

		$this->listener()->handle(new Event());
	}//end testAnEventThatIsNotAnObjectUpdateIsIgnored()

	/**
	 * A step that throws is logged and the other steps still run.
	 *
	 * @return void
	 */
	public function testAFailingStepIsLoggedAndTheOthersStillRun(): void {
		$this->credits->method('creditForRun')->willThrowException(new \RuntimeException('no hours register'));
		$this->expenses->expects($this->once())->method('markReimbursed')->with('run-5');
		$this->reservations->expects($this->once())->method('onRunApproved')->with('run-5');
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('crediting the overtime of payroll run run-5 failed: no hours register'));

		$this->listener()->handle($this->update('draft', 'approved'));
	}//end testAFailingStepIsLoggedAndTheOthersStillRun()

	/**
	 * Each failing step is logged with its own message.
	 *
	 * @return void
	 */
	public function testEveryFailingStepIsLogged(): void {
		$this->credits->method('creditForRun')->willThrowException(new \RuntimeException('a'));
		$this->expenses->method('markReimbursed')->willThrowException(new \RuntimeException('b'));
		$this->reservations->method('onRunApproved')->willThrowException(new \RuntimeException('c'));

		$messages = [];
		$this->logger->method('error')->willReturnCallback(
			static function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$this->listener()->handle($this->update('draft', 'approved'));

		$this->assertCount(3, $messages);
		$this->assertStringContainsString('marking the claims of payroll run run-5 reimbursed failed: b', $messages[1]);
		$this->assertStringContainsString('settling the reserves of payroll run run-5 failed: c', $messages[2]);
	}//end testEveryFailingStepIsLogged()

	/**
	 * Without the optional services only the overtime is credited.
	 *
	 * @return void
	 */
	public function testWithoutTheOptionalServicesOnlyOvertimeIsCredited(): void {
		$this->credits->expects($this->once())->method('creditForRun')->with('run-5');

		$listener = new PayrollRunApprovedListener($this->credits, $this->logger);
		$listener->handle($this->update('draft', 'approved'));
	}//end testWithoutTheOptionalServicesOnlyOvertimeIsCredited()
}//end class
