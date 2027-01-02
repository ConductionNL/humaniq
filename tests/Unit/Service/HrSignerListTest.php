<?php

/**
 * Unit tests for the signers of an HR document signature request.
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

use OCA\Humaniq\Service\HrSignatureRequest;
use OCA\Humaniq\Service\HrSignerList;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * Tests HrSignerList.
 */
class HrSignerListTest extends TestCase {

	/**
	 * The acting user signs alone when the administration names no signatory and the employee does not sign.
	 *
	 * @return void
	 */
	public function testTheActingUserSignsAloneWithoutASignatory(): void {
		$list = $this->list(administration: [], knownUsers: ['hr-anna' => ['Anna HR', 'anna@example.test']]);

		$signers = $list->signers(request: $this->request(employee: ['administrationId' => 'a1']), employeeSigns: false);

		$this->assertSame(
			[['userId' => 'hr-anna', 'displayName' => 'Anna HR', 'email' => 'anna@example.test', 'order' => 0]],
			$signers
		);
	}//end testTheActingUserSignsAloneWithoutASignatory()

	/**
	 * The administration's signatory signs first and the employee second.
	 *
	 * @return void
	 */
	public function testTheSignatoryThenTheEmployeeSign(): void {
		$list = $this->list(
			administration: ['signatoryUserId' => ' boss '],
			knownUsers: ['boss' => ['The Boss', 'boss@example.test'], 'emp1' => ['Emma', 'emma@example.test']]
		);

		$signers = $list->signers(request: $this->request(employee: ['administrationId' => 'a1', 'nextcloudUserId' => 'emp1']), employeeSigns: true);

		$this->assertSame(['boss', 'emp1'], array_column($signers, 'userId'));
		$this->assertSame([0, 1], array_column($signers, 'order'));
		$this->assertSame('Emma', $signers[1]['displayName']);
	}//end testTheSignatoryThenTheEmployeeSign()

	/**
	 * A signer the user manager does not know is named by the id, with no address.
	 *
	 * @return void
	 */
	public function testAnUnknownUserIsNamedByTheId(): void {
		$list = $this->list(administration: ['signatoryUserId' => 'ghost'], knownUsers: []);

		$signers = $list->signers(request: $this->request(employee: []), employeeSigns: false);

		$this->assertSame('ghost', $signers[0]['displayName']);
		$this->assertSame('', $signers[0]['email']);
	}//end testAnUnknownUserIsNamedByTheId()

	/**
	 * An employee who must sign and has no Nextcloud account gives no signers at all.
	 *
	 * @return void
	 */
	public function testNoSignersWhenTheEmployeeMustSignWithoutAnAccount(): void {
		$list = $this->list(administration: [], knownUsers: []);

		$this->assertNull($list->signers(request: $this->request(employee: ['nextcloudUserId' => '  ']), employeeSigns: true));
	}//end testNoSignersWhenTheEmployeeMustSignWithoutAnAccount()

	/**
	 * Build a request for the acting user `hr-anna`.
	 *
	 * @param array<string, mixed> $employee The employee.
	 *
	 * @return HrSignatureRequest
	 */
	private function request(array $employee): HrSignatureRequest {
		$request = new HrSignatureRequest();
		$request->actingUserId = 'hr-anna';
		$request->employee = $employee;
		$request->document = ['documentType' => 'arbeidsovereenkomst'];

		return $request;
	}//end request()

	/**
	 * Build the list over a register that answers one administration.
	 *
	 * @param array<string, mixed>                  $administration The administration row, empty for none.
	 * @param array<string, array{0: string, 1: string}> $knownUsers    Display name and email per user id.
	 *
	 * @return HrSignerList
	 */
	private function list(array $administration, array $knownUsers): HrSignerList {
		$register = $this->createMock(RecordStoreInterface::class);
		$register->method('findFiltered')->willReturn($administration === [] ? [] : [$administration]);

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid) use ($knownUsers): ?IUser {
				if (isset($knownUsers[$uid]) === false) {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getDisplayName')->willReturn($knownUsers[$uid][0]);
				$user->method('getEMailAddress')->willReturn($knownUsers[$uid][1]);

				return $user;
			}
		);

		return new HrSignerList(users: $users, register: $register);
	}//end list()
}//end class
