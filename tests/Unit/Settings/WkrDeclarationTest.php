<?php

/**
 * A collective WKR allowance is recorded and rolled up per administration.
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
 * @spec openspec/specs/wkr-administration/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Service\WkrAggregate;
use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * A staff outing of 300 euro without an employee validates as a vrije-ruimte
 * declaration and lands in the administration's vrije-ruimte bucket.
 *
 * @spec openspec/specs/wkr-administration/spec.md
 */
class WkrDeclarationTest extends TestCase {

	/**
	 * The outing validates with employeeId null, keeps its category and
	 * amount, and counts towards ADM-001's 2026 vrije ruimte.
	 *
	 * @spec openspec/specs/wkr-administration/spec.md#REQ-WKR-001
	 *
	 * @return void
	 */
	public function testACollectiveAllowanceCountsAgainstTheVrijeRuimte(): void {
		$outing = ['administrationId' => 'ADM-001', 'year' => 2026, 'date' => '2026-06-12', 'description' => 'Staff outing', 'amount' => 300.00, 'wkrCategory' => 'vrije-ruimte', 'employeeId' => null];

		$this->assertSame([], RegisterSchemaValidator::errors('WkrDeclaration', $outing));
		$this->assertNotContains('employeeId', RegisterSchemaValidator::schema('WkrDeclaration')['required']);

		$buckets = (new WkrAggregate())->selectBucket($outing['administrationId'], $outing['year'])->addDeclared($outing['wkrCategory'], $outing['amount'])->toArray();
		$this->assertSame(300.0, $buckets['ADM-001'][2026]['vrijeRuimteDeclared']);
		$this->assertSame(0.0, $buckets['ADM-001'][2026]['eindheffingDeclared']);

	}//end testACollectiveAllowanceCountsAgainstTheVrijeRuimte()
}//end class
