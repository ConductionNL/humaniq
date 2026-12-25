<?php

/**
 * Corpus severity tests for the signal rules, and the Vacancy lifecycle declaration.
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
 * @spec openspec/specs/hr-signals/spec.md
 * @spec openspec/specs/recruiting-vacancies/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the severity the corpus gives the signal rules and for the Vacancy lifecycle.
 */
class SignalRuleSeverityTest extends TestCase {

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
	 * The severity the labour corpus gives a rule.
	 *
	 * @param string $id Rule id.
	 *
	 * @return string
	 */
	private function severity(string $id): string {
		foreach ($this->load('lib/Standards/rules/labour.json')['rules'] as $rule) {
			if ($rule['id'] === $id) {
				return $rule['severity'];
			}
		}
		self::fail('rule ' . $id . ' is not in the corpus');
	}//end severity()

	/**
	 * The expiring-contract and certificate-expiry signals are recommended; the missed aanzegging is mandatory.
	 *
	 * @return void
	 */
	public function testTheSignalRulesCarryTheDocumentedSeverity(): void {
		self::assertSame('recommended', $this->severity('nl-signaal-contract-verloopt'));
		self::assertSame('recommended', $this->severity('nl-bhv-certificaat-verloopt'));
		self::assertSame('mandatory', $this->severity('nl-aanzegtermijn-bewaking'));
	}//end testTheSignalRulesCarryTheDocumentedSeverity()

	/**
	 * The Vacancy lifecycle publishes and closes, and the vacancy detail offers exactly those edges.
	 *
	 * @return void
	 */
	public function testAVacancyPublishesAndClosesAndTheDetailPageOffersExactlyThoseEdges(): void {
		$schema    = $this->load('lib/Settings/register.d/hr-ats.json')['components']['schemas']['Vacancy'];
		$lifecycle = $schema['configuration']['x-openregister-lifecycle'];
		$edges     = $lifecycle['transitions'];

		self::assertSame('concept', $lifecycle['initial']);
		self::assertSame(['concept'], $edges['publiceren']['from']);
		self::assertSame('gepubliceerd', $edges['publiceren']['to']);
		self::assertSame(['gepubliceerd'], $edges['sluiten']['from']);
		self::assertSame(['gesloten'], $lifecycle['terminal']);
		self::assertContains('title', $schema['required']);

		$actions = null;
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] === 'VacancyDetail') {
				$actions = $page['config']['lifecycleActions']['transitions'];
			}
		}
		self::assertNotNull($actions);
		self::assertSame(['publiceren', 'sluiten'], array_column($actions, 'action'));
		foreach ($actions as $action) {
			self::assertSame($edges[$action['action']]['from'], $action['from']);
			self::assertSame($edges[$action['action']]['to'], $action['to']);
		}
	}//end testAVacancyPublishesAndClosesAndTheDetailPageOffersExactlyThoseEdges()
}//end class
