<?php

/**
 * Unit test guarding appinfo/info.xml well-formedness.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A malformed info.xml (e.g. a literal `--` inside an XML comment, which is
 * illegal per the XML spec) makes the app UNINSTALLABLE while every other
 * quality gate stays green, because none of them parse this file. This test
 * closes that gap: it must go red the moment info.xml stops being valid XML.
 *
 * ⚠️ It parses with `simplexml_load_string(file_get_contents(...))`, NOT
 * `simplexml_load_file()`, and the difference is the whole reason this note
 * exists. It used to use the latter, on the stated grounds that it was "the
 * same call Nextcloud's app:enable uses". It is not: `OC\App\InfoParser`
 * (lib/private/App/InfoParser.php) reads the file and calls
 * `simplexml_load_string()`.
 *
 * That mattered the moment CI existed. `tests/bootstrap.php` requires the
 * server's `lib/base.php` whenever a full checkout is present — which is
 * always true under the shared quality workflow, where the app is mounted at
 * `server/apps/humaniq` — and base.php hardens libxml with
 * `libxml_set_external_entity_loader(static fn () => null)`. Under that loader
 * `simplexml_load_file()` resolves even the PRIMARY document through the
 * resolver and so returns false with "Failed to load external entity because
 * the resolver function returned null (line 0)", for a perfectly valid file.
 * `simplexml_load_string()` takes the bytes directly and is unaffected.
 *
 * So the test passed on every developer machine (no server checkout, no
 * hardening) and failed on all six PHPUnit legs of humaniq's first-ever CI run,
 * reporting "this makes the app uninstallable" — nine seconds after
 * `occ app:enable humaniq` had printed "humaniq 0.2.0 enabled" in the same job.
 * A false RED that named the opposite of the truth.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Tests for appinfo/info.xml validity.
 */
class AppInfoTest extends TestCase {

	/**
	 * info.xml must be well-formed XML, or Nextcloud cannot enable the app.
	 *
	 * @return void
	 */
	public function testInfoXmlIsWellFormedXml(): void {
		$path = __DIR__ . '/../../appinfo/info.xml';

		$this->assertFileExists($path, 'appinfo/info.xml must exist.');

		// Suppress libxml warnings so a parse failure surfaces as a clean
		// assertion failure instead of PHPUnit converting the warning into
		// an error with a noisy stack trace.
		$useInternalErrors = libxml_use_internal_errors(true);
		// Mirrors OC\App\InfoParser::parse() exactly — see the class docblock
		// for why load_file() cannot be used here.
		$result = simplexml_load_string(file_get_contents($path));
		$errors = libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors($useInternalErrors);

		$errorMessages = array_map(
			static function ($error) {
				return trim($error->message) . ' (line ' . $error->line . ')';
			},
			$errors
		);

		$this->assertNotFalse(
			$result,
			'appinfo/info.xml failed to parse via simplexml_load_string() - the same call '
			. 'OC\\App\\InfoParser uses on app:enable, so this makes the app uninstallable. '
			. "Parser errors:\n"
			. implode("\n", $errorMessages)
		);
	}


	/**
	 * The manifest depends on OpenRegister, so info.xml's dependencies block says so.
	 *
	 * App-info.xsd has no cross-app dependency element, so the block documents it
	 * in a comment; this pins that the comment is inside <dependencies>.
	 *
	 * @spec openspec/specs/beta-alignment/spec.md
	 *
	 * @return void
	 */
	public function testTheOpenRegisterDependencyIsDocumentedInInfoXml(): void {
		$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../src/manifest.json'), true);
		$this->assertContains('openregister', $manifest['dependencies']);

		$xml = (string)file_get_contents(__DIR__ . '/../../appinfo/info.xml');
		$this->assertSame(1, preg_match('#<dependencies>(.*?)</dependencies>#s', $xml, $block));
		$this->assertMatchesRegularExpression('#<!--[^>]*OpenRegister#', $block[1]);
	}//end testTheOpenRegisterDependencyIsDocumentedInInfoXml()


