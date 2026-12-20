<?php

/**
 * The generated-documents dossier list on EmployeeDetail.
 *
 * Reads the `object-list` widget the effective manifest declares on
 * EmployeeDetail for HrGeneratedDocument and applies its filter, sort and
 * limit to two employees' documents, the way the widget asks OpenRegister.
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
 * @spec openspec/specs/document-dossier-avg/spec.md#REQ-DOSS-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the EmployeeDetail dossier list.
 */
class EmployeeDossierListTest extends TestCase {

	/**
	 * Generated documents of two employees, in no particular order.
	 *
	 * @var array<int, array<string, string>>
	 */
	private const DOCUMENTS = [
		['id' => 'doc-a-loon-1', 'employeeId' => 'emp-a', 'documentType' => 'loonstrook', 'generatedAt' => '2026-05-25T09:00:00Z'],
		['id' => 'doc-b-1', 'employeeId' => 'emp-b', 'documentType' => 'loonstrook', 'generatedAt' => '2026-06-25T09:00:00Z'],
		['id' => 'doc-a-contract', 'employeeId' => 'emp-a', 'documentType' => 'arbeidsovereenkomst', 'generatedAt' => '2026-01-02T09:00:00Z'],
		['id' => 'doc-a-loon-2', 'employeeId' => 'emp-a', 'documentType' => 'loonstrook', 'generatedAt' => '2026-06-25T09:00:00Z'],
		['id' => 'doc-b-2', 'employeeId' => 'emp-b', 'documentType' => 'getuigschrift', 'generatedAt' => '2026-07-01T09:00:00Z'],
	];

	/**
	 * The effective manifest's pages by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function pages(): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		return array_column(json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['pages'], null, 'id');
	}//end pages()

	/**
	 * The HrGeneratedDocument object-list widget on EmployeeDetail.
	 *
	 * @return array<string, mixed>
	 */
	private function dossierList(): array {
		$found = [];
		$stack = [$this->pages()['EmployeeDetail']];
		while ($stack !== []) {
			$node = array_pop($stack);
			if (is_array($node) === false) {
				continue;
			}
			if (($node['type'] ?? null) === 'object-list' && ($node['content']['schema'] ?? null) === 'HrGeneratedDocument') {
				$found[] = $node['content'];
			}
			array_push($stack, ...array_values($node));
		}
		self::assertCount(1, $found, 'EmployeeDetail carries one generated-documents list');
		return $found[0];
	}//end dossierList()

	/**
	 * The ids the list shows on one employee's detail page.
	 *
	 * @param array<string, mixed> $list       The widget content.
	 * @param string               $employeeId The viewed employee (@objectId).
	 *
	 * @return array<int, string>
	 */
	private function shownFor(array $list, string $employeeId): array {
		$rows = array_filter(
			self::DOCUMENTS,
			static function (array $doc) use ($list, $employeeId): bool {
				foreach ($list['filter'] as $field => $value) {
					$value = ($value === '@objectId') ? $employeeId : $value;
					if (($doc[$field] ?? null) !== $value) {
						return false;
					}
				}
				return true;
			}
		);
		$field = $list['sort']['field'];
		$sign  = ($list['sort']['dir'] === 'desc') ? -1 : 1;
		usort($rows, static fn (array $a, array $b): int => $sign * strcmp($a[$field], $b[$field]));
		return array_column(array_slice($rows, 0, $list['limit']), 'id');
	}//end shownFor()

	/**
	 * Document-dossier-avg "An HR admin sees every generated document for one employee without leaving the
	 * record": all three of the employee's documents are listed newest-first and a row opens
	 * GeneratedDocumentDetail.
	 *
	 * @spec openspec/specs/document-dossier-avg/spec.md#REQ-DOSS-001
	 *
	 * @return void
	 */
	public function testAllOfAnEmployeesDocumentsAreListedNewestFirst(): void {
		$list = $this->dossierList();

		self::assertSame(['doc-a-loon-2', 'doc-a-loon-1', 'doc-a-contract'], $this->shownFor($list, 'emp-a'));

		$detail = $this->pages()[$list['rowRoute']];
		self::assertSame('GeneratedDocumentDetail', $detail['id']);
		self::assertSame('detail', $detail['type']);
		self::assertSame('HrGeneratedDocument', $detail['config']['schema']);
	}//end testAllOfAnEmployeesDocumentsAreListedNewestFirst()

	/**
	 * Document-dossier-avg "A document for a different employee never appears": the list is scoped to the
	 * viewed employee by `employeeId: @objectId`.
	 *
	 * @spec openspec/specs/document-dossier-avg/spec.md#REQ-DOSS-001
	 *
	 * @return void
	 */
	public function testAnotherEmployeesDocumentsNeverAppear(): void {
		$list = $this->dossierList();
		self::assertSame('@objectId', $list['filter']['employeeId']);

		self::assertSame([], array_intersect(['doc-b-1', 'doc-b-2'], $this->shownFor($list, 'emp-a')));
		self::assertSame(['doc-b-2', 'doc-b-1'], $this->shownFor($list, 'emp-b'));
	}//end testAnotherEmployeesDocumentsNeverAppear()
}//end class
