<?php

/**
 * Cao Corpus
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The CAO corpus readers (`CaoRegistry`, `CaoComponents`) behind instance
 * methods, so a check reads a CAO's figures through an instance instead of
 * reaching into the static registry.
 *
 * @category Standards
 * @package  OCA\Humaniq\Standards
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards;

/**
 * Reads CAO figures from the corpus.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) CaoRegistry and CaoComponents are the corpus's static, read-only readers; this class is the one instance seam over them.
 *
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-001
 */
class CaoCorpus {

	/**
	 * Every CAO id in the corpus, mapped to its display summary.
	 *
	 * @return array<string, array{name: string, sector: string, version: string, effectiveDate: string}>
	 *
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-001
	 */
	public function availableCaos(): array {
		return CaoRegistry::availableCaos();
	}//end availableCaos()

	/**
	 * One CAO document, or null when the id is unknown.
	 *
	 * @param string $caoId The CAO id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-001
	 */
	public function get(string $caoId): ?array {
		return CaoRegistry::get($caoId);
	}//end get()

	/**
	 * The minimum monthly wage of a pay scale in cents, or null when the corpus does not state it.
	 *
	 * @param string $caoId  The CAO id.
	 * @param string $schaal The pay scale within that CAO.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-003
	 */
	public function minMaandloonCents(string $caoId, string $schaal): int|null {
		return CaoRegistry::minMaandloonCents($caoId, $schaal);
	}//end minMaandloonCents()

	/**
	 * The minimum leave hours for a contract of this many hours a week, or null when not stated.
	 *
	 * @param string $caoId               The CAO id.
	 * @param float  $contractHoursPerWeek Contracted hours per week.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-004
	 */
	public function minLeaveHours(string $caoId, float $contractHoursPerWeek): ?int {
		return CaoRegistry::minLeaveHours($caoId, $contractHoursPerWeek);
	}//end minLeaveHours()

	/**
	 * The components a CAO declares.
	 *
	 * @param string $caoId The CAO id.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/payroll-cao-components/spec.md#REQ-CCP-001
	 */
	public function declaredComponents(string $caoId): array {
		return CaoComponents::declared($caoId);
	}//end declaredComponents()

}//end class
