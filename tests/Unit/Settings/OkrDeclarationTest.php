<?php

/**
 * Declaration tests for the Objective / KeyResult schemas and their pages.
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
 * @spec openspec/specs/goals-okr/spec.md#REQ-OKR-001
 * @spec openspec/specs/goals-okr/spec.md#REQ-OKR-002
 * @spec openspec/specs/goals-okr/spec.md#REQ-OKR-003
 * @spec openspec/specs/goals-okr/spec.md#REQ-OKR-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the goals-okr register and manifest declarations.
 */
class OkrDeclarationTest extends TestCase {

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
	 * A schema from hr-okr.json.
	 *
	 * @param string $name Schema name.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(string $name): array {
		return $this->load('lib/Settings/register.d/hr-okr.json')['components']['schemas'][$name];
	}//end schema()

	/**
	 * The ObjectiveDetail page.
	 *
	 * @return array<string, mixed>
	 */
	private function objectiveDetail(): array {
		return $this->load('src/manifest.d/hr-okr.json')['pages'][0]['config'];
	}//end objectiveDetail()

	/**
	 * An objective ends in afgesloten (no way out) and keeps the outcome in its own field.
	 *
	 * @return void
	 */
	public function testAnObjectiveClosesAndRecordsASeparateOutcome(): void {
		$objective = $this->schema('Objective');
		$lifecycle = $objective['configuration']['x-openregister-lifecycle'];

		self::assertSame('concept', $lifecycle['initial']);
		self::assertSame('actief', $lifecycle['transitions']['activeren']['to']);
		self::assertSame(['actief'], $lifecycle['transitions']['afsluiten']['from']);
		self::assertSame('afgesloten', $lifecycle['transitions']['afsluiten']['to']);
		self::assertSame(['afgesloten'], $lifecycle['terminal']);
		foreach ($lifecycle['transitions'] as $edge) {
			self::assertNotContains('afgesloten', $edge['from'], 'afgesloten has no outgoing transition');
		}
		self::assertSame('status', $lifecycle['field']);
		self::assertArrayHasKey('uitkomst', $objective['properties']);
	}//end testAnObjectiveClosesAndRecordsASeparateOutcome()

	/**
	 * An objective needs no review cycle: cycleId is optional and a period exists.
	 *
	 * @return void
	 */
	public function testAnObjectiveCanRunWithoutAReviewCycle(): void {
		$objective = $this->schema('Objective');

		self::assertNotContains('cycleId', $objective['required']);
		self::assertTrue($objective['properties']['cycleId']['nullable']);
		self::assertSame('ReviewCycle', $objective['properties']['cycleId']['$ref']);
		self::assertArrayHasKey('period', $objective['properties']);
		self::assertNotContains('period', $objective['required']);
	}//end testAnObjectiveCanRunWithoutAReviewCycle()

	/**
	 * A key result payload without an objectiveId is refused by the schema's required list.
	 *
	 * @return void
	 */
	public function testAKeyResultWithoutAnObjectiveIsRejected(): void {
		$keyResult = $this->schema('KeyResult');
		$payload   = [
			'title'        => 'Close twelve deals',
			'unit'         => 'aantal',
			'startValue'   => 0,
			'targetValue'  => 12,
			'currentValue' => 7,
			'status'       => 'open',
		];

		$missing = array_values(array_diff($keyResult['required'], array_keys($payload)));

		self::assertSame(['objectiveId'], $missing);
		self::assertArrayNotHasKey('default', $keyResult['properties']['objectiveId']);
	}//end testAKeyResultWithoutAnObjectiveIsRejected()

