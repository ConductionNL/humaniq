<?php

/**
 * The Expense claim lifecycle as declared, its guard and its stamps.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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
 * @spec openspec/specs/humaniq-expenses/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Lifecycle\NoSelfApprovalGuard;
use OCA\Humaniq\Listener\ApprovalDecisionStampListener;
use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the declared Expense lifecycle.
 */
class ExpenseLifecycleDeclarationTest extends TestCase {

	private const CLAIM = [
		'employeeId' => 'f1a3c2b4-0d5e-4c6f-8a7b-9c0d1e2f3a4b',
		'userId' => 'sjansen',
		'title' => 'Hotel',
		'amount' => 120.5,
		'currency' => 'EUR',
		'category' => 'accommodation',
		'expenseDate' => '2026-07-02',
	];

	/**
	 * The declared Expense transitions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function edges(): array {
		return RegisterSchemaValidator::schema('Expense')['configuration']['x-openregister-lifecycle']['transitions'];
	}//end edges()

	/**
	 * Run one status move through the stamp listener as `$actor` and return its stamps.
	 *
	 * @param array<string, mixed> $before The stored claim.
	 * @param string               $to     The new status.
	 * @param string               $actor  The session user.
	 *
	 * @return array<string, mixed>
	 */
	private function move(array $before, string $to, string $actor): array {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($actor);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$event = new ObjectUpdatingEvent($this->entity(array_merge($before, ['status' => $to])), $this->entity($before));
		(new ApprovalDecisionStampListener($session))->handle($event);

		return $event->getModifiedData();
	}//end move()

	/**
	 * An Expense entity holding `$data`.
	 *
	 * @param array<string, mixed> $data The claim.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('exp-1');
		$entity->setSchema('Expense');
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * A draft claim submits to submitted, and the submit stamps submittedAt.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-expenses/spec.md
	 */
	public function testADraftClaimSubmitsAndIsStamped(): void {
		$submit = $this->edges()['submit'];
		self::assertContains('draft', $submit['from']);
		self::assertSame('submitted', $submit['to']);

		$stamps = $this->move(array_merge(self::CLAIM, ['status' => 'draft']), 'submitted', 'sjansen');
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string) ($stamps['submittedAt'] ?? ''));
	}//end testADraftClaimSubmitsAndIsStamped()

	/**
	 * Reimburse is reachable only from approved and ends the claim.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-expenses/spec.md
	 */
	public function testReimburseIsOnlyReachableFromApproved(): void {
		$edges = $this->edges();
		self::assertSame(['approved'], $edges['reimburse']['from']);
		self::assertSame('reimbursed', $edges['reimburse']['to']);

		foreach ($edges as $action => $edge) {
			self::assertNotContains('reimbursed', (array) $edge['from'], 'reimbursed is terminal, yet ' . $action . ' leaves it');
		}
	}//end testReimburseIsOnlyReachableFromApproved()

	/**
	 * The claimant cannot approve or reject their own claim: both edges run
	 * NoSelfApprovalGuard, which denies them with a message.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-expenses/spec.md
	 */
	public function testAnEmployeeCannotDecideTheirOwnClaim(): void {
		$edges = $this->edges();
		$claim = array_merge(self::CLAIM, ['status' => 'submitted']);

		foreach (['approve', 'reject'] as $action) {
			self::assertSame(NoSelfApprovalGuard::class, $edges[$action]['requires']);
			$result = (new NoSelfApprovalGuard())->check($claim, $action, 'sjansen');
			self::assertFalse($result->isAllowed(), $action . ' by the claimant must be denied');
			self::assertNotEmpty($result->getMessage());
		}
	}//end testAnEmployeeCannotDecideTheirOwnClaim()

	/**
	 * Another user approves: the guard allows it, the edge leads to approved,
	 * and the carrying write stamps that user and the time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-expenses/spec.md
	 */
	public function testAManagerApprovesAnotherEmployeesClaim(): void {
		$claim = array_merge(self::CLAIM, ['status' => 'submitted']);

		self::assertTrue((new NoSelfApprovalGuard())->check($claim, 'approve', 'mmanager')->isAllowed());
		self::assertSame('approved', $this->edges()['approve']['to']);

		$stamps = $this->move($claim, 'approved', 'mmanager');
		self::assertSame('mmanager', $stamps['approvedBy']);
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', (string) $stamps['approvedAt']);
	}//end testAManagerApprovesAnotherEmployeesClaim()

}//end class
