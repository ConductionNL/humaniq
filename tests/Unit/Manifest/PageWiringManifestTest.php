<?php

/**
 * Menu placement and widget wiring in the effective manifest.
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
 * @spec openspec/specs/wkr-administration/spec.md
 * @spec openspec/specs/absence-rate/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Reads src/manifest.effective.json, the manifest the app ships.
 */
class PageWiringManifestTest extends TestCase {

	/**
	 * The effective manifest.
	 *
	 * @return array<string, mixed>
	 */
	private function manifest(): array {
		return json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json'), true, 512, JSON_THROW_ON_ERROR);
	}//end manifest()

	/**
	 * The WKR pages sit under the existing PayrollGroup, not at the top level.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/wkr-administration/spec.md
	 */
	public function testTheWkrPagesSitUnderPayroll(): void {
		$menu = $this->manifest()['menu'];
		$topLevel = array_column($menu, 'id');
		$payroll = array_values(array_filter($menu, static fn (array $group): bool => ($group['id'] ?? '') === 'PayrollGroup'));

		self::assertCount(1, $payroll, 'one PayrollGroup');
		$children = array_column(($payroll[0]['children'] ?? []), 'id');
		foreach (['WkrDeclarations', 'WkrAssessments'] as $page) {
			self::assertContains($page, $children, $page . ' is a child of PayrollGroup');
			self::assertNotContains($page, $topLevel, $page . ' adds no top-level entry');
		}
	}//end testTheWkrPagesSitUnderPayroll()

	/**
	 * absenceProgression is shown by exactly one widget and kept out of the Case widget.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/absence-rate/spec.md
	 */
	public function testTheResumptionRecordRendersOnce(): void {
		$pages = array_values(array_filter($this->manifest()['pages'], static fn (array $page): bool => $page['id'] === 'SickLeaveCaseDetail'));
		self::assertCount(1, $pages);

		$including = [];
		$caseExcludes = null;
		$walk = static function (mixed $node) use (&$walk, &$including, &$caseExcludes): void {
			if (is_array($node) === false) {
				return;
			}

			if (in_array('absenceProgression', (array) ($node['include'] ?? []), true) === true) {
				$including[] = ($node['title'] ?? '?');
			}

			if (($node['title'] ?? null) === 'Case' && array_key_exists('exclude', $node) === true) {
				$caseExcludes = (array) $node['exclude'];
			}

			foreach ($node as $child) {
				$walk($child);
			}
		};
		$walk($pages[0]);

		self::assertCount(1, $including, 'exactly one widget includes absenceProgression');
		self::assertNotNull($caseExcludes, 'the Case widget declares an exclude list');
		self::assertContains('absenceProgression', $caseExcludes);
	}//end testTheResumptionRecordRendersOnce()

	/**
	 * DsrRequestDetail drives its transitions through guarded api-call actions
	 * on /api/dsr/*, and carries no lifecycleActions widget.
	 *
	 * @spec openspec/specs/avg-dsr/spec.md
	 *
	 * @return void
	 */
	public function testTheDsrPageWiresGuardedActionsNotALifecycleWidget(): void {
		$page = array_column($this->manifest()['pages'], null, 'id')['DsrRequestDetail'];
		$actions = $page['config']['headerActions'];

		self::assertNotSame([], $actions);
		foreach ($actions as $action) {
			self::assertSame('api-call', $action['type'], $action['id']);
			self::assertStringStartsWith('/apps/humaniq/api/dsr/', (string)($action['url'] ?? ''), $action['id']);
		}

		$config = $page['config'];
		unset($config['_note']);
		self::assertStringNotContainsString('lifecycleActions', json_encode($config, JSON_THROW_ON_ERROR));
	}//end testTheDsrPageWiresGuardedActionsNotALifecycleWidget()

	/**
	 * The application detail lists the interviews of that application (filter on the opened object)
	 * and each row opens its own InterviewDetail page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/interview-scheduling/spec.md
	 */
	public function testAnApplicationListsItsInterviewRoundsWithARowLinkToTheDetail(): void {
		$pages = array_values(array_filter($this->manifest()['pages'], static fn (array $page): bool => $page['id'] === 'ApplicationDetail'));
		self::assertCount(1, $pages);

		$widgets = array_values(array_filter($pages[0]['config']['widgets'], static fn (array $widget): bool => (($widget['content']['schema'] ?? '') === 'Interview')));
		self::assertCount(1, $widgets);

		$content = $widgets[0]['content'];
		self::assertSame(['applicationId' => '@objectId'], $content['filter']);
		self::assertSame('InterviewDetail', $content['rowRoute']);
		self::assertContains('InterviewDetail', array_column($this->manifest()['pages'], 'id'));
	}//end testAnApplicationListsItsInterviewRoundsWithARowLinkToTheDetail()
}//end class
