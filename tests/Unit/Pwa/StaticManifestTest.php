<?php

/**
 * Unit tests for img/manifest.json, the web manifest Nextcloud core links.
 *
 * Core's layout links `image_path(<app>, 'manifest.json')` ahead of every app
 * header; when the app ships img/manifest.json, theming's generic manifest is
 * not used. The file is static, so its URLs are relative to where it is
 * served (`<webroot>/<apps dir>/humaniq/img/manifest.json`).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/self-service-mobile/spec.md#requirement-mijn-hr-shall-be-installable-on-a-phones-home-screen-req-mob-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Pwa;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The shipped manifest installs Mijn HR from any apps directory and webroot.
 */
#[CoversNothing]
class StaticManifestTest extends TestCase {

	/**
	 * The decoded img/manifest.json.
	 *
	 * @return array<string, mixed> The manifest.
	 */
	private function manifest(): array {
		$raw = file_get_contents(dirname(__DIR__, 3).'/img/manifest.json');
		self::assertIsString($raw);
		$manifest = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		self::assertIsArray($manifest);

		return $manifest;
	}//end manifest()

	/**
	 * Resolve a relative URL path against the directory of a base path (RFC 3986 5.2, paths only).
	 *
	 * @param string $base     The path the manifest is served from.
	 * @param string $relative The relative reference.
	 *
	 * @return string The resolved path.
	 */
	private function resolve(string $base, string $relative): string {
		$segments = explode('/', substr($base, 0, (int) strrpos($base, '/')));
		foreach (explode('/', $relative) as $segment) {
			if ($segment === '..') {
				array_pop($segments);
				continue;
			}

			if ($segment !== '.') {
				$segments[] = $segment;
			}
		}

		return implode('/', $segments);
	}//end resolve()

	/**
	 * It names Mijn HR, is standalone, and its icons are shipped.
	 *
	 * @return void
	 */
	public function testItIsMijnHrWithShippedIcons(): void {
		$manifest = $this->manifest();

		self::assertSame('Mijn HR', $manifest['name']);
		self::assertSame('Mijn HR', $manifest['short_name']);
		self::assertSame('standalone', $manifest['display']);
		self::assertNotEmpty($manifest['icons']);
		foreach ($manifest['icons'] as $icon) {
			self::assertFileExists(dirname(__DIR__, 3).'/img/'.$icon['src']);
			self::assertMatchesRegularExpression('/^\d+x\d+$/', $icon['sizes']);
		}
	}//end testItIsMijnHrWithShippedIcons()

	/**
	 * Data: where Nextcloud serves the app's img/ directory.
	 *
	 * @return array<string, array{0: string, 1: string}> Manifest path and webroot.
	 */
	public static function servedFrom(): array {
		return [
			'apps at the root'           => ['/apps/humaniq/img/manifest.json', ''],
			'custom_apps at the root'    => ['/custom_apps/humaniq/img/manifest.json', ''],
			'apps-extra under /cloud'    => ['/cloud/apps-extra/humaniq/img/manifest.json', '/cloud'],
		];
	}//end servedFrom()

	/**
	 * Wherever it is served from, it opens /my inside an app-wide scope.
	 *
	 * @param string $manifestPath Where the manifest is served.
	 * @param string $webroot      The instance's webroot.
	 *
	 * @return void
	 */
	#[DataProvider('servedFrom')]
	public function testItOpensMijnInsideTheAppScope(string $manifestPath, string $webroot): void {
		$manifest = $this->manifest();

		$start = $this->resolve(base: $manifestPath, relative: $manifest['start_url']);
		$scope = $this->resolve(base: $manifestPath, relative: $manifest['scope']);

		self::assertSame($webroot.'/index.php/apps/humaniq/my', $start);
		self::assertSame($webroot.'/index.php/apps/humaniq/', $scope);
		self::assertStringStartsWith($scope, $start);
		// The id keeps the identity of the app as installed before the routes went English.
		self::assertSame($webroot.'/index.php/apps/humaniq/mijn', $this->resolve(base: $manifestPath, relative: $manifest['id']));
	}//end testItOpensMijnInsideTheAppScope()
}//end class
