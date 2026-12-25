<?php

/**
 * Interns and bbl contracts: no signing path of their own, no page of their own.
 *
 * Reads every signing call site in lib/ and the effective manifest. The one
 * class that calls docudesk's `createRequest()` is the signing gateway, which
 * names no Stagiair, BPV or POK, and the HR document signing path signs only
 * its listed document types. A `bbl` contract is listed by the one
 * EmploymentContracts index.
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
 * @spec openspec/specs/stagiair-bbl-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Service\HrDocumentSigningService;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClassConstant;

/**
 * Tests for the intern signing boundary and the bbl contract pages.
 */
class StagiairSigningAndContractPagesTest extends TestCase {

	/**
	 * Stagiair-bbl-admin "No signing request is ever created for a POK": the only PHP file in lib/ that calls
	 * `->createRequest(` is the signing gateway, it names no Stagiair, BPV or POK, and the HR-document path
	 * that feeds it signs only its listed document types.
	 *
	 * @spec openspec/specs/stagiair-bbl-admin/spec.md
	 *
	 * @return void
	 */
	public function testNoSigningRequestIsCreatedForAPok(): void {
		$lib     = dirname(__DIR__, 3) . '/lib';
		$callers = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib)) as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}
			$source = (string) file_get_contents($file->getPathname());
			if (preg_match('/->createRequest\s*\(/', $source) === 1) {
				$callers[] = substr($file->getPathname(), (strlen($lib) + 1));
				self::assertDoesNotMatchRegularExpression('/stagiair|\bbpv\b|\bpok\b/i', $source, $file->getFilename() . ' signs for an intern');
			}
		}
		sort($callers);
		self::assertSame(['Service/FilinqSigningGateway.php'], $callers, 'one gateway calls docudesk');

		$signable = (new ReflectionClassConstant(HrDocumentSigningService::class, 'SIGNABLE'))->getValue();
		self::assertSame(['arbeidsovereenkomst', 'werkgeversverklaring', 'getuigschrift'], array_keys($signable));
	}//end testNoSigningRequestIsCreatedForAPok()

	/**
	 * Stagiair-bbl-admin "A bbl contract appears on the existing contract pages": the one EmploymentContracts
	 * index filters on no contract type, and no page is bound to bbl contracts alone. That bbl is a type
	 * beside the others is StagiairBblDeclarationTest::testABblContractIsAnOrdinaryTypeWithNoSpecialBranch.
	 *
	 * @spec openspec/specs/stagiair-bbl-admin/spec.md
	 *
	 * @return void
	 */
	public function testABblContractAppearsOnTheExistingContractPages(): void {
		$raw   = file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		$pages = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['pages'];
		$index = array_column($pages, null, 'id')['EmploymentContracts']['config'];
		self::assertSame('EmploymentContract', $index['schema']);
		foreach (['filter', 'defaultFilters'] as $key) {
			self::assertArrayNotHasKey('type', ($index[$key] ?? []), 'the index lists every contract type');
		}

		foreach ($pages as $page) {
			$config = ($page['config'] ?? []);
			if (($config['schema'] ?? null) === 'EmploymentContract') {
				self::assertNotSame('bbl', ($config['filter']['type'] ?? null), $page['id'] . ' is a bbl-only page');
			}
		}
	}//end testABblContractAppearsOnTheExistingContractPages()
}//end class
