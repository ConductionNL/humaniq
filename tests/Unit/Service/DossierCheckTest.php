<?php

/**
 * DossierCheck: one employee's dossier being judged against a requirement.
 *
 * @category Tests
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

use DateTimeImmutable;
use Error;
use OCA\Humaniq\Service\DossierCheck;
use PHPUnit\Framework\TestCase;

/**
 * A fresh check has no rows, no start, no requirement and no evidence, and
 * keeps whatever the completeness rule fills in.
 *
 * @spec openspec/specs/dossier-completeness/spec.md#REQ-DCP-002
 */
class DossierCheckTest extends TestCase {

	/**
	 * A new check starts empty, with the employment start and evidence unknown.
	 *
	 * @return void
	 */
	public function testANewCheckStartsEmpty(): void {
		$check = new DossierCheck();

		$this->assertSame(expected: [], actual: $check->rows);
		$this->assertSame(expected: [], actual: $check->requirement);
		$this->assertNull(actual: $check->start);
		$this->assertNull(actual: $check->evidence);
	}//end testANewCheckStartsEmpty()

	/**
	 * The day judged on has no default: reading it before it is set is an error.
	 *
	 * @return void
	 */
	public function testTheDayMustBeSetBeforeItIsRead(): void {
		$check = new DossierCheck();

		$this->expectException(Error::class);
		$check->day;
	}//end testTheDayMustBeSetBeforeItIsRead()

	/**
	 * Everything the rule fills in comes back unchanged.
	 *
	 * @return void
	 */
	public function testKeepsWhatTheRuleFillsIn(): void {
		$check              = new DossierCheck();
		$check->day         = new DateTimeImmutable('2026-03-01');
		$check->start       = new DateTimeImmutable('2025-09-15');
		$check->rows        = ['hrContract' => [['id' => 'c-1']]];
		$check->requirement = ['key' => 'contract', 'schema' => 'hrContract'];
		$check->evidence    = ['schema' => 'hrContract', 'id' => 'c-1', 'issuedOn' => '2025-09-15', 'validUntil' => null];

		$this->assertSame(expected: '2026-03-01', actual: $check->day->format('Y-m-d'));
		$this->assertSame(expected: '2025-09-15', actual: $check->start->format('Y-m-d'));
		$this->assertSame(expected: [['id' => 'c-1']], actual: $check->rows['hrContract']);
		$this->assertSame(expected: 'contract', actual: $check->requirement['key']);
		$this->assertSame(expected: 'c-1', actual: $check->evidence['id']);
		$this->assertNull(actual: $check->evidence['validUntil']);
	}//end testKeepsWhatTheRuleFillsIn()

	/**
	 * Two checks do not share their rows or requirement.
	 *
	 * @return void
	 */
	public function testEachCheckKeepsItsOwnRows(): void {
		$first  = new DossierCheck();
		$second = new DossierCheck();

		$first->rows['hrContract'][] = ['id' => 'c-1'];

		$this->assertSame(expected: [], actual: $second->rows);
	}//end testEachCheckKeepsItsOwnRows()
}//end class