	/**
	 * A key result references its objective and carries the measurable values.
	 *
	 * @return void
	 */
	public function testAKeyResultReferencesItsObjectiveAndCarriesMeasurableValues(): void {
		$keyResult = $this->schema('KeyResult');

		self::assertSame('Objective', $keyResult['properties']['objectiveId']['$ref']);
		self::assertContains('objectiveId', $keyResult['required']);
		foreach (['startValue', 'targetValue', 'currentValue'] as $field) {
			self::assertSame('number', $keyResult['properties'][$field]['type']);
		}
		self::assertSame('string', $keyResult['properties']['unit']['type']);
		self::assertSame('string', $keyResult['properties']['status']['type']);
	}//end testAKeyResultReferencesItsObjectiveAndCarriesMeasurableValues()

	/**
	 * Progress is a plain stored number with no declarative calculation.
	 *
	 * @return void
	 */
	public function testProgressIsAStoredNumberWithoutACalculation(): void {
		$keyResult = $this->schema('KeyResult');
		$progress  = $keyResult['properties']['progress'];

		self::assertSame('number', $progress['type']);
		self::assertArrayNotHasKey('x-openregister-calculations', $progress);
		self::assertArrayNotHasKey('x-openregister-calculations', $keyResult);
		self::assertArrayNotHasKey('materialise', $progress);
		self::assertStringContainsString('NOT a declarative x-openregister-calculations', $progress['x-notes']);
	}//end testProgressIsAStoredNumberWithoutACalculation()

	/**
	 * ObjectiveDetail lists its key results and offers exactly activeren and afsluiten.
	 *
	 * @return void
	 */
	public function testObjectiveDetailListsKeyResultsAndDrivesTheLifecycle(): void {
		$config = $this->objectiveDetail();
		$list   = null;
		foreach ($config['widgets'] as $widget) {
			if ($widget['type'] === 'object-list') {
				$list = $widget['content'];
			}
		}

		self::assertNotNull($list);
		self::assertSame('KeyResult', $list['schema']);
		self::assertSame(['objectiveId' => '@objectId'], $list['filter']);
		self::assertSame(['title', 'currentValue', 'targetValue', 'unit', 'progress', 'status'], array_column($list['columns'], 'key'));
		self::assertSame(['activeren', 'afsluiten'], array_column($config['lifecycleActions']['transitions'], 'action'));
		self::assertSame(['concept'], $config['lifecycleActions']['transitions'][0]['from']);
		self::assertSame(['actief'], $config['lifecycleActions']['transitions'][1]['from']);
	}//end testObjectiveDetailListsKeyResultsAndDrivesTheLifecycle()

	/**
	 * MijnDoelen filters objectives on the current user.
	 *
	 * @return void
	 */
	public function testMijnDoelenListsOnlyTheCallersObjectives(): void {
		$instances = $this->load('src/manifest.d/hr-okr.json')['pageInstances'];
		$mine      = null;
		foreach ($instances as $instance) {
			if ($instance['params']['id'] === 'MijnDoelen') {
				$mine = $instance;
			}
		}

		self::assertNotNull($mine);
		self::assertSame('Objective', $mine['schema']);
		self::assertSame(['userId' => '@me'], $mine['params']['filter']);
	}//end testMijnDoelenListsOnlyTheCallersObjectives()

