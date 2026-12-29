<?php

/**
 * The loonaangifte filing's detail page offers exactly the register's lifecycle.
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
 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Lifecycle\LoonaangifteMessageGuard;
use PHPUnit\Framework\TestCase;

/**
 * The page's lifecycle buttons are the register's transitions, so a button can neither offer a move the
 * register refuses nor miss one it allows.
 */
class LoonaangifteFilingPageLifecycleTest extends TestCase {

	/**
	 * Decode a JSON file relative to the app root.
	 *
	 * @param string $relative Path under the app root.
	 *
	 * @return array<string, mixed>
	 */
	private function load(string $relative): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/' . $relative);
		self::assertNotFalse($raw);
		return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
	}//end load()

	/**
	 * The register's transitions for the filing.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function registerTransitions(): array {
		$schema = $this->load('lib/Settings/register.d/hr-objects.json')['components']['schemas']['LoonaangifteFiling'];
		return $schema['configuration']['x-openregister-lifecycle']['transitions'];
	}//end registerTransitions()

	/**
	 * The lifecycle buttons of the filing's detail page.
	 *
	 * @return array<string, mixed>
	 */
	private function pageActions(): array {
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] === 'LoonaangifteFilingDetail') {
				return $page['config']['lifecycleActions'];
			}
		}

		self::fail('LoonaangifteFilingDetail is not in the effective manifest.');
	}//end pageActions()

	/**
	 * Klaarzetten leads a concept filing to klaargezet, which then offers Bevestigen.
	 *
	 * @return void
	 */
	public function testKlaarzettenLeadsToKlaargezetAndOffersBevestigen(): void {
		$register = $this->registerTransitions();
		self::assertSame([['concept'], 'klaargezet'], [$register['klaarzetten']['from'], $register['klaarzetten']['to']]);
		self::assertSame([['klaargezet'], 'bevestigd'], [$register['bevestigen']['from'], $register['bevestigen']['to']]);

		$buttons = [];
		foreach ($this->pageActions()['transitions'] as $transition) {
			$buttons[$transition['action']] = [$transition['from'], $transition['to']];
		}

		self::assertSame('status', $this->pageActions()['field']);
		self::assertSame([['concept'], 'klaargezet'], $buttons['klaarzetten']);
		self::assertSame([['klaargezet'], 'bevestigd'], $buttons['bevestigen']);
	}//end testKlaarzettenLeadsToKlaargezetAndOffersBevestigen()

	/**
	 * Every page button is a register transition with the same from and to, and the register has no transition the page lacks.
	 *
	 * @return void
	 */
	public function testThePageOffersExactlyTheRegistersTransitions(): void {
		$register = $this->registerTransitions();
		$page     = [];
		foreach ($this->pageActions()['transitions'] as $transition) {
			$page[$transition['action']] = ['from' => $transition['from'], 'to' => $transition['to']];
		}

		$expected = [];
		foreach ($register as $action => $transition) {
			$expected[$action] = ['from' => $transition['from'], 'to' => $transition['to']];
		}

		self::assertSame($expected, $page);
	}//end testThePageOffersExactlyTheRegistersTransitions()

	/**
	 * Klaarzetten is gated by the message guard, whose class file exists.
	 *
	 * @return void
	 */
	public function testKlaarzettenIsGatedByTheMessageGuard(): void {
		$guard = $this->registerTransitions()['klaarzetten']['requires'];
		self::assertSame(LoonaangifteMessageGuard::class, $guard);
		self::assertFileExists(dirname(__DIR__, 3) . '/lib/Lifecycle/LoonaangifteMessageGuard.php');
	}//end testKlaarzettenIsGatedByTheMessageGuard()
}//end class
