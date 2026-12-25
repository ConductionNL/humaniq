<?php

/**
 * Payroll GL Post Records
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The humaniq side of the payroll-to-GL hand-off: reads and writes the
 * `PayrollGLPost` records that log each attempt, and reads the approved
 * PayrollRuns waiting to be posted. Every read and write runs outside the
 * caller's RBAC and organisation, so a cron run and a user run see each
 * other's claims (design.md D6).
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\Humaniq\Support\NormalisesRows;
use OCA\Humaniq\Support\ResolvesObjectService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads and writes PayrollGLPost records and lists approved PayrollRuns.
 *
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
 */
class PayrollGLPostRecords {

	use ConvertsRowsToArrays;
	use NormalisesRows;
	use ResolvesObjectService;

	/**
	 * This app's own GL-post schema.
	 *
	 * @var string
	 */
	private const GLPOST_SCHEMA = 'PayrollGLPost';

	/**
	 * The message a failed lookup carries, so it is never read as "none".
	 *
	 * @var string
	 */
	private const LOOKUP_FAILED = 'A lookup failed; the payroll run is tried again later.';

	/**
	 * @param ContainerInterface $container       DI container for lazy ObjectService resolution.
	 * @param SettingsService    $settingsService Register slug and OpenRegister availability.
	 * @param LoggerInterface    $logger          Logger.
	 * @param string[]           $activeStatuses  The statuses that count as an active GL post.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly array $activeStatuses,
	) {

	}//end __construct()

	/**
	 * The PayrollGLPost rows whose field holds the value: those of one run
	 * (`payrollRunId`), or every claim on one journal number (`journalNumber`).
	 *
	 * @param string $field The field, `payrollRunId` or `journalNumber`.
	 * @param string $value Its value.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws HandoffLookupFailed When the lookup fails, so it is never read as "none".
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-007
	 */
	public function where(string $field, string $value): array {
		$rows = $this->glPostRows([$field => $value]);
		return array_values(array_filter($rows, static fn (array $row): bool => (string)($row[$field] ?? '') === $value));
	}//end where()

	/**
	 * The active (pending/posted) PayrollGLPost for a run, if any: the
	 * at-most-one-per-run invariant (design.md D6).
	 *
	 * @param string $runId The PayrollRun id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-007
	 */
	public function activeForRun(string $runId): array|null {
		foreach ($this->where('payrollRunId', $runId) as $row) {
			if (in_array((string)($row['status'] ?? ''), $this->activeStatuses, true) === true) {
				return $row;
			}
		}

		return null;
	}//end activeForRun()

	/**
	 * Create a new PayrollGLPost.
	 *
	 * @param array<string, mixed> $fields The object fields.
	 *
	 * @return array<string, mixed> The created object, normalised to an array.
	 */
	public function create(array $fields): array {
		return $this->write($fields, '');
	}//end create()

	/**
	 * Update an existing PayrollGLPost by merging $fields onto it.
	 *
	 * @param array<string, mixed> $existing The current PayrollGLPost.
	 * @param array<string, mixed> $fields   The fields to overwrite.
	 *
	 * @return array<string, mixed> The saved object, normalised to an array.
	 */
	public function save(array $existing, array $fields): array {
		$payload = array_merge($existing, $fields);
		unset($payload['@self']);
		return $this->write($payload, (string)($existing['id'] ?? $existing['@self']['id'] ?? ''));
	}//end save()

	/**
	 * The approved PayrollRun objects (optionally period-filtered). A failed
	 * read is logged and lists none.
	 *
	 * @param string $period Only runs for this wage period (YYYY-MM), or '' for all.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-006
	 */
	public function approvedRuns(string $period): array {
		$runs = array_filter($this->payrollRuns(), static fn (array $run): bool => (string)($run['status'] ?? '') === 'approved');
		if ($period !== '') {
			$runs = array_filter($runs, static fn (array $run): bool => (string)($run['period'] ?? '') === $period);
		}

		return array_values($runs);
	}//end approvedRuns()

	/**
	 * Every PayrollRun, or none when the read fails.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function payrollRuns(): array {
		try {
			$rows = $this->objectService()->setRegister($this->settingsService->getRegisterSlug())->setSchema('PayrollRun')->findAll(['limit' => 10000]);
		} catch (\Throwable $e) {
			$this->logger->warning('PayrollGLPostService: kon PayrollRun niet laden: ' . $e->getMessage());
			return [];
		}

		return $this->normaliseRows($rows);
	}//end payrollRuns()

	/**
	 * The PayrollGLPost rows matching the filters.
	 *
	 * @param array<string, string> $filters The OpenRegister filters.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws HandoffLookupFailed When the lookup fails.
	 */
	private function glPostRows(array $filters): array {
		try {
			$rows = $this->objectService()->setRegister($this->settingsService->getRegisterSlug())->setSchema(self::GLPOST_SCHEMA)->findAll(['limit' => 10000, 'filters' => $filters], false, false);
		} catch (\Throwable $e) {
			$this->logger->warning('PayrollGLPostService: the PayrollGLPost lookup failed.', ['exceptionClass' => $e::class]);
			throw new HandoffLookupFailed(self::LOOKUP_FAILED);
		}

		return $this->normaliseRows($rows);
	}//end glPostRows()

	/**
	 * Save a PayrollGLPost payload, as a new object when the id is empty.
	 *
	 * @param array<string, mixed> $payload The object fields.
	 * @param string               $id      The existing object's id, or ''.
	 *
	 * @return array<string, mixed> The saved object, normalised to an array.
	 */
	private function write(array $payload, string $id): array {
		$saved = $this->objectService()->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $this->settingsService->getRegisterSlug(), schema: self::GLPOST_SCHEMA),
				uuid: ($id === '' ? null : $id)
			),
			_rbac: false,
			_multitenancy: false
		);

		return $this->toArray($saved);
	}//end write()
}//end class
