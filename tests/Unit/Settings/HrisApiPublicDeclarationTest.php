<?php

/**
 * Declaration and documentation tests for the public HRIS API catalogue.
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
 * @spec openspec/specs/hris-api-public/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the IntegrationAccount catalog and the README that documents the public API.
 */
class HrisApiPublicDeclarationTest extends TestCase {

	/**
	 * The README text.
	 *
	 * @return string
	 */
	private function readme(): string {
		return (string) file_get_contents(dirname(__DIR__, 3) . '/README.md');
	}//end readme()

	/**
	 * The IntegrationAccount schema.
	 *
	 * @return array<string, mixed>
	 */
	private function account(): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-integrations.json');
		return json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['components']['schemas']['IntegrationAccount'];
	}//end account()

	/**
	 * A catalog record needs a name, purpose, account and granted schemas, and starts out actief.
	 *
	 * @return void
	 */
	public function testACatalogRecordValidatesAndDefaultsToActief(): void {
		$account = $this->account();

		self::assertSame(['name', 'purpose', 'nextcloudUserId', 'grantedSchemas'], $account['required']);
		self::assertSame('actief', $account['properties']['status']['default']);
		self::assertSame(['actief', 'ingetrokken'], $account['properties']['status']['enum']);
		self::assertSame('array', $account['properties']['grantedSchemas']['type']);
	}//end testACatalogRecordValidatesAndDefaultsToActief()

	/**
	 * The catalog is a record of intent only and says so; it has no access-enforcing property.
	 *
	 * @return void
	 */
	public function testTheCatalogDoesNotGateTheApi(): void {
		$account = $this->account();

		self::assertStringContainsString('does not grant or enforce access', $account['properties']['grantedSchemas']['description']);
		self::assertStringContainsString('NOT an authorization mechanism', $account['x-notes'] ?? json_encode($account));
		foreach (['apiKey', 'token', 'secret', 'scopes', 'rateLimit'] as $credentialField) {
			self::assertArrayNotHasKey($credentialField, $account['properties']);
		}

		// A withdrawn record changes nothing: the schema says the real access is the app password and RBAC.
		self::assertSame(['actief', 'ingetrokken'], $account['properties']['status']['enum']);
		self::assertStringContainsString('you still have to revoke the actual access', $account['properties']['status']['description']);
		self::assertStringContainsString('OpenRegister\'s own RBAC configuration and the Nextcloud app password', $account['description']);
		// And no humaniq code reads the catalog, so nothing in the request path consults its status.
		$lib = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/lib'));
		foreach ($lib as $file) {
			if ($file->isFile() === true && $file->getExtension() === 'php') {
				self::assertStringNotContainsString('IntegrationAccount', (string)file_get_contents($file->getPathname()), $file->getPathname());
			}
		}
	}//end testTheCatalogDoesNotGateTheApi()

	/**
	 * The seeded example stays inside the recommended subset, and the README asks
	 * any wider grant to state its reason in purpose.
	 *
	 * @return void
	 */
	public function testAWiderGrantIsDocumentedNotSilentlyAllowed(): void {
		$seed = null;
		$raw  = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-seed.json'), true, 512, JSON_THROW_ON_ERROR);
		$walk = function (array $node) use (&$walk, &$seed): void {
			if (($node['@self']['schema'] ?? null) === 'IntegrationAccount') {
				$seed = $node;
				return;
			}

			foreach ($node as $child) {
				if (is_array($child) === true) {
					$walk($child);
				}
			}
		};
		$walk($raw);
		self::assertNotNull($seed);

		$recommended = ['Vacancy', 'OrgUnit', 'Asset', 'AssetAssignment', 'Timesheet', 'Expense'];
		self::assertSame(['Vacancy', 'OrgUnit'], $seed['grantedSchemas']);
		self::assertSame([], array_values(array_diff($seed['grantedSchemas'], $recommended)));
		self::assertNotSame('', trim((string)$seed['purpose']));

		$readme = $this->readme();
		self::assertStringContainsString('`Vacancy`, `OrgUnit`, `Asset`, `AssetAssignment`, `Timesheet`, `Expense`', $readme);
		self::assertStringContainsString('documented reason recorded in `IntegrationAccount.purpose`', str_replace("\n", ' ', $readme));
	}//end testAWiderGrantIsDocumentedNotSilentlyAllowed()

	/**
	 * The README names Nextcloud app passwords as the credential and ships no humaniq key.
	 *
	 * @return void
	 */
	public function testTheDocumentationNamesTheRealCredentialMechanism(): void {
		$readme = $this->readme();

		self::assertStringContainsString('standard Nextcloud app password', $readme);
		self::assertStringContainsString('Settings › Personal › Security', $readme);
		self::assertStringContainsString('ships **no** custom API-key', $readme);
	}//end testTheDocumentationNamesTheRealCredentialMechanism()

	/**
	 * The README documents the endpoint and says the feature adds no humaniq route or controller.
	 *
	 * @return void
	 */
	public function testTheDocumentedEndpointIsOpenRegistersAndAddsNoHumaniqRoute(): void {
		$readme = $this->readme();

		self::assertStringContainsString('`/api/objects/humaniq/{schema}`', $readme);
		self::assertStringContainsString('adds zero', $readme);
		self::assertStringContainsString('humaniq routes, controllers, or services', $readme);

		$routes = (string) file_get_contents(dirname(__DIR__, 3) . '/appinfo/routes.php');
		self::assertStringNotContainsString('/api/objects/humaniq', $routes);
	}//end testTheDocumentedEndpointIsOpenRegistersAndAddsNoHumaniqRoute()

	/**
	 * The recommended-subset guidance cites humaniq-mcp-adoption rather than restating the analysis.
	 *
	 * @return void
	 */
	public function testTheDocumentationCitesTheExistingClassification(): void {
		$readme = $this->readme();

		self::assertStringContainsString('`humaniq-mcp-adoption`', $readme);
		self::assertStringContainsString('reference from `humaniq-mcp-adoption`', $readme);
		self::assertStringContainsString('`Vacancy`, `OrgUnit`, `Asset`, `AssetAssignment`, `Timesheet`, `Expense`', $readme);
		self::assertStringContainsString('requires an explicit,', $readme);
	}//end testTheDocumentationCitesTheExistingClassification()

	/**
	 * The catalog is reachable from the Integraties menu slot under configuration.
	 *
	 * @return void
	 */
	public function testIntegrationAccountsIsReachableFromTheIntegratiesSlot(): void {
		$raw  = (string) file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		$menu = json_decode($raw, true, 512, JSON_THROW_ON_ERROR)['menu'];

		$found = null;
		$walk  = function (array $items) use (&$walk, &$found): void {
			foreach ($items as $item) {
				if ($item['id'] === 'Integraties') {
					$found = $item;
				}
				$walk($item['children'] ?? []);
			}
		};
		$walk($menu);

		self::assertNotNull($found);
		self::assertSame('IntegrationAccounts', $found['route']);
	}//end testIntegrationAccountsIsReachableFromTheIntegratiesSlot()
}//end class
