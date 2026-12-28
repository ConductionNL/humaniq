<?php

/**
 * Unit tests for PayrollAdjustmentLineGuard.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-payroll-mutation-lineage/tasks.md#task-2.4
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\PayrollAdjustmentLineGuard;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A correction may only name a line of its own original payslip.
 *
 *
 * @spec openspec/specs/payroll-mutation-lineage/spec.md#requirement-corrections-and-mutation-reports-shall-point-at-payslip-lines-req-pml-003
 */
#[CoversClass(\OCA\Humaniq\Listener\PayrollAdjustmentLineGuard::class)]
#[UsesClass(\OCA\Humaniq\Listener\PreSaveEvents::class)]
final class PayrollAdjustmentLineGuardTest extends TestCase {

	/**
	 * A line of another employee's payslip is refused.
	 *
	 * @return void
	 */
	public function testALineOfAnotherPayslipIsRefused(): void {
		$refusal = PayrollAdjustmentLineGuard::refusal(
			adjustment: ['originalPayslipId' => 'slip-may-emp-1', 'correctsPayslipLineId' => 'line-9'],
			line: ['id' => 'line-9', 'payslipId' => 'slip-may-emp-2']
		);

		self::assertSame('Een correctie kan alleen een regel van haar eigen oorspronkelijke loonstrook corrigeren.', $refusal);
	}//end testALineOfAnotherPayslipIsRefused()

	/**
	 * A line of the correction's own payslip, or no line at all, is accepted.
	 *
	 * @return void
	 */
	public function testAnOwnLineOrNoLineIsAccepted(): void {
		self::assertNull(PayrollAdjustmentLineGuard::refusal(
			adjustment: ['originalPayslipId' => 'slip-may-emp-1', 'correctsPayslipLineId' => 'line-1'],
			line: ['id' => 'line-1', 'payslipId' => 'slip-may-emp-1']
		));
		self::assertNull(PayrollAdjustmentLineGuard::refusal(adjustment: ['originalPayslipId' => 'slip-may-emp-1'], line: null));
		self::assertNull(PayrollAdjustmentLineGuard::refusal(adjustment: ['originalPayslipId' => 'slip-may-emp-1', 'correctsPayslipLineId' => '  '], line: null));
	}//end testAnOwnLineOrNoLineIsAccepted()

	/**
	 * A line that does not exist, or a correction without an original payslip, is refused.
	 *
	 * @return void
	 */
	public function testAMissingLineOrPayslipIsRefused(): void {
		self::assertSame(
			'De gekozen loonstrookregel bestaat niet.',
			PayrollAdjustmentLineGuard::refusal(adjustment: ['originalPayslipId' => 'slip-1', 'correctsPayslipLineId' => 'gone'], line: null)
		);
		self::assertNotNull(PayrollAdjustmentLineGuard::refusal(
			adjustment: ['correctsPayslipLineId' => 'line-1'],
			line: ['id' => 'line-1', 'payslipId' => 'slip-1']
		));
	}//end testAMissingLineOrPayslipIsRefused()

	/**
	 * The guard over a mocked gateway.
	 *
	 * @param HoursRegisterGateway&MockObject $gateway The gateway.
	 * @param LoggerInterface|null            $logger  The logger.
	 *
	 * @return PayrollAdjustmentLineGuard
	 */
	private function guard(HoursRegisterGateway&MockObject $gateway, ?LoggerInterface $logger=null): PayrollAdjustmentLineGuard {
		return new PayrollAdjustmentLineGuard(gateway: $gateway, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end guard()

	/**
	 * An entity of a schema.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('adj-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * A create naming a line of another payslip is refused; the line is read by id.
	 *
	 * @return void
	 */
	public function testHandleRefusesACreateNamingAForeignLine(): void {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('resolveSchemaSlug')->with('12')->willReturn('PayrollAdjustment');
		$gateway->expects(self::once())->method('findObjectData')->with('line-9', 'PayslipLine')
			->willReturn(['id' => 'line-9', 'payslipId' => 'slip-2']);

		$event = new ObjectCreatingEvent($this->entity('12', ['originalPayslipId' => 'slip-1', 'correctsPayslipLineId' => ' line-9 ']));
		$this->guard($gateway)->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(['message' => 'Een correctie kan alleen een regel van haar eigen oorspronkelijke loonstrook corrigeren.'], $event->getErrors());
	}//end testHandleRefusesACreateNamingAForeignLine()

	/**
	 * An update naming its own line passes.
	 *
	 * @return void
	 */
	public function testHandleAcceptsAnUpdateNamingAnOwnLine(): void {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('resolveSchemaSlug')->willReturn('payrolladjustment');
		$gateway->expects(self::once())->method('findObjectData')->with('line-1', 'PayslipLine')
			->willReturn(['id' => 'line-1', 'payslipId' => 'slip-1']);

		$new   = $this->entity('12', ['originalPayslipId' => 'slip-1', 'correctsPayslipLineId' => 'line-1']);
		$event = new ObjectUpdatingEvent($new, $this->entity('12', []));
		$this->guard($gateway)->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertSame([], $event->getErrors());
	}//end testHandleAcceptsAnUpdateNamingAnOwnLine()

	/**
	 * Another schema, another event, or no line named: nothing is read.
	 *
	 * @return void
	 */
	public function testHandleIgnoresOtherObjectsAndUnlinkedCorrections(): void {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('resolveSchemaSlug')->willReturnCallback(static fn (string $id): string => ($id === '12' ? 'PayrollAdjustment' : 'Payslip'));
		$gateway->expects(self::never())->method('findObjectData');
		$guard = $this->guard($gateway);

		$other = new ObjectCreatingEvent($this->entity('7', ['correctsPayslipLineId' => 'line-1']));
		$guard->handle($other);
		self::assertFalse($other->isPropagationStopped());

		$unlinked = new ObjectCreatingEvent($this->entity('12', ['originalPayslipId' => 'slip-1', 'correctsPayslipLineId' => '  ']));
		$guard->handle($unlinked);
		self::assertFalse($unlinked->isPropagationStopped());

		$guard->handle(new ObjectCreatedEvent($this->entity('12', ['correctsPayslipLineId' => 'line-1'])));
	}//end testHandleIgnoresOtherObjectsAndUnlinkedCorrections()

	/**
	 * A failing read refuses the save and logs a warning.
	 *
	 * @return void
	 */
	public function testHandleRefusesWhenTheLineCannotBeRead(): void {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('resolveSchemaSlug')->willReturn('payrolladjustment');
		$gateway->method('findObjectData')->willThrowException(new \RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'humaniq: PayrollAdjustmentLineGuard could not read a payslip line',
			['exception' => 'db down']
		);

		$event = new ObjectCreatingEvent($this->entity('12', ['originalPayslipId' => 'slip-1', 'correctsPayslipLineId' => 'line-1']));
		$this->guard($gateway, $logger)->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(['message' => 'De loonstrookregel kon niet worden gecontroleerd; probeer het later opnieuw.'], $event->getErrors());
	}//end testHandleRefusesWhenTheLineCannotBeRead()
}//end class
