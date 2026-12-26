<?php

/**
 * Unit tests for CompScope.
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
use PHPUnit\Framework\TestCase;

/**
 * A collective cycle's scope selects employees by administration, placement and CAO.
 */
class CompScopeTest extends TestCase {

	/**
	 * An empty scope includes everyone.
	 *
	 * @return void
	 */
	public function testAnEmptyScopeIncludesEveryone(): void {
		$this->assertTrue((new CompScope())->includes(['id' => 'e1'], new CompProposalBuilder()));
	}//end testAnEmptyScopeIncludesEveryone()

	/**
	 * An administration key excludes employees of another administration.
	 *
	 * @return void
	 */
	public function testTheAdministrationKeyFilters(): void {
		$scope       = new CompScope();
		$scope->keys = ['administrationId' => 'a1'];
		$builder     = new CompProposalBuilder();

		$this->assertTrue($scope->includes(['id' => 'e1', 'administrationId' => ' a1 '], $builder));
		$this->assertFalse($scope->includes(['id' => 'e2', 'administrationId' => 'a2'], $builder));
	}//end testTheAdministrationKeyFilters()

	/**
	 * A placed list excludes employees that are not in it.
	 *
	 * @return void
	 */
	public function testThePlacedListFilters(): void {
		$scope         = new CompScope();
		$scope->placed = ['e1' => true];
		$builder       = new CompProposalBuilder();

		$this->assertTrue($scope->includes(['id' => 'e1'], $builder));
		$this->assertFalse($scope->includes(['id' => 'e2'], $builder));
	}//end testThePlacedListFilters()

	/**
	 * The CAO key matches the CAO of the contract covering the cycle date.
	 *
	 * @return void
	 */
	public function testTheCaoKeyMatchesTheCoveringContract(): void {
		$scope            = new CompScope();
		$scope->keys      = ['cao' => 'cao-a'];
		$scope->onDate    = '2026-06-01';
		$scope->contracts = [
			'e1' => [['startDate' => '2026-01-01', 'cao' => 'cao-a']],
			'e2' => [['startDate' => '2026-01-01', 'cao' => 'cao-b']],
			'e3' => [['startDate' => '2027-01-01', 'cao' => 'cao-a']],
		];
		$builder          = new CompProposalBuilder();

		$this->assertTrue($scope->includes(['id' => 'e1'], $builder));
		$this->assertFalse($scope->includes(['id' => 'e2'], $builder));
		$this->assertFalse($scope->includes(['id' => 'e3'], $builder));
		$this->assertFalse($scope->includes(['id' => 'e4'], $builder));
	}//end testTheCaoKeyMatchesTheCoveringContract()
}//end class
