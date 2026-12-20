<?php

/**
 * Humaniq ships no PDF or ZIP machinery of its own.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Support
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
 * @spec openspec/specs/audit-trail-payroll/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Source scan of composer.json and lib/.
 */
class NoDocumentMachineryTest extends TestCase {

	/**
	 * Package-name fragments of PHP PDF and ZIP libraries.
	 */
	private const LIBRARIES = ['tcpdf', 'dompdf', 'mpdf', 'fpdf', 'fpdi', 'snappy', 'wkhtmltopdf', 'pdf', 'zip', 'zipstream'];

	/**
	 * Code that builds a PDF or a ZIP by hand.
	 */
	private const CODE = ['ZipArchive', 'ZipStream', 'PharData', 'gzencode(', 'TCPDF', 'Dompdf', 'Mpdf', 'FPDF', '%PDF-'];

	/**
	 * No PDF or ZIP library is required, in production or dev.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md
	 */
	public function testComposerRequiresNoPdfOrZipLibrary(): void {
		$composer = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
		$packages = array_keys(array_merge(($composer['require'] ?? []), ($composer['require-dev'] ?? [])));
		self::assertNotEmpty($packages);

		foreach ($packages as $package) {
			$name = strtolower((string) $package);
			foreach (self::LIBRARIES as $library) {
				self::assertStringNotContainsString($library, substr($name, (int) strpos($name, '/')), $package . ' looks like a PDF or ZIP library');
			}
		}
	}//end testComposerRequiresNoPdfOrZipLibrary()

	/**
	 * No code under lib/ builds a PDF or a ZIP itself, and documents are
	 * rendered through docudesk's DocumentService resolved by FQCN.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md
	 */
	public function testLibBuildsNoPdfOrZipAndRendersThroughDocudesk(): void {
		$lib = dirname(__DIR__, 3) . '/lib';
		$files = 0;
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$files++;
			$source = (string) file_get_contents($file->getPathname());
			foreach (self::CODE as $needle) {
				self::assertStringNotContainsString($needle, $source, substr($file->getPathname(), strlen($lib) + 1) . ' carries ' . $needle);
			}
		}

		self::assertGreaterThan(100, $files, 'the scan reached the lib/ tree');

		$documents = (string) file_get_contents($lib . '/Service/HrDocumentService.php');
		self::assertStringContainsString('OCA\\DocuDesk\\Service\\DocumentService', $documents);
	}//end testLibBuildsNoPdfOrZipAndRendersThroughDocudesk()

}//end class
