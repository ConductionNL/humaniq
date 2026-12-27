<?php

/**
 * EmployeeFieldFill unit tests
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
 *
 * @spec openspec/specs/hire-to-employee/spec.md#REQ-HTE-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\EmployeeFieldFill;
use PHPUnit\Framework\TestCase;

/**
 * Values read from a document become employee fields, without overwriting what HR filled.
 */
class EmployeeFieldFillTest extends TestCase {

	/**
	 * The subject.
	 *
	 * @var EmployeeFieldFill
	 */
	private EmployeeFieldFill $fill;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->fill = new EmployeeFieldFill();
	}//end setUp()

	/**
	 * Each read field lands on its target, trimmed.
	 *
	 * @return void
	 */
	public function testReadFieldsMapToTheirTargetsTrimmed(): void {
		$targets = ['voornaam' => 'firstName', 'achternaam' => 'lastName'];
		$fields  = ['voornaam' => ['value' => '  Anna '], 'achternaam' => ['value' => 'de Vries']];

		self::assertSame(['firstName' => 'Anna', 'lastName' => 'de Vries'], $this->fill->candidates($targets, $fields));
	}//end testReadFieldsMapToTheirTargetsTrimmed()

	/**
	 * A field that was not read, or read empty, is left out.
	 *
	 * @return void
	 */
	public function testMissingAndEmptyValuesAreLeftOut(): void {
		$targets = ['voornaam' => 'firstName', 'achternaam' => 'lastName', 'iban' => 'iban', 'plaats' => 'city'];
		$fields  = ['voornaam' => ['value' => '   '], 'achternaam' => [], 'plaats' => ['value' => 'Utrecht']];

		self::assertSame(['city' => 'Utrecht'], $this->fill->candidates($targets, $fields));
	}//end testMissingAndEmptyValuesAreLeftOut()

	/**
	 * A BSN is taken only when it passes the elfproef.
	 *
	 * @return void
	 */
	public function testABsnMustPassTheElfproef(): void {
		$targets = ['bsnNummer' => 'bsn'];

		self::assertSame(['bsn' => '111222333'], $this->fill->candidates($targets, ['bsnNummer' => ['value' => '111222333']]));
		self::assertSame([], $this->fill->candidates($targets, ['bsnNummer' => ['value' => '123456789']]));
		self::assertSame([], $this->fill->candidates($targets, ['bsnNummer' => ['value' => '11122233']]));
	}//end testABsnMustPassTheElfproef()

	/**
	 * Only the bsn target is checked: a nine-digit value elsewhere is not.
	 *
	 * @return void
	 */
	public function testTheElfproefAppliesToTheBsnFieldOnly(): void {
		$candidates = $this->fill->candidates(['personeelsnummer' => 'employeeNumber'], ['personeelsnummer' => ['value' => '123456789']]);

		self::assertSame(['employeeNumber' => '123456789'], $candidates);
	}//end testTheElfproefAppliesToTheBsnFieldOnly()

	/**
	 * Empty employee fields take the candidates; filled ones keep their value and are reported.
	 *
	 * @return void
	 */
	public function testSplitWritesOnlyEmptyFieldsAndReportsTheRest(): void {
		$employee   = ['firstName' => 'Anneke', 'lastName' => '', 'city' => '  '];
		$candidates = ['firstName' => 'Anna', 'lastName' => 'de Vries', 'city' => 'Utrecht', 'bsn' => '111222333'];

		$split = $this->fill->split($employee, $candidates);

		self::assertSame(['lastName' => 'de Vries', 'city' => 'Utrecht', 'bsn' => '111222333'], $split['writes']);
		self::assertSame(['firstName'], $split['notApplied']);
	}//end testSplitWritesOnlyEmptyFieldsAndReportsTheRest()

	/**
	 * No candidates means nothing to write and nothing held back.
	 *
	 * @return void
	 */
	public function testSplitWithoutCandidatesIsEmpty(): void {
		self::assertSame(['writes' => [], 'notApplied' => []], $this->fill->split(['firstName' => 'Anna'], []));
	}//end testSplitWithoutCandidatesIsEmpty()
}//end class
