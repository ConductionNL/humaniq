<?php

/**
 * Declaration test for the PayslipDetail "Generate PDF" action.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Manifest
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

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * The payslip page asks the generate endpoint for a loonstrook of the payslip it shows.
 */
class PayslipGenerateActionManifestTest extends TestCase {

	/**
	 * The confirmed "Generate PDF" action posts {payslipId, documentType: loonstrook} to the generate endpoint.
	 *
	 * @return void
	 */
	public function testThePayslipActionPostsTheLoonstrookRequestForThePageObject(): void {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		self::assertNotFalse($raw);
		$manifest = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

		$actions = [];
		foreach ($manifest['pages'] as $page) {
			if ($page['id'] === 'PayslipDetail') {
				$actions = array_values(array_filter($page['config']['headerActions'] ?? [], static fn (array $action): bool => ($action['id'] ?? '') === 'generate-loonstrook'));
			}
		}

		self::assertCount(1, $actions);
		$action = $actions[0];
		self::assertSame('api-call', $action['type']);
		self::assertTrue($action['confirm'], 'the user confirms before anything is generated');
		self::assertSame('POST', $action['method']);
		self::assertSame('/apps/humaniq/api/documents/generate', $action['url']);
		self::assertSame(['documentType' => 'loonstrook', 'payslipId' => '@objectId'], $action['params']);
	}//end testThePayslipActionPostsTheLoonstrookRequestForThePageObject()
}//end class
