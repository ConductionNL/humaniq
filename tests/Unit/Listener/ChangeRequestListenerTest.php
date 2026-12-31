<?php

/**
 * Unit tests for ChangeRequestListener's routing and failure handling.
 *
 * The end-to-end flow lives in EmployeeChangeRequestFlowTest; this pins the
 * edges: events for other schemas or of other kinds are ignored, a failing
 * pre-save check refuses the write, and a failing apply never throws.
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
 *
 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Kernel\Contracts\ChangeRequestApplierInterface;
use OCA\Humaniq\Kernel\Contracts\ChangeRequestServiceInterface;
use OCA\Humaniq\Listener\ChangeRequestListener;
use OCA\Humaniq\Service\OrgLookupInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Routing and failures.
 */
#[CoversClass(\OCA\Humaniq\Listener\ChangeRequestListener::class)]
#[UsesTrait(\OCA\Humaniq\Listener\PreSaveEvents::class)]
class ChangeRequestListenerTest extends TestCase {

	/**
	 * @var ChangeRequestServiceInterface&MockObject
	 */
	private ChangeRequestServiceInterface $service;

	/**
	 * @var ChangeRequestApplierInterface&MockObject
	 */
	private ChangeRequestApplierInterface $applier;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The listener with mocked collaborators; every schema id resolves to itself.
	 *
	 * @return ChangeRequestListener
	 */
	private function listener(): ChangeRequestListener {
		$gateway = $this->createMock(OrgLookupInterface::class);
		$gateway->method('resolveSchemaSlug')->willReturnArgument(0);
		$this->service = $this->createMock(ChangeRequestServiceInterface::class);
		$this->applier = $this->createMock(ChangeRequestApplierInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);

		return new ChangeRequestListener($gateway, $this->service, $this->applier, $this->logger);
	}//end listener()

	/**
	 * An entity of the given schema.
	 *
	 * @param string $schema The schema.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $schema = 'EmployeeChangeRequest'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('req-1');
		$entity->setSchema($schema);
		$entity->setObject(['field' => 'iban']);
		return $entity;
	}//end entity()

	/**
	 * A plain event and an event for another schema touch nothing.
	 *
	 * @return void
	 */
	public function testOtherEventsAndSchemasAreIgnored(): void {
		$listener = $this->listener();
		$this->service->expects($this->never())->method('prepare');
		$this->applier->expects($this->never())->method('apply');

		$listener->handle(new Event());
		$event = new ObjectCreatingEvent($this->entity('Employee'));
		$listener->handle($event);
		$listener->handle(new ObjectCreatedEvent($this->entity('Employee')));

		$this->assertFalse($event->isPropagationStopped());
	}//end testOtherEventsAndSchemasAreIgnored()

	/**
	 * A pre-save check that throws refuses the write with a sentence and logs it.
	 *
	 * @return void
	 */
	public function testAFailingCheckRefusesTheWrite(): void {
		$listener = $this->listener();
		$this->service->method('decide')->willThrowException(new \RuntimeException('rules unreadable'));
		$this->logger->expects($this->once())->method('warning')
			->with('humaniq: ChangeRequestListener could not check a change request', ['exception' => 'rules unreadable']);

		$event = new ObjectUpdatingEvent($this->entity(), $this->entity());
		$listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(['message' => 'Het wijzigingsverzoek kon niet worden gecontroleerd en is niet opgeslagen.'], $event->getErrors());
	}//end testAFailingCheckRefusesTheWrite()

	/**
	 * A failing apply after the save is logged and never thrown.
	 *
	 * @return void
	 */
	public function testAFailingApplyIsLoggedAndSwallowed(): void {
		$listener = $this->listener();
		$this->applier->expects($this->once())->method('apply')->with('req-1', ['field' => 'iban'])
			->willThrowException(new \RuntimeException('employee locked'));
		$this->logger->expects($this->once())->method('warning')
			->with('humaniq: ChangeRequestListener could not apply a change request', ['exception' => 'employee locked']);

		$listener->handle(new ObjectCreatedEvent($this->entity()));
	}//end testAFailingApplyIsLoggedAndSwallowed()
}//end class
