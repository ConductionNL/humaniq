<?php

/**
 * Unit tests for XsdFile: a schema that cannot be read validates nothing.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll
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
 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use DOMDocument;
use OCA\Humaniq\Payroll\XsdFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A missing or empty schema file is invalid, a readable one decides.
 */
#[CoversClass(\OCA\Humaniq\Payroll\XsdFile::class)]
class XsdFileTest extends TestCase {

	/**
	 * A missing or empty XSD never validates; a readable one validates its document.
	 *
	 * @return void
	 */
	public function testOnlyAReadableSchemaValidates(): void {
		$doc = new DOMDocument();
		$doc->loadXML('<root/>');
		$xsd = new XsdFile();

		self::assertFalse($xsd->validates($doc, '/nonexistent/schema.xsd'));

		$empty = tempnam(sys_get_temp_dir(), 'xsd');
		$schema = tempnam(sys_get_temp_dir(), 'xsd');
		try {
			self::assertFalse($xsd->validates($doc, $empty));

			file_put_contents($schema, '<?xml version="1.0"?><xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"><xs:element name="root"/></xs:schema>');
			self::assertTrue($xsd->validates($doc, $schema));
		} finally {
			unlink($empty);
			unlink($schema);
		}
	}//end testOnlyAReadableSchemaValidates()

}//end class