	/**
	 * Hrm-rule-engine "A fresh install has its register": enabling the app for the first time runs the
	 * <install> repair steps, and InitializeRegister (the register import) is one of them. What the step
	 * then does is InitializeRegisterTest::testAnImportReportsItsVersion.
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md
	 *
	 * @return void
	 */
	public function testAFreshInstallImportsTheRegister(): void {
		$info = simplexml_load_string((string)file_get_contents(__DIR__ . '/../../appinfo/info.xml'));
		$this->assertNotFalse($info);

		$steps = array_map('strval', $info->xpath('/info/repair-steps/install/step'));
		$this->assertContains('OCA\\Humaniq\\Repair\\InitializeRegister', $steps);
		$this->assertTrue(
			is_subclass_of('OCA\\Humaniq\\Repair\\InitializeRegister', 'OCP\\Migration\\IRepairStep'),
			'the install step is a repair step Nextcloud can run'
		);
	}//end testAFreshInstallImportsTheRegister()


	/**
	 * Beta-alignment "Unimplemented compliance marks are not claimed": neither description in info.xml
	 * (en, nl) names Peppol, SEPA, BBV or DigiD, vocabulary that belongs to other Conduction apps.
	 *
	 * @spec openspec/specs/beta-alignment/spec.md
	 *
	 * @return void
	 */
	public function testTheDescriptionClaimsNoOtherAppsComplianceMarks(): void {
		$xml = (string)file_get_contents(__DIR__ . '/../../appinfo/info.xml');
		$this->assertSame(2, preg_match_all('#<description lang="[a-z]+">(.*?)</description>#s', $xml, $descriptions));

		foreach ($descriptions[1] as $description) {
			$this->assertStringContainsString('OpenRegister', $description);
			foreach (['Peppol', 'SEPA', 'BBV', 'DigiD'] as $mark) {
				$this->assertDoesNotMatchRegularExpression('/\\b' . $mark . '\\b/i', $description, 'info.xml claims ' . $mark);
			}
		}
	}//end testTheDescriptionClaimsNoOtherAppsComplianceMarks()

	/**
	 * Beta-alignment "Version is consistent across surfaces": info.xml carries a single pre-1.0 version
	 * that is labelled beta, the label the product page repeats.
	 *
	 * @spec openspec/specs/beta-alignment/spec.md
	 *
	 * @return void
	 */
	public function testTheInfoXmlVersionIsAPreOneBeta(): void {
		$xml = (string)file_get_contents(__DIR__ . '/../../appinfo/info.xml');
		$this->assertSame(1, preg_match_all('#<version>([^<]+)</version>#', $xml, $versions));
		$this->assertMatchesRegularExpression('/^0\.\d+\.\d+-beta\.\d+$/', $versions[1][0]);
	}//end testTheInfoXmlVersionIsAPreOneBeta()

	/**
	 * Beta-alignment "Named legal frameworks are implemented": each framework info.xml names that the
	 * rule corpus can show (GDPR, wage-tax law) is referenced by a rule in
	 * lib/Standards/rules/ or a CheckProvider in lib/Standards/Checks/.
	 *
	 * @spec openspec/specs/beta-alignment/spec.md
	 *
	 * @return void
	 */
	public function testTheFrameworksInfoXmlNamesAreReferencedByRulesOrChecks(): void {
		$root = __DIR__ . '/../../';
		$xml  = (string)file_get_contents($root . 'appinfo/info.xml');
		$this->assertSame(2, preg_match_all('#<description lang="[a-z]+">(.*?)</description>#s', $xml, $descriptions));

		$corpus = '';
		foreach ((array)glob($root . 'lib/Standards/rules/*.json') as $file) {
			$corpus .= (string)file_get_contents($file);
		}

		foreach ((array)glob($root . 'lib/Standards/Checks/*.php') as $file) {
			$corpus .= (string)file_get_contents($file);
		}

		$frameworks = [
			'GDPR'     => '/GDPR/i',
			'wage-tax' => '/Wet LB|loonheffing/i',
		];
		$named      = [
			'GDPR'     => '/GDPR/',
			'wage-tax' => '/wage-tax/',
		];
		$en         = $descriptions[1][0];
		foreach ($frameworks as $name => $pattern) {
			$this->assertSame(1, preg_match($named[$name], $en), 'the description no longer names ' . $name);
			$this->assertSame(1, preg_match($pattern, $corpus), $name . ' is named in info.xml but no rule or check references it');
		}
	}//end testTheFrameworksInfoXmlNamesAreReferencedByRulesOrChecks()

}
