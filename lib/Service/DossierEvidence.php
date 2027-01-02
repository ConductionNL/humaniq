<?php

/**
 * Humaniq DossierEvidence
 *
 * Finds the newest evidence a personnel file holds for one requirement:
 * a supplied document, a generated document or a competence, each matched
 * on the code the requirement names.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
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

namespace OCA\Humaniq\Service;

/**
 * The evidence lookup of DossierCompletenessService.
 *
 * @spec openspec/specs/dossier-completeness/spec.md#REQ-DCP-002
 */
final class DossierEvidence {

	/**
	 * Per kind of evidence: its schema, the field matched, the requirement field it must equal, and its issue date.
	 */
	private const EVIDENCE = [
		'personnel-document' => ['PersonnelDocument', 'requirementCode', 'code', 'issuedOn'],
		'generated-document' => ['HrGeneratedDocument', 'documentType', 'documentType', 'generatedAt'],
		'competence' => ['EmployeeCompetence', 'competenceCode', 'competenceCode', 'issuedOn'],
	];

	/**
	 * Constructor.
	 *
	 * @param AbsenceProgression $progression The shared date parser.
	 */
	public function __construct(
		private readonly AbsenceProgression $progression,
	) {

	}//end __construct()

	/**
	 * The newest evidence for a requirement, normalised, or null when there is none.
	 *
	 * @param array<string, mixed> $requirement The requirement.
	 * @param array<string, array<int, array<string, mixed>>> $rows The employee's rows.
	 *
	 * @return array{schema: string, id: string, issuedOn: string|null, validUntil: string|null}|null
	 *
	 * @spec openspec/specs/dossier-completeness/spec.md#REQ-DCP-002
	 */
	public function newest(array $requirement, array $rows): ?array {
		$kind = (string)($requirement['evidenceKind'] ?? 'personnel-document');
		$candidates = [];
		foreach ($this->candidates(kind: $kind, requirement: $requirement, rows: $rows) as [$schema, $row, $issued]) {
			$candidates[] = [
				'schema' => $schema,
				'id' => (string)($row['id'] ?? ($row['uuid'] ?? '')),
				'issuedOn' => $this->day(value: $issued),
				'validUntil' => $this->day(value: ($row['validUntil'] ?? null)),
			];
		}

		if ($candidates === []) {
			return null;
		}

		// Newest first: the latest expiry, then the latest issue; an open expiry is the newest.
		usort(
			$candidates,
			static fn (array $a, array $b): int => [($b['validUntil'] ?? '9999-12-31'), (string)$b['issuedOn']] <=> [($a['validUntil'] ?? '9999-12-31'), (string)$a['issuedOn']]
		);

		return $candidates[0];
	}//end newest()

	/**
	 * The rows that could be evidence for one requirement, with their issue date.
	 *
	 * @param string $kind personnel-document, generated-document or competence.
	 * @param array<string, mixed> $requirement The requirement, whose code, documentType or competenceCode names the evidence.
	 * @param array<string, array<int, array<string, mixed>>> $rows The employee's rows.
	 *
	 * @return array<int, array{0: string, 1: array<string, mixed>, 2: mixed}>
	 */
	private function candidates(string $kind, array $requirement, array $rows): array {
		[$schema, $rowField, $requirementField, $issuedField] = (self::EVIDENCE[$kind] ?? self::EVIDENCE['personnel-document']);
		$wanted = (string)($requirement[$requirementField] ?? '');
		$out = [];
		foreach ($rows[$schema] as $row) {
			$generatedOnly = ($schema === 'HrGeneratedDocument' && ($row['status'] ?? '') !== 'generated');
			if ($generatedOnly === false && (string)($row[$rowField] ?? '') === $wanted) {
				$out[] = [$schema, $row, ($row[$issuedField] ?? null)];
			}
		}

		return $out;
	}//end candidates()


	/**
	 * A Y-m-d string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function day(mixed $value): ?string {
		return $this->progression->date(value: $value)?->format('Y-m-d');
	}//end day()

}//end class
