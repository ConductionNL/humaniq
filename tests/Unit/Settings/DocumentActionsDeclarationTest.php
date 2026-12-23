<?php

/**
 * Declaration tests for the document generation actions on the detail pages.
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
 * @spec openspec/specs/humaniq-docudesk-documents/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the shipped Generate actions of the document pages.
 */
class DocumentActionsDeclarationTest extends TestCase {

	/**
	 * The header actions of one shipped page.
	 *
	 * @param string $pageId The page id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function headerActions(string $pageId): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		self::assertNotFalse($raw);
		$manifest = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		foreach ($manifest['pages'] as $page) {
			if ($page['id'] === $pageId) {
				return $page['config']['headerActions'];
			}
		}

		self::fail('Page ' . $pageId . ' is not in the shipped manifest');
	}//end headerActions()

	/**
	 * The payslip page confirms, then posts the payslip id and the loonstrook type.
	 *
	 * @return void
	 */
	public function testThePayslipActionPostsThePayslipIdAndTheLoonstrookType(): void {
		$actions = array_values(array_filter($this->headerActions('PayslipDetail'), static fn (array $action): bool => $action['id'] === 'generate-loonstrook'));

		self::assertCount(1, $actions);
		self::assertSame('POST', $actions[0]['method']);
		self::assertSame('/apps/humaniq/api/documents/generate', $actions[0]['url']);
		self::assertTrue($actions[0]['confirm']);
		$params = $actions[0]['params'];
		ksort($params);
		self::assertSame(['documentType' => 'loonstrook', 'payslipId' => '@objectId'], $params);
	}//end testThePayslipActionPostsThePayslipIdAndTheLoonstrookType()
}//end class
