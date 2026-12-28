<?php

/**
 * Humaniq TrainingCompetenceWriter
 *
 * Writes the competence a followed training grants (talent-training-and-lms
 * D2): a TrainingRecord that is `gevolgd` with a `competenceCode` creates the
 * employee's EmployeeCompetence for that code, or extends the one they hold
 * when the training's validity runs later. It never shortens or deletes a
 * competence, so a training followed early cannot cut short a certificate
 * that already runs longer.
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
 * @spec openspec/specs/training-and-lms-sync/spec.md#REQ-TRN-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateTimeImmutable;
use OCA\Humaniq\Kernel\Contracts\TrainingCompetenceWriterInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use Override;

/**
 * Grants or extends the competence of a followed training.
 *
 * @spec openspec/specs/training-and-lms-sync/spec.md#REQ-TRN-001
 */
class TrainingCompetenceWriter implements TrainingCompetenceWriterInterface {

	/**
	 * The competence schema.
	 *
	 * @var string
	 */
	public const COMPETENCE_SCHEMA = 'EmployeeCompetence';

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $gateway Reads and writes humaniq's register.
	 * @param ITimeFactory         $time    Today, when no date was given.
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
		private readonly ITimeFactory $time,
	) {

	}//end __construct()

	/**
	 * The fields to fill in before a training record is saved: the
	 * administration from the employee and, on an attended record, the
	 * completion date (the planned day, or today) and the validity
	 * (completion date plus `validityMonths`).
	 *
	 * @param array<string, mixed> $record The record as it will be saved.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/training-and-lms-sync/spec.md#REQ-TRN-001
	 */
	#[\Override]
	public function stamps(array $record): array {
		$stamps = $this->administrationStamp($record);
		if (($record['status'] ?? null) !== 'gevolgd') {
			return $stamps;
		}

		$completedOn = $this->textOrNull($record['completedOn'] ?? null);
		if ($completedOn === null) {
			$completedOn = $this->textOrNull($record['plannedOn'] ?? null) ?? $this->time->getDateTime()->format('Y-m-d');
			$stamps['completedOn'] = $completedOn;
		}

		return array_merge($stamps, $this->validUntilStamp(record: $record, completedOn: $completedOn));
	}//end stamps()

	/**
	 * The derived `validUntil` stamp: completion date plus the validity
	 * months, only when the record has none yet and a positive validity.
	 *
	 * @param array<string, mixed> $record      The training record.
	 * @param string               $completedOn The completion date (Y-m-d).
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/training-and-lms-sync/spec.md#REQ-TRN-001
	 */
	private function validUntilStamp(array $record, string $completedOn): array {
		$months = ($record['validityMonths'] ?? null);
		if ($this->textOrNull($record['validUntil'] ?? null) !== null || is_numeric($months) === false || (int)$months <= 0) {
			return [];
		}

		return ['validUntil' => (new DateTimeImmutable($completedOn))->modify('+' . (int)$months . ' months')->format('Y-m-d')];
	}//end validUntilStamp()

	/**
	 * The employee's administration when the record has none.
	 *
	 * @param array<string, mixed> $record The record.
	 *
	 * @return array<string, string>
	 */
	private function administrationStamp(array $record): array {
		$employeeId = $this->textOrNull($record['employeeId'] ?? null);
		if ($this->textOrNull($record['administrationId'] ?? null) !== null || $employeeId === null) {
			return [];
		}

		$administrationId = $this->textOrNull($this->gateway->findObjectData($employeeId, 'Employee')['administrationId'] ?? null);

		return $administrationId === null ? [] : ['administrationId' => $administrationId];
	}//end administrationStamp()

	/**
	 * Grant or extend the competence of one training record.
	 *
	 * @param array<string, mixed> $record The record as saved.
	 *
	 * @return string|null The id of the competence written, or null when nothing was written.
	 *
	 * @spec openspec/specs/training-and-lms-sync/spec.md#REQ-TRN-001
	 */
	#[Override]
	public function apply(array $record): string|null {
		$employeeId = trim((string)($record['employeeId'] ?? ''));
		$code = trim((string)($record['competenceCode'] ?? ''));
		if (($record['status'] ?? null) !== 'gevolgd' || $employeeId === '' || $code === '') {
			return null;
		}

		$held = $this->gateway->findFiltered(self::COMPETENCE_SCHEMA, ['employeeId' => $employeeId, 'competenceCode' => $code]);
		if ($held === []) {
			return $this->grant($record);
		}

		return $this->extend(held: $held, validUntil: $this->textOrNull($record['validUntil'] ?? null));
	}//end apply()

	/**
	 * Grant the competence a training record proves, for an employee who
	 * holds none with its code yet.
	 *
	 * @param array<string, mixed> $record The record as saved.
	 *
	 * @return string The id of the competence written.
	 */
	private function grant(array $record): string {
		$code = trim((string)($record['competenceCode'] ?? ''));
		$payload = [
			'employeeId' => trim((string)($record['employeeId'] ?? '')),
			'competenceCode' => $code,
			'label' => $this->textOrNull($record['title'] ?? null) ?? $code,
			'issuedOn' => $this->textOrNull($record['completedOn'] ?? null) ?? $this->textOrNull($record['plannedOn'] ?? null),
			'validUntil' => $this->textOrNull($record['validUntil'] ?? null),
		];

		return (string)$this->gateway->save($payload, self::COMPETENCE_SCHEMA)->getUuid();
	}//end grant()

	/**
	 * Extend the longest-running held competence to the new last day, when
	 * that runs longer.
	 *
	 * @param list<array<string, mixed>> $held       The competences held for the code.
	 * @param string|null                $validUntil The new last day, null for no end.
	 *
	 * @return string|null The id of the competence written, or null when nothing was written.
	 */
	private function extend(array $held, ?string $validUntil): ?string {
		$current = $this->longestRunning($held);
		if ($this->runsLonger(candidate: $validUntil, current: $this->textOrNull($current['validUntil'] ?? null)) === false) {
			return null;
		}

		$competenceId = (string)($current['id'] ?? '');
		$this->gateway->save(array_merge($this->withoutId($current), ['validUntil' => $validUntil]), self::COMPETENCE_SCHEMA, $competenceId);

		return $competenceId;
	}//end extend()

	/**
	 * The held competence that runs longest; one without an end runs longest.
	 *
	 * @param list<array<string, mixed>> $held The competences for one code.
	 *
	 * @return array<string, mixed>
	 */
	private function longestRunning(array $held): array {
		$best = $held[0];
		foreach ($held as $row) {
			if ($this->runsLonger(candidate: $this->textOrNull($row['validUntil'] ?? null), current: $this->textOrNull($best['validUntil'] ?? null)) === true) {
				$best = $row;
			}
		}

		return $best;
	}//end longestRunning()

	/**
	 * Whether a validity runs later than the current one. Null means no end.
	 *
	 * @param string|null $candidate The new last day.
	 * @param string|null $current   The held last day.
	 *
	 * @return bool
	 */
	private function runsLonger(?string $candidate, ?string $current): bool {
		if ($current === null) {
			return false;
		}

		return $candidate === null || $candidate > $current;
	}//end runsLonger()

	/**
	 * The row without its id, which is passed separately on a save.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed>
	 */
	private function withoutId(array $row): array {
		unset($row['id'], $row['@self']);

		return $row;
	}//end withoutId()

	/**
	 * A trimmed non-empty string, or null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null
	 */
	private function textOrNull(mixed $value): ?string {
		$trimmed = trim((string)($value ?? ''));

		return $trimmed === '' ? null : $trimmed;
	}//end textOrNull()

}//end class
