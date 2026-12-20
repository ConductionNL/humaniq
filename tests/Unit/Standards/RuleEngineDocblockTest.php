<?php

/**
 * The RuleEngine class documentation names only classes that exist.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Standards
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
 * @spec openspec/specs/hrm-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Standards\RuleEngine;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The class documentation (file and class docblocks) describes the engine as reporting-only and names no
 * class that is missing from lib/.
 *
 * @spec openspec/specs/hrm-rule-engine/spec.md
 */
class RuleEngineDocblockTest extends TestCase {

	/**
	 * Every class-shaped name in the docblock (an OCA FQCN, or a word ending in
	 * Guard, Service, Provider or Checks) resolves to a file in lib/, and the
	 * docblock says nothing blocks a write.
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 *
	 * @return void
	 */
	public function testTheDocblockNamesNoMissingClassAndSaysItIsAdvisory(): void {
		$file = (string)(new ReflectionClass(RuleEngine::class))->getFileName();
		$source = (string)file_get_contents($file);
		preg_match_all('#/\*\*.*?\*/#s', substr($source, 0, (int)strpos($source, 'class RuleEngine')), $blocks);
		$doc = (string)preg_replace('/^\s*\*\s*@package.*$/m', '', implode("\n", $blocks[0]));
		$this->assertStringContainsString('Rule Engine', $doc);

		$this->assertStringContainsString('ADVISORY', $doc);
		$this->assertStringContainsString('Nothing blocks a write', $doc);

		preg_match_all('/\b([A-Z][A-Za-z0-9]+(?:Guard|Service|Provider|Checks|Command))\b/', $doc, $names);
		$lib = dirname(__DIR__, 3) . '/lib';
		foreach (array_unique($names[1]) as $name) {
			$this->assertNotSame([], glob($lib . '/{,*/,*/*/,*/*/*/}' . $name . '.php', GLOB_BRACE), $name . ' named in the RuleEngine docblock exists in lib/');
		}

		preg_match_all('/OCA\\\\Humaniq\\\\[A-Za-z0-9\\\\]+/', $doc, $fqcns);
		foreach (array_unique($fqcns[0]) as $fqcn) {
			$this->assertTrue(class_exists($fqcn) || interface_exists($fqcn), $fqcn . ' named in the RuleEngine docblock exists');
		}

	}//end testTheDocblockNamesNoMissingClassAndSaysItIsAdvisory()
}//end class
