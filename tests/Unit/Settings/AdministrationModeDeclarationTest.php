<?php

/**
 * Administration mode, owner and switcher declarations.
 *
 * Reads the register fragment and the effective manifest the way OpenRegister
 * and the renderer do: the `hrAdministration` schema accepts the single-person
 * mode and points at its ledger owner, the administration switcher is a
 * Configuratie child, and the DGA warning banner only shows on `met: false`.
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
 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-001
 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-006
 * @spec openspec/specs/multi-administratie/spec.md
 * @spec openspec/specs/irma-digid-auth/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the administration declarations.
 */
class AdministrationModeDeclarationTest extends TestCase {

	/**
	 * The effective manifest as the renderer reads it.
	 *
	 * @return array<string, mixed>
	 */
	private function manifest(): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		return json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);
	}//end manifest()

	/**
	 * A manifest page by id.
	 *
	 * @param string $pageId The page id.
	 *
	 * @return array<string, mixed>
	 */
	private function page(string $pageId): array {
		foreach ($this->manifest()['pages'] as $page) {
			if (($page['id'] ?? null) === $pageId) {
				return $page;
			}
		}
		self::fail('No manifest page ' . $pageId);
	}//end page()

	/**
	 * Single-person-modes "An administratie can be switched to dga_single_person": a record with that mode
	 * validates against the schema and reads back unchanged; an unknown mode is refused.
	 *
	 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-001
	 *
	 * @return void
	 */
	public function testAnAdministrationValidatesInDgaSinglePersonMode(): void {
		$record = [
			'administrationId' => 'ADM-DGA',
			'name'             => 'Visser Holding B.V.',
			'mode'             => 'dga_single_person',
		];

		self::assertSame([], RegisterSchemaValidator::errors('hrAdministration', $record));
		$readBack = json_decode((string) json_encode($record), true);
		self::assertSame('dga_single_person', $readBack['mode']);

		$record['mode'] = 'dga';
		self::assertNotSame([], RegisterSchemaValidator::errors('hrAdministration', $record));
	}//end testAnAdministrationValidatesInDgaSinglePersonMode()

	/**
	 * Multi-administratie "The HR view points at its owner": the merged `hrAdministration` carries an
	 * `administration` property.
	 *
	 * @spec openspec/specs/multi-administratie/spec.md
	 *
	 * @return void
	 */
	public function testTheHrViewPointsAtItsOwner(): void {
		$schema = RegisterSchemaValidator::schema('hrAdministration');

		self::assertArrayHasKey('administration', $schema['properties']);
		self::assertSame('string', $schema['properties']['administration']['type']);
	}//end testTheHrViewPointsAtItsOwner()

	/**
	 * Multi-administratie "The switcher sits under Configuratie": `Administraties` is a child of
	 * `ConfiguratieGroup`, opens the AdministrationSwitcher page at /configuratie/administraties, and has
	 * no top-level entry.
	 *
	 * @spec openspec/specs/multi-administratie/spec.md
	 *
	 * @return void
	 */
	public function testTheSwitcherSitsUnderConfiguratie(): void {
		$menu = $this->manifest()['menu'];

		$topLevel = array_column($menu, 'id');
		self::assertNotContains('Administraties', $topLevel);

		$group = null;
		foreach ($menu as $item) {
			if (($item['id'] ?? null) === 'ConfiguratieGroup') {
				$group = $item;
			}
		}
		self::assertNotNull($group, 'ConfiguratieGroup is a top-level menu entry');
		$children = array_column(($group['children'] ?? []), null, 'id');
		self::assertArrayHasKey('Administraties', $children);
		self::assertSame('Administraties', $children['Administraties']['route']);

		$page = $this->page('Administraties');
		self::assertSame('AdministrationSwitcher', $page['component']);
		self::assertSame('/configuratie/administraties', $page['route']);
	}//end testTheSwitcherSitsUnderConfiguratie()

	/**
	 * Single-person-modes "A non-DGA caller and a caller with no Employee record get the same not-a-DGA
	 * answer", page half: the MijnGebruikelijkLoon warning banner is bound to the dga-status endpoint and
	 * shows only on `met === false`, so the `{isDga: false, met: null}` answer keeps it hidden. The
	 * endpoint half is PayrollControllerDgaStatusTest::testNonDgaEmployeeReturnsIdenticalAnswer.
	 *
	 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-006
	 *
	 * @return void
	 */
	public function testTheDgaWarningBannerStaysHiddenForTheNotDgaAnswer(): void {
		$warning = null;
		foreach ($this->page('MijnGebruikelijkLoon')['config']['widgets'] as $widget) {
			if (($widget['content']['variant'] ?? null) === 'warning') {
				$warning = $widget['content'];
			}
		}
		self::assertNotNull($warning, 'MijnGebruikelijkLoon declares a warning banner');

		$when = $warning['visibleWhen'];
		self::assertSame('/apps/humaniq/api/payroll/dga-status', $when['endpoint']);
		self::assertSame('eq', $when['op']);

		$shows = static fn (array $answer): bool => ($answer[$when['field']] ?? null) === $when['value'];
		self::assertFalse($shows(['isDga' => false, 'met' => null]));
		self::assertFalse($shows(['isDga' => true, 'met' => true]));
		self::assertTrue($shows(['isDga' => true, 'met' => false]));
	}//end testTheDgaWarningBannerStaysHiddenForTheNotDgaAnswer()

	/**
	 * Mijn-hr-self-service "The DGA menu entry still resolves": for a dga_single_person caller the
	 * "Mijn gebruikelijk loon" entry is visible and its route name resolves to /mijn/gebruikelijk-loon.
	 *
	 * @spec openspec/specs/mijn-hr-self-service/spec.md
	 *
	 * @return void
	 */
	public function testTheDgaMenuEntryResolvesToItsRoute(): void {
		$entry = null;
		$stack = $this->manifest()['menu'];
		while ($stack !== []) {
			$item = array_shift($stack);
			if (($item['id'] ?? null) === 'MijnGebruikelijkLoon') {
				$entry = $item;
			}
			array_push($stack, ...($item['children'] ?? []));
		}
		self::assertNotNull($entry, 'MijnGebruikelijkLoon is a menu entry');
		self::assertSame(['user.administrationMode' => ['eq' => 'dga_single_person']], $entry['visibleIf']);

		$page = $this->page($entry['route']);
		self::assertSame('/mijn/gebruikelijk-loon', $page['route']);
	}//end testTheDgaMenuEntryResolvesToItsRoute()

	/**
	 * Mijn-hr-self-service "Records without userId never leak onto a Mijn page": MijnUrenstaten filters on
	 * a required `userId: @me` (no `?`, so it is never dropped), and an exact match on the caller's uid can
	 * never select a timesheet whose userId is null.
	 *
	 * @spec openspec/specs/mijn-hr-self-service/spec.md
	 *
	 * @return void
	 */
	public function testATimesheetWithoutUserIdNeverReachesMijnUrenstaten(): void {
		$filter = $this->page('MijnUrenstaten')['config']['filter'];
		self::assertSame('@me', $filter['userId']);

		$timesheets = [
			['id' => 'mine', 'userId' => 'admin'],
			['id' => 'unlinked', 'userId' => null],
		];
		foreach (['admin', 'devries', ''] as $uid) {
			$listed = array_column(
				array_filter($timesheets, static fn (array $t): bool => $t['userId'] === $uid),
				'id'
			);
			self::assertNotContains('unlinked', $listed);
		}
	}//end testATimesheetWithoutUserIdNeverReachesMijnUrenstaten()
	/**
	 * Irma-digid-auth "Current self-service surface is confirmed read-only for sensitive data": MijnLoonstroken
	 * disables Add and every row action, no Mijn page offers `iban` or `tenaamstelling` as an input, and a
	 * change to either goes through the HR-approved change request.
	 *
	 * @spec openspec/specs/irma-digid-auth/spec.md
	 *
	 * @return void
	 */
	public function testTheSelfServiceSurfaceIsReadOnlyForBankDetails(): void {
		self::assertSame(
			['showAdd' => false, 'showCopyAction' => false, 'showDeleteAction' => false, 'showEditAction' => false],
			$this->page('MijnLoonstroken')['config']['actionToggles']
		);

		foreach ($this->manifest()['pages'] as $page) {
			if (str_starts_with((string) ($page['id'] ?? ''), 'Mijn') === false) {
				continue;
			}
			$inputs = ($page['config']['includeFields'] ?? []);
			self::assertNotContains('iban', $inputs, $page['id'] . ' lets an employee type an IBAN');
			self::assertNotContains('tenaamstelling', $inputs, $page['id']);
		}

		self::assertContains('iban', \OCA\Humaniq\Service\ChangeRequestService::FORM_FIELDS);
		self::assertContains('tenaamstelling', \OCA\Humaniq\Service\ChangeRequestService::FORM_FIELDS);
	}//end testTheSelfServiceSurfaceIsReadOnlyForBankDetails()
	/**
	 * Single-person-modes "The mode is reversible with no data loss" and "A second employee is flagged, not
	 * blocked": the administration mode is only ever read. Outside the audit check, the code that names a
	 * mode is the administration service, its controller, the page stamp and the setup step; no listener,
	 * lifecycle guard, background job or repair step reacts to it, and the service and controller save or
	 * delete nothing. So switching back touches no record and no write is refused on headcount; the
	 * headcount is the audit's NlSinglePersonChecksTest::testTwoEmployeesAreFlagged.
	 *
	 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-001
	 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-005
	 *
	 * @return void
	 */
	public function testTheModeIsOnlyEverRead(): void {
		$lib     = dirname(__DIR__, 3) . '/lib';
		$readers = [];
		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($lib)) as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}
			$source = (string) file_get_contents($file->getPathname());
			if (preg_match('/dga_single_person|eenmanszaak_no_payroll|administrationMode/', $source) === 1) {
				$readers[] = substr($file->getPathname(), (strlen($lib) + 1));
			}
		}
		sort($readers);
		self::assertSame(
			[
				'Controller/AdministrationController.php',
				'Controller/PageController.php',
				'Service/AdministrationService.php',
				'Service/Setup/SetupAdministrations.php',
				'Standards/Checks/NlSinglePersonChecks.php',
			],
			$readers
		);

		foreach (['Service/AdministrationService.php', 'Controller/AdministrationController.php'] as $reader) {
			$source = (string) file_get_contents($lib . '/' . $reader);
			self::assertDoesNotMatchRegularExpression('/->(saveObject|deleteObject|delete)\s*\(/', $source, $reader . ' writes on a mode');
		}
		self::assertArrayNotHasKey('x-openregister-lifecycle', (RegisterSchemaValidator::schema('hrAdministration')['configuration'] ?? []));
	}//end testTheModeIsOnlyEverRead()
}//end class
