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
	 * The object-list widget of one shipped page that lists objectives.
	 *
	 * @param string $pageId The page id.
	 *
	 * @return array<string, mixed>
	 */
	private function objectiveList(string $pageId): array {
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] !== $pageId) {
				continue;
			}

			$found = [];
			$stack = [$page];
			while ($stack !== []) {
				$node = array_pop($stack);
				if (is_array($node) === false) {
					continue;
				}

				if (($node['type'] ?? null) === 'object-list' && ($node['content']['schema'] ?? null) === 'Objective') {
					$found[] = $node['content'];
				}

				foreach ($node as $child) {
					$stack[] = $child;
				}
			}

			self::assertCount(1, $found, $pageId . ' lists objectives in exactly one widget');
			return $found[0];
		}

		self::fail('Page ' . $pageId . ' is not in the shipped manifest');
	}//end objectiveList()

	/**
	 * The personnel dossier lists the employee's objectives and each row opens ObjectiveDetail.
	 *
	 * @return void
	 */
	public function testThePersonnelDossierAnchorsTheObjectivesRow(): void {
		$list = $this->objectiveList('EmployeeDetail');

		self::assertSame(['employeeId' => '@objectId'], $list['filter']);
		self::assertSame('ObjectiveDetail', $list['rowRoute']);
	}//end testThePersonnelDossierAnchorsTheObjectivesRow()

	/**
	 * The review cycle lists the objectives tied to it.
	 *
	 * @return void
	 */
	public function testTheReviewCycleListsItsTiedObjectives(): void {
		$list = $this->objectiveList('ReviewCycleDetail');

		self::assertSame(['cycleId' => '@objectId'], $list['filter']);
		self::assertSame('ObjectiveDetail', $list['rowRoute']);
	}//end testTheReviewCycleListsItsTiedObjectives()

	/**
	 * An objective deep link lands on the ObjectiveDetail route that takes the uuid.
	 *
	 * @return void
	 */
	public function testAnObjectiveIsDeepLinkable(): void {
		$manifest = $this->load('src/manifest.effective.json');
		$links    = array_values(array_filter($manifest['deepLinks'], static fn (array $link): bool => $link['schemaSlug'] === 'Objective'));
		$pages    = array_values(array_filter($manifest['pages'], static fn (array $page): bool => $page['id'] === 'ObjectiveDetail'));

		self::assertCount(1, $links);
		self::assertCount(1, $pages);
		self::assertSame('/apps/humaniq/objectives/{uuid}', $links[0]['urlTemplate']);
		self::assertSame('/objectives/:id', $pages[0]['route']);
	}//end testAnObjectiveIsDeepLinkable()
}//end class
