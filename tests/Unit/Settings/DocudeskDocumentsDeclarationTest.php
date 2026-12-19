<?php

/**
 * Declaration and source-scan tests for the docudesk documents surface.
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
 * @spec openspec/specs/humaniq-docudesk-documents/spec.md#REQ-DOCS-001
 * @spec openspec/specs/humaniq-docudesk-documents/spec.md#REQ-DOCS-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the generated-document schema and the same-instance rule.
 */
class DocudeskDocumentsDeclarationTest extends TestCase {

	/**
	 * The HrGeneratedDocument schema.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-documents.json');
		return json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['components']['schemas']['HrGeneratedDocument'];
	}//end schema()

	/**
	 * The schema requires a document type, an employee and a status, and arbeidsovereenkomst/pending are valid.
	 *
	 * @return void
	 */
	public function testTheFragmentDeclaresTheDocumentWithItsRequiredFields(): void {
		$schema = $this->schema();

		self::assertSame(['documentType', 'employeeId', 'status'], $schema['required']);
		self::assertContains('arbeidsovereenkomst', $schema['properties']['documentType']['enum']);
		self::assertContains('pending', $schema['properties']['status']['enum']);
	}//end testTheFragmentDeclaresTheDocumentWithItsRequiredFields()

	/**
	 * A loonstrook is a valid document type and carries a payslip reference.
	 *
	 * @return void
	 */
	public function testLoonstrookDocumentsValidate(): void {
		$schema = $this->schema();

		self::assertContains('loonstrook', $schema['properties']['documentType']['enum']);
		self::assertArrayHasKey('payslipId', $schema['properties']);
		self::assertContains('generated', $schema['properties']['status']['enum']);
	}//end testLoonstrookDocumentsValidate()

	/**
	 * The document type enum stays closed: it lists types and rejects anything else.
	 *
	 * @return void
	 */
	public function testAnUnknownDocumentTypeIsRejectedByTheClosedEnum(): void {
		$enum = $this->schema()['properties']['documentType']['enum'];

		self::assertNotContains('kerstkaart', $enum);
		self::assertSame(count($enum), count(array_unique($enum)));
	}//end testAnUnknownDocumentTypeIsRejectedByTheClosedEnum()

	/**
	 * The generation services reach docudesk only through the container, never over HTTP.
	 *
	 * @return void
	 */
	public function testNoServiceTalksToDocudeskOverHttp(): void {
		$root      = dirname(__DIR__, 3) . '/lib/';
		$forbidden = ['IClientService', 'IClient;', 'curl_init', 'GuzzleHttp', 'file_get_contents(\'http'];
		$files     = ['Service/HrDocumentService.php', 'Service/DocudeskTemplates.php', 'Service/HrDocumentSubject.php', 'Service/HrDocumentSigningService.php'];

		foreach ($files as $file) {
			self::assertFileExists($root . $file);
			$source = (string) file_get_contents($root . $file);
			self::assertStringContainsString('docudesk', strtolower($source), $file . ' no longer mentions docudesk, so the scan proves nothing');
			foreach ($forbidden as $needle) {
				self::assertStringNotContainsString($needle, $source, $file . ' uses ' . $needle);
			}
		}
	}//end testNoServiceTalksToDocudeskOverHttp()
}//end class
