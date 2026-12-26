<?php

/**
 * CompScope unit tests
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

use OCA\Humaniq\Service\CompProposalBuilder;
use OCA\Humaniq\Service\CompScope;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Which employees a compensation cycle's scope takes in.
 */
class CompScopeTest extends TestCase {

	/**
	 * A builder whose covering contract is the one given, for any contracts and date.
	 *
	 * @param array<string, mixed>|null $covering The covering contract to answer.
	 *
	 * @return CompProposalBuilder&MockObject
	 */
	private function builder(?array $covering): CompProposalBuilder {
		$builder = $this->createMock(originalClassName: CompProposalBuilder::class);
		$builder->method('covering')->willReturn($covering);

		return $builder;
	}//end builder()

	/**
	 * An empty scope takes in every employee without asking for a contract.
	 *
	 * @return void
	 */
	public function testAnEmptyScopeTakesInEveryone(): void {
		$builder = $this->createMock(originalClassName: CompProposalBuilder::class);
		$builder->expects($this->never())->method('covering');

		self::assertTrue(condition: (new CompScope())->includes(employee: ['id' => 'e-1'], builder: $builder));
	}//end testAnEmptyScopeTakesInEveryone()

	/**
	 * A scope on an administration takes in only that administration's employees.
	 *
	 * @return void
	 */
	public function testTheAdministrationMustMatch(): void {
		$scope       = new CompScope();
		$scope->keys = ['administrationId' => 'adm-1'];

		self::assertTrue(condition: $scope->includes(employee: ['id' => 'e-1', 'administrationId' => ' adm-1 '], builder: $this->builder(covering: null)));
		self::assertFalse(condition: $scope->includes(employee: ['id' => 'e-2', 'administrationId' => 'adm-2'], builder: $this->builder(covering: null)));
		self::assertFalse(condition: $scope->includes(employee: ['id' => 'e-3'], builder: $this->builder(covering: null)));
	}//end testTheAdministrationMustMatch()

	/**
	 * A scope with placed employees takes in only those.
	 *
	 * @return void
	 */
	public function testOnlyPlacedEmployeesWhenAPlacementIsGiven(): void {
		$scope         = new CompScope();
		$scope->placed = ['e-1' => true];

		self::assertTrue(condition: $scope->includes(employee: ['id' => 'e-1'], builder: $this->builder(covering: null)));
		self::assertFalse(condition: $scope->includes(employee: ['id' => 'e-2'], builder: $this->builder(covering: null)));
	}//end testOnlyPlacedEmployeesWhenAPlacementIsGiven()

	/**
	 * A scope on a CAO takes in an employee whose covering contract on the date names it.
	 *
	 * @return void
	 */
	public function testTheCoveringContractMustNameTheCao(): void {
		$scope            = new CompScope();
		$scope->keys      = ['cao' => 'cao-metaal'];
		$scope->onDate    = '2026-12-01';
		$scope->contracts = ['e-1' => [['cao' => 'cao-metaal']]];

		$builder = $this->createMock(originalClassName: CompProposalBuilder::class);
		$builder->expects($this->once())->method('covering')
			->with([['cao' => 'cao-metaal']], '2026-12-01')
			->willReturn(['cao' => ' cao-metaal ']);

		self::assertTrue(condition: $scope->includes(employee: ['id' => 'e-1'], builder: $builder));
		self::assertFalse(condition: $scope->includes(employee: ['id' => 'e-1'], builder: $this->builder(covering: ['cao' => 'cao-bouw'])));
		self::assertFalse(condition: $scope->includes(employee: ['id' => 'e-1'], builder: $this->builder(covering: null)));
	}//end testTheCoveringContractMustNameTheCao()

}//end class
