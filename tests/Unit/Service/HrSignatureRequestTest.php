<?php

/**
 * Unit tests for HrSignatureRequest: the document, the acting user and the employee of one signature request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/hr-document-signing/spec.md#REQ-HDS-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HrSignatureRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * HrSignatureRequest starts empty and keeps what it is given.
 *
 * @spec openspec/specs/hr-document-signing/spec.md#REQ-HDS-002
 */
#[CoversClass(HrSignatureRequest::class)]
final class HrSignatureRequestTest extends TestCase {

	/**
	 * A new request has no document, no acting user and no employee.
	 *
	 * @return void
	 */
	public function testANewOneIsEmpty(): void {
		$run = new HrSignatureRequest();

		$this->assertSame(expected: [], actual: $run->document);
		$this->assertSame(expected: '', actual: $run->actingUserId);
		$this->assertSame(expected: [], actual: $run->employee);
	}//end testANewOneIsEmpty()

	/**
	 * The document, acting user and employee are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesWhatItIsGiven(): void {
		$run = new HrSignatureRequest();

		$run->document     = ['id' => 'doc-1', 'title' => 'Employment contract'];
		$run->actingUserId = 'hr-admin';
		$run->employee     = ['id' => 'emp-5', 'email' => 'e5@example.com'];

		$this->assertSame(expected: ['id' => 'doc-1', 'title' => 'Employment contract'], actual: $run->document);
		$this->assertSame(expected: 'hr-admin', actual: $run->actingUserId);
		$this->assertSame(expected: ['id' => 'emp-5', 'email' => 'e5@example.com'], actual: $run->employee);
	}//end testItCarriesWhatItIsGiven()
}//end class