	/**
	 * A page config from the effective manifest.
	 *
	 * @param string $id Page id.
	 *
	 * @return array<string, mixed>
	 */
	private function effectivePage(string $id): array {
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] === $id) {
				return $page;
			}
		}

		self::fail('page ' . $id . ' is not in the effective manifest');
	}//end effectivePage()

	/**
	 * The object-list widget over Objective on a page.
	 *
	 * @param string $pageId Page id.
	 *
	 * @return array<string, mixed>
	 */
	private function objectiveList(string $pageId): array {
		$lists = [];
		foreach ($this->effectivePage($pageId)['config']['widgets'] as $widget) {
			if ($widget['type'] === 'object-list' && ($widget['content']['schema'] ?? null) === 'Objective') {
				$lists[] = $widget['content'];
			}
		}

		self::assertCount(1, $lists, $pageId . ' carries exactly one objectives list');
		return $lists[0];
	}//end objectiveList()

	/**
	 * Every menu entry, children included.
	 *
	 * @param array<int, array<string, mixed>> $items Menu items.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function flatMenu(array $items): array {
		$flat = [];
		foreach ($items as $item) {
			$flat[] = $item;
			$flat   = [...$flat, ...$this->flatMenu($item['children'] ?? [])];
		}

		return $flat;
	}//end flatMenu()

	/**
	 * The personnel dossier lists the employee's objectives and opens ObjectiveDetail; no new top-level menu entry.
	 *
	 * @return void
	 */
	public function testThePersonnelDossierAnchorsTheObjectivesRow(): void {
		$list = $this->objectiveList('EmployeeDetail');

		self::assertSame(['employeeId' => '@objectId'], $list['filter']);
		self::assertSame('ObjectiveDetail', $list['rowRoute']);

		$manifest = $this->load('src/manifest.effective.json');
		$topLevel = array_column($manifest['menu'], 'route');
		self::assertNotContains('ObjectiveDetail', $topLevel);
		$okrEntries = array_filter(
			$this->flatMenu($manifest['menu']),
			static fn (array $item): bool => in_array($item['route'] ?? null, ['ObjectiveDetail', 'KeyResultDetail', 'MijnDoelen'], true)
		);
		self::assertSame(['MijnDoelen'], array_values(array_column($okrEntries, 'route')), 'the only OKR menu entry is the Mijn HR child');
	}//end testThePersonnelDossierAnchorsTheObjectivesRow()

	/**
	 * The review cycle detail lists the objectives tied to that cycle.
	 *
	 * @return void
	 */
	public function testTheReviewCycleListsItsTiedOkrs(): void {
		$list = $this->objectiveList('ReviewCycleDetail');

		self::assertSame(['cycleId' => '@objectId'], $list['filter']);
		self::assertSame('ObjectiveDetail', $list['rowRoute']);
	}//end testTheReviewCycleListsItsTiedOkrs()

	/**
	 * The Objective deep link resolves to the ObjectiveDetail route.
	 *
	 * @return void
	 */
	public function testAnObjectiveIsDeepLinkable(): void {
		$links = array_values(
			array_filter(
				$this->load('src/manifest.effective.json')['deepLinks'],
				static fn (array $link): bool => $link['schemaSlug'] === 'Objective'
			)
		);

		self::assertCount(1, $links);
		self::assertSame('/apps/humaniq/objectives/{uuid}', $links[0]['urlTemplate']);
		self::assertSame('/objectives/:id', $this->effectivePage('ObjectiveDetail')['route']);
	}//end testAnObjectiveIsDeepLinkable()

	/**
	 * The seed holds an actief objective for the seeded employee with key results whose progress matches their values.
	 *
	 * @return void
	 */
	public function testACleanInstallSeedsARunnableOkrSet(): void {
		$objects    = $this->load('lib/Settings/register.d/hr-seed.json')['components']['objects'];
		$objectives = array_values(array_filter($objects, static fn (array $o): bool => $o['@self']['schema'] === 'Objective'));

		self::assertCount(1, $objectives);
		$objective = $objectives[0];
		self::assertSame('actief', $objective['status']);
		self::assertSame('@ref:employee-jansen', $objective['employeeId']);

		$ref     = '@ref:' . $objective['@self']['slug'];
		$results = array_values(
			array_filter(
				$objects,
				static fn (array $o): bool => $o['@self']['schema'] === 'KeyResult' && $o['objectiveId'] === $ref
			)
		);
		self::assertGreaterThanOrEqual(2, count($results));
		self::assertLessThanOrEqual(3, count($results));
		foreach ($results as $result) {
			$expected = (int) round(($result['currentValue'] - $result['startValue']) / ($result['targetValue'] - $result['startValue']) * 100);
			self::assertSame($expected, $result['progress'], $result['@self']['slug']);
		}
	}//end testACleanInstallSeedsARunnableOkrSet()
}//end class
