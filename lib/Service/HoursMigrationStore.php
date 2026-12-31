<?php

/**
 * Humaniq Hours Migration Store
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The reads and writes behind the hours-process migration: every row of a
 * schema, page by page, the identity caches written back onto a timesheet, and
 * the one `origin: "migration"` time entry a legacy timesheet gets. The
 * migration step keeps the decisions; this class holds what touches
 * OpenRegister.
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
 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Support\KeepsReadableRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads rows and writes migrated timesheets and entries through OpenRegister.
 *
 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
 */
final class HoursMigrationStore {

	use KeepsReadableRows;

	/**
	 * Upper bound for lookup queries (dev-stage volumes).
	 *
	 * @var int
	 */
	private const LOOKUP_LIMIT = 2000;

	/**
	 * Safety stop for the paged loads (pages, not rows).
	 *
	 * @var int
	 */
	private const MAX_PAGES = 1000;

	/**
	 * @param ContainerInterface $container The DI container (lazy OpenRegister lookup).
	 * @param InternalWriteMarker $marker The request-scoped internal-writer marker.
	 * @param SettingsService $settingsService The humaniq settings (register slug).
	 * @param LoggerInterface $logger The logger.
	 * @param MigrationEntryIdentity $entryIdentity The deterministic migration-entry uuid.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly InternalWriteMarker $marker,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly MigrationEntryIdentity $entryIdentity = new MigrationEntryIdentity(),
	) {

	}//end __construct()

	/**
	 * Write a timesheet back with its resolved identity caches.
	 *
	 * @param array<string, mixed> $timesheet The timesheet as read.
	 * @param array<string, mixed> $caches The resolved identity caches.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
	 */
	public function saveTimesheet(array $timesheet, array $caches): void {
		$timesheetId = trim((string)($timesheet['id'] ?? $timesheet['@self']['id'] ?? ''));
		$payload = array_merge($this->stripSelf($timesheet), $caches);
		$this->save(object: $payload, options: $this->optionsFor(schema: 'Timesheet', uuid: $timesheetId));
	}//end saveTimesheet()

	/**
	 * Create the one `origin: "migration"` entry for a legacy timesheet.
	 *
	 * A deterministic uuid, derived from the entry's timesheetId, makes the save
	 * an upsert: a re-run overwrites the entry it created before instead of
	 * adding another one.
	 *
	 * @param array<string, mixed> $entry The entry payload, as built by entryOf().
	 *
	 * @return void
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
	 */
	public function saveMigrationEntry(array $entry): void {
		$uuid = $this->entryIdentity->uuidFor((string)($entry['timesheetId'] ?? ''));
		$this->save(object: $entry, options: $this->optionsFor(schema: 'TimeEntry', uuid: $uuid));
	}//end saveMigrationEntry()

	/**
	 * Save one object as an internal write, outside RBAC and multitenancy.
	 *
	 * @param array<string, mixed> $object The payload.
	 * @param ObjectSaveOptions $options Where and under which uuid to save it.
	 *
	 * @return void
	 */
	private function save(array $object, ObjectSaveOptions $options): void {
		$this->marker->runInternal(function () use ($object, $options): void {
			$this->objects()->saveObject(object: $object, options: $options, _rbac: false, _multitenancy: false);
		});
	}//end save()

