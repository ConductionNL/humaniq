<?php

/**
 * Unit tests for ChangeApprovalRules.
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

use OCA\Humaniq\Service\ChangeApprovalRules;
use OCA\Humaniq\Service\RecordStoreInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The change approval rules in force for an administration.
 */
#[CoversClass(\OCA\Humaniq\Service\ChangeApprovalRules::class)]
final class ChangeApprovalRulesTest extends TestCase {

	/**
	 * A rule without a kind is ignored; an administration's own rule wins over
	 * the general one, and another administration's rule does not apply.
	 *
	 * @return void
	 */
	public function testTheRulesInForceForAnAdministration(): void {
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->expects(self::once())->method('loadAll')->with('ChangeApprovalRule')->willReturn(
			[
				['changeKind' => ' ', 'fields' => ['iban'], 'approverRole' => 'hr'],
				['changeKind' => 'bank', 'fields' => ['iban'], 'approverRole' => 'hr'],
				['changeKind' => 'bank', 'fields' => ['iban'], 'approverRole' => 'none', 'administrationId' => 'ADM-001'],
				['changeKind' => 'address', 'fields' => 'street', 'administrationId' => 'ADM-002'],
			]
		);
		$rules = new ChangeApprovalRules($gateway);

		$inForce = $rules->forAdministration('ADM-001');

		self::assertSame(['bank' => ['fields' => ['iban'], 'approverRole' => 'none']], $inForce);
		self::assertNull($rules->guardingKind('iban', $inForce));
		self::assertSame('bank', $rules->guardingKind('iban', ['bank' => ['fields' => ['iban'], 'approverRole' => 'hr']]));
	}//end testTheRulesInForceForAnAdministration()
}//end class
