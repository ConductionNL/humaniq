<?php

/**
 * Unit tests for the vocabulary of the declared MCP blocks: only the keys the
 * OpenRegister MCP dialect knows, and only the read-only verbs.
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
 * @spec openspec/specs/humaniq-mcp-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the keys of the declared x-openregister-mcp blocks.
 */
final class McpSurfaceKeysTest extends TestCase {

	/**
	 * No block or tool carries a key the dialect does not know, so the import raises no mcp-unknown-key.
	 *
	 * @return void
	 */
	public function testNoMcpBlockCarriesAnUnknownKey(): void {
		$unknown = [];
		$blocks  = 0;
		foreach ((glob(dirname(__DIR__, 3) . '/lib/Settings/register.d/*.json') ?: []) as $file) {
			$doc = json_decode((string)file_get_contents($file), true);
			foreach ((($doc['components']['schemas'] ?? []) ?: []) as $name => $schema) {
				$block = ($schema['configuration']['x-openregister-mcp'] ?? null);
				if (is_array($block) === false) {
					continue;
				}

				$blocks++;
				foreach (array_diff(array_keys($block), ['enabled', 'tools']) as $key) {
					$unknown[] = $name . ': ' . $key;
				}

				foreach (($block['tools'] ?? []) as $verb => $tool) {
					foreach (array_diff(array_keys($tool), ['description', 'destructiveHint', 'filters', 'idempotentHint', 'readOnlyHint', 'scope']) as $key) {
						$unknown[] = $name . '.' . $verb . ': ' . $key;
					}
				}
			}
		}

		$this->assertGreaterThan(0, $blocks, 'the surface declares MCP blocks');
		$this->assertSame([], $unknown);
	}//end testNoMcpBlockCarriesAnUnknownKey()

}//end class
