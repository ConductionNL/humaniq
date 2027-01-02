<?php

/**
 * Unit tests for the evidence lookup of the dossier completeness check.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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
 * @spec openspec/specs/dossier-completeness/spec.md#REQ-DCP-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AbsenceProgression;
use OCA\Humaniq\Service\DossierEvidence;
use PHPUnit\Framework\TestCase;

/**
 * Tests DossierEvidence.
 */
class DossierEvidenceTest extends TestCase {

	/**
	 * No row matching the requirement's code gives no evidence.
	 *
	 * @return void
	 */
	public function testNoMatchingRowGivesNull(): void {
		$rows = ['PersonnelDocument' => [['id' => 'd1', 'requirementCode' => 'OTHER', 'issuedOn' => '2026-01-01']]];

		$this->assertNull($this->lookup()->newest(requirement: ['code' => 'VOG'], rows: $rows));
	}//end testNoMatchingRowGivesNull()

	/**
	 * The latest expiry wins, and a row without an expiry is the newest of all.
	 *
	 * @return void
	 */
	public function testTheLatestExpiryWinsAndAnOpenExpiryIsNewest(): void {
		$rows = ['PersonnelDocument' => [
			['id' => 'old', 'requirementCode' => 'VOG', 'issuedOn' => '2024-01-01', 'validUntil' => '2025-01-01'],
			['id' => 'later', 'requirementCode' => 'VOG', 'issuedOn' => '2025-01-01', 'validUntil' => '2027-01-01'],
		]];
		$requirement = ['code' => 'VOG'];

		$this->assertSame('later', $this->lookup()->newest(requirement: $requirement, rows: $rows)['id']);

		$rows['PersonnelDocument'][] = ['id' => 'open', 'requirementCode' => 'VOG', 'issuedOn' => '2023-01-01'];
		$found = $this->lookup()->newest(requirement: $requirement, rows: $rows);

		$this->assertSame('open', $found['id']);
		$this->assertNull($found['validUntil']);
		$this->assertSame('2023-01-01', $found['issuedOn']);
		$this->assertSame('PersonnelDocument', $found['schema']);
	}//end testTheLatestExpiryWinsAndAnOpenExpiryIsNewest()

	/**
	 * A generated document counts only once it is generated, and matches on its type.
	 *
	 * @return void
	 */
	public function testAGeneratedDocumentCountsOnlyWhenGenerated(): void {
		$rows = ['HrGeneratedDocument' => [
			['id' => 'draft', 'documentType' => 'contract', 'status' => 'draft', 'generatedAt' => '2026-02-01'],
		]];
		$requirement = ['evidenceKind' => 'generated-document', 'documentType' => 'contract'];

		$this->assertNull($this->lookup()->newest(requirement: $requirement, rows: $rows));

		$rows['HrGeneratedDocument'][] = ['uuid' => 'done', 'documentType' => 'contract', 'status' => 'generated', 'generatedAt' => '2026-03-01T10:00:00+00:00'];
		$found = $this->lookup()->newest(requirement: $requirement, rows: $rows);

		$this->assertSame('done', $found['id']);
		$this->assertSame('2026-03-01', $found['issuedOn']);
	}//end testAGeneratedDocumentCountsOnlyWhenGenerated()

	/**
	 * A competence matches on its competence code, and an unknown kind reads personnel documents.
	 *
	 * @return void
	 */
	public function testCompetenceKindAndTheFallbackKind(): void {
		$rows = [
			'EmployeeCompetence' => [['id' => 'big', 'competenceCode' => 'BIG', 'issuedOn' => '2025-05-05']],
			'PersonnelDocument' => [['id' => 'pd', 'requirementCode' => 'BIG', 'issuedOn' => '2025-06-06']],
		];

		$competence = $this->lookup()->newest(requirement: ['evidenceKind' => 'competence', 'competenceCode' => 'BIG'], rows: $rows);
		$this->assertSame('EmployeeCompetence', $competence['schema']);
		$this->assertSame('big', $competence['id']);

		$fallback = $this->lookup()->newest(requirement: ['evidenceKind' => 'unknown', 'code' => 'BIG'], rows: $rows);
		$this->assertSame('pd', $fallback['id']);
	}//end testCompetenceKindAndTheFallbackKind()

	/**
	 * Build the lookup.
	 *
	 * @return DossierEvidence
	 */
	private function lookup(): DossierEvidence {
		return new DossierEvidence(progression: new AbsenceProgression());
	}//end lookup()
}//end class