	/**
	 * Save options for a schema in the humaniq register under a given uuid.
	 *
	 * @param string $schema The schema slug.
	 * @param string $uuid The object uuid.
	 *
	 * @return ObjectSaveOptions
	 */
	private function optionsFor(string $schema, string $uuid): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $this->settingsService->getRegisterSlug(), schema: $schema),
			uuid: $uuid
		);
	}//end optionsFor()

	/**
	 * Load EVERY row of a schema as arrays, page by page. One capped page is
	 * not enough: the entry-count guard must see every TimeEntry, or it
	 * re-creates entries for timesheets whose entries fell outside the page.
	 *
	 * @param string $schema The schema slug.
	 * @param bool $complete Set to false when a page could not be read.
	 *
	 * @param-out bool $complete
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
	 */
	public function loadAll(string $schema, bool &$complete = true): array {
		$complete = true;
		$all = [];
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			try {
				$rows = $this->objects()
					->setRegister($this->settingsService->getRegisterSlug())
					->setSchema($schema)
					->findAll(['limit' => self::LOOKUP_LIMIT, 'offset' => ($page * self::LOOKUP_LIMIT)], false, false);
			} catch (\Throwable $e) {
				$this->logger->warning('humaniq: MigrateHoursProcess could not load ' . $schema . ': ' . $e->getMessage());
				$complete = false;
				return $all;
			}

			$batch = (array)$rows;
			array_push($all, ...$this->normaliseRows($batch));
			if (count($batch) < self::LOOKUP_LIMIT) {
				break;
			}
		}

		return $all;
	}//end loadAll()

	/**
	 * The `origin: "migration"` entry payload for a legacy timesheet.
	 *
	 * @param string $timesheetId The timesheet uuid.
	 * @param array<string, mixed> $timesheet The timesheet payload.
	 * @param int $startedAt The period's UTC start timestamp.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
	 */
	public function entryOf(string $timesheetId, array $timesheet, int $startedAt): array {
		$hours = (float)($timesheet['hours'] ?? 0);
		$endedAt = ($startedAt + (int)round($hours * 3600));

		$entry = [
			'timesheetId' => $timesheetId,
			'startedAt' => gmdate('Y-m-d\TH:i:s\Z', $startedAt),
			'endedAt' => gmdate('Y-m-d\TH:i:s\Z', $endedAt),
			'breakMinutes' => 0,
			'hours' => round($hours, 2),
			'description' => (string)($timesheet['description'] ?? ''),
			'projectId' => $this->nullableTrim($timesheet['projectId'] ?? null),
			'costCenter' => $this->nullableTrim($timesheet['costCenter'] ?? null),
			'billable' => (bool)($timesheet['billable'] ?? false),
			'userId' => $this->nullableTrim($timesheet['userId'] ?? null),
			'administrationId' => $this->nullableTrim($timesheet['administrationId'] ?? null),
			'origin' => MigrationEntryIdentity::ORIGIN,
		];

		// The synthetic entry inherits the timesheet's employee link verbatim —
		// it is the SAME person's hours, and `TimeEntry.employeeId` is
		// `$ref: Employee` + `format: uuid`, so the value carried over is the
		// target's uuid. A legacy timesheet with no employee link contributes no
		// key at all rather than an empty string: `employeeId` is deliberately
		// absent from TimeEntry's `required` list (the stamp listener resolves it
		// after validation), so omitting it is legal, whereas writing "" would be
		// a uuid-format violation that fails the whole migration write.
		$employeeId = trim((string)($timesheet['employeeId'] ?? ''));
		if ($employeeId !== '') {
			$entry['employeeId'] = $employeeId;
		}

		return $entry;
	}//end entryOf()

	/**
	 * Drop the read-model `@self` envelope before writing back.
	 *
	 * @param array<string, mixed> $row The row as read.
	 *
	 * @return array<string, mixed> The writable payload.
	 */
	private function stripSelf(array $row): array {
		unset($row['@self']);

		return $row;
	}//end stripSelf()

	/**
	 * A CLONED OpenRegister ObjectService — never the shared instance, whose
	 * register/schema context may be someone else's live state.
	 *
	 * @return object The cloned ObjectService.
	 *
	 * @throws \RuntimeException When OpenRegister is not installed.
	 */
	private function objects(): object {
		if (class_exists('OCA\OpenRegister\Service\ObjectService') === false) {
			throw new \RuntimeException('humaniq: OpenRegister is not available for the hours migration');
		}

		$service = $this->container->get('OCA\OpenRegister\Service\ObjectService');

		return clone $service;
	}//end objects()

	/**
	 * Trim to a non-empty string or null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null The trimmed value, or null.
	 */
	private function nullableTrim(mixed $value): ?string {
		$trimmed = trim((string)($value ?? ''));

		return $trimmed === '' ? null : $trimmed;
	}//end nullableTrim()
}//end class
