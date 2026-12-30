<?php

/**
 * PayeeNames unit tests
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
 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayeeNames;
use PHPUnit\Framework\TestCase;

/**
 * The names and labels a net-pay batch prints for its payees.
 */
class PayeeNamesTest extends TestCase {

	/**
	 * The subject.
	 *
	 * @var PayeeNames
	 */
	private PayeeNames $names;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->names = new PayeeNames();

	}//end setUp()

	/**
	 * A key resolves by id first, then slug, then employee number.
	 *
	 * @return void
	 */
	public function testResolveEmployeePrefersIdThenSlugThenNumber(): void {
		$byId     = ['k' => ['via' => 'id']];
		$bySlug   = ['k' => ['via' => 'slug'], 's' => ['via' => 'slug']];
		$byNumber = ['k' => ['via' => 'number'], 's' => ['via' => 'number'], 'n' => ['via' => 'number']];

		self::assertSame(['via' => 'id'], $this->names->resolveEmployee('k', $byId, $bySlug, $byNumber));
		self::assertSame(['via' => 'slug'], $this->names->resolveEmployee('s', $byId, $bySlug, $byNumber));
		self::assertSame(['via' => 'number'], $this->names->resolveEmployee('n', $byId, $bySlug, $byNumber));
		self::assertNull($this->names->resolveEmployee('x', $byId, $bySlug, $byNumber));

	}//end testResolveEmployeePrefersIdThenSlugThenNumber()

	/**
	 * An empty key resolves to nothing, even when an index has an empty key.
	 *
	 * @return void
	 */
	public function testResolveEmployeeEmptyKeyIsNull(): void {
		self::assertNull($this->names->resolveEmployee('', ['' => ['id' => 'a']], [], []));

	}//end testResolveEmployeeEmptyKeyIsNull()

	/**
	 * The account holder name wins over first and last name, trimmed.
	 *
	 * @return void
	 */
	public function testPayeeNamePrefersAccountHolderName(): void {
		$employee = ['tenaamstelling' => '  J. de Vries  ', 'firstName' => 'Jan', 'lastName' => 'Vries'];

		self::assertSame('J. de Vries', $this->names->payeeName($employee));

	}//end testPayeeNamePrefersAccountHolderName()

	/**
	 * Without an account holder name the first and last name are joined and trimmed.
	 *
	 * @return void
	 */
	public function testPayeeNameJoinsFirstAndLastName(): void {
		self::assertSame('Jan de Vries', $this->names->payeeName(['tenaamstelling' => '   ', 'firstName' => ' Jan ', 'lastName' => ' de Vries ']));
		self::assertSame('Jan', $this->names->payeeName(['firstName' => 'Jan']));
		self::assertSame('de Vries', $this->names->payeeName(['lastName' => 'de Vries']));
		self::assertSame('', $this->names->payeeName([]));

	}//end testPayeeNameJoinsFirstAndLastName()

	/**
	 * An employee label is the name, else the id, else the @self id, else 'onbekend'.
	 *
	 * @return void
	 */
	public function testEmployeeLabelFallsBackToIdThenUnknown(): void {
		self::assertSame('Jan', $this->names->employeeLabel(['firstName' => 'Jan', 'id' => 'e1']));
		self::assertSame('e1', $this->names->employeeLabel(['id' => 'e1', '@self' => ['id' => 'self-1']]));
		self::assertSame('self-1', $this->names->employeeLabel(['@self' => ['id' => 'self-1']]));
		self::assertSame('onbekend', $this->names->employeeLabel([]));

	}//end testEmployeeLabelFallsBackToIdThenUnknown()

	/**
	 * A label is the id itself, or 'onbekend' for an empty id.
	 *
	 * @return void
	 */
	public function testLabel(): void {
		self::assertSame('e7', $this->names->label('e7'));
		self::assertSame('onbekend', $this->names->label(''));

	}//end testLabel()
}//end class
