<?php

/**
 * Humaniq TimesheetAggregationService
 *
 * The ONE recompute of a Timesheet's aggregates from its TimeEntry rows
 * (hours-process-redesign Decision 3, REQ-TEC-004): `hours` (sum, 2
 * decimals), `entryCount`, and the denormalized event-contract aggregates —
 * `projectId`/`costCenter` carry the single shared value when every entry
 * agrees and null otherwise; `billable` is true iff every entry (of at least
 * one) is billable. Recompute-from-truth, never increment, so a re-run over
 * unchanged entries is a byte-identical no-op.
 *
 * Shared on purpose: TimesheetAggregateListener invokes it on every entry
 * write and the MigrateHoursProcess repair step invokes it directly, so
 * migration and runtime can never produce different totals (Decision 9).
 * The persisting write runs under the request-scoped
 * {@see InternalWriteMarker}, under which TimesheetProcessStampListener lets
 * the aggregates through while still keeping process fields inert.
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
 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\TimesheetAggregationServiceInterface;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Override;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Recomputes and persists a Timesheet's aggregates from its entries.
 *
 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
 */
class TimesheetAggregationService implements TimesheetAggregationServiceInterface {

	use ConvertsRowsToArrays;

	/**
	 * Upper bound for the entries query (dev-stage volumes).
	 *
	 * @var int
	 */
	private const LOOKUP_LIMIT = 2000;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (lazy OpenRegister lookup).
	 * @param InternalWriteMarker $marker The request-scoped internal-writer marker.
	 * @param SettingsService $settingsService The humaniq settings (register slug).
	 * @param TimeActivityCatalog|null $activities The activity kinds; without it every
	 *  entry is classified by its project alone.
	 * @param TimesheetWeekService|null $weekService The absence lines; without it
	 *  absenceHours is left as stored.
	 *
	 * @spec openspec/specs/time-activities/spec.md#requirement-leave-and-sickness-shall-show-on-the-weekly-timesheet-from-their-own-records-req-tac-002
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly InternalWriteMarker $marker,
		private readonly SettingsService $settingsService,
		private readonly ?TimeActivityCatalog $activities = null,
		private readonly ?TimesheetWeekService $weekService = null,
	) {

	}//end __construct()

	/**
	 * Recompute one timesheet's aggregates from its entries and persist them
	 * when they differ from the stored values.
	 *
	 * @param string $timesheetId The timesheet uuid.
	 *
	 * @return array<string, mixed>|null The recomputed aggregate values, or
	 *                                   null when the timesheet is gone.
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
	 */
	#[Override]
	public function recomputeForTimesheet(string $timesheetId): ?array {
		$timesheetId = trim($timesheetId);
		if ($timesheetId === '') {
			return null;
		}

		$stored = $this->findTimesheet($timesheetId);
		if ($stored === null) {
			// A dangling timesheetId on an entry — nothing to maintain.
			return null;
		}

		$aggregates = $this->aggregatesFor(stored: $stored, timesheetId: $timesheetId);
		if ($this->isUnchanged(stored: $stored, aggregates: $aggregates) === false) {
			// Recompute-from-truth is idempotent by construction — an unchanged
			// timesheet skips the write rather than trusting a downstream no-op diff.
			$this->saveTimesheet(timesheetId: $timesheetId, payload: array_merge($this->stripSelf($stored), $aggregates));
		}

		return $aggregates;
	}//end recomputeForTimesheet()

	/**
	 * The timesheet's aggregates recomputed from its entries.
	 *
	 * @param array<string, mixed> $stored      The stored timesheet.
	 * @param string               $timesheetId The timesheet uuid.
	 *
	 * @return array<string, mixed>
	 */
	private function aggregatesFor(array $stored, string $timesheetId): array {
		$entries    = $this->findEntries($timesheetId);
		$aggregates = $this->computeAggregates($entries, ($this->activities?->kindsByCode() ?? []));
		if ($this->weekService !== null) {
			$aggregates['absenceHours'] = $this->absenceHoursOf($stored, $entries);
		}

		return $aggregates;
	}//end aggregatesFor()

	/**
	 * Whether every aggregate already holds its stored value.
	 *
	 * @param array<string, mixed> $stored     The stored timesheet.
	 * @param array<string, mixed> $aggregates The recomputed aggregates.
	 *
	 * @return bool
	 */
	private function isUnchanged(array $stored, array $aggregates): bool {
		foreach ($aggregates as $field => $value) {
			if (($stored[$field] ?? null) !== $value) {
				return false;
			}
		}

		return true;
	}//end isUnchanged()

	/**
	 * Save the timesheet as humaniq's own write.
	 *
	 * @param string               $timesheetId The timesheet uuid.
	 * @param array<string, mixed> $payload     The timesheet to save.
	 *
	 * @return void
	 */
	private function saveTimesheet(string $timesheetId, array $payload): void {
		$target = new ObjectFindTarget(register: $this->settingsService->getRegisterSlug(), schema: 'Timesheet');
		$this->marker->runInternal(function () use ($payload, $timesheetId, $target): void {
			$this->objects()->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(target: $target, uuid: $timesheetId),
				_rbac: false,
				_multitenancy: false
			);
		});
	}//end saveTimesheet()

	/**
	 * The pure aggregate computation over a set of entry payloads.
	 *
	 * Public so the unit tests assert the recomputed VALUES (sum,
	 * homogeneous-vs-null, all-billable) — not merely that a write occurred.
	 *
	 * Hours split by kind (project and non-project) follow the entry's
	 * activity, or, without one, whether it names a project
	 * ({@see EntryKind}). An entry of an absence
	 * activity counts in neither: absence comes from its own records.
	 *
	 * @param array<int, array<string, mixed>> $entries The TimeEntry payloads.
	 * @param array<string, string> $activityKinds Kind by activity code.
	 *
	 * @return array<string, mixed> hours, overtimeHours, entryCount, projectId, costCenter, billable, projectHours, nonProjectHours.
	 *
	 * @spec openspec/specs/time-activities/spec.md#requirement-leave-and-sickness-shall-show-on-the-weekly-timesheet-from-their-own-records-req-tac-002
	 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-002
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
	 */
	public function computeAggregates(array $entries, array $activityKinds = []): array {
		$totals = $this->entryTotals(entries: $entries, activityKinds: $activityKinds);
		$byKind = $totals['byKind'];
		$billable = (count($entries) > 0);
		$projects = [];
		$costCenters = [];

		foreach ($entries as $entry) {
			if ((bool)($entry['billable'] ?? false) === false) {
				$billable = false;
			}

			$projects[] = trim((string)($entry['projectId'] ?? ''));
			$costCenters[] = trim((string)($entry['costCenter'] ?? ''));
		}

		return [
			'hours' => round($totals['hours'], 2),
			'overtimeHours' => round($totals['overtimeHours'], 2),
			'entryCount' => count($entries),
			'projectId' => $this->homogeneousOrNull($projects),
			'costCenter' => $this->homogeneousOrNull($costCenters),
			'billable' => $billable,
			'projectHours' => round($byKind[TimeActivityCatalog::KIND_PROJECT], 2),
			'nonProjectHours' => round($byKind[TimeActivityCatalog::KIND_NON_PROJECT], 2),
		];
	}//end computeAggregates()

	/**
	 * Total, overtime and per-activity-kind hours of the entries.
	 *
	 * @param array<int, array<string, mixed>> $entries       The entries.
	 * @param array<string, string>            $activityKinds Activity id to kind.
	 *
	 * @return array{hours: float, overtimeHours: float, byKind: array<string, float>}
	 *
	 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-002
	 */
	private function entryTotals(array $entries, array $activityKinds): array {
		$hours = 0.0;
		$overtimeHours = 0.0;
		$byKind = [TimeActivityCatalog::KIND_PROJECT => 0.0, TimeActivityCatalog::KIND_NON_PROJECT => 0.0, TimeActivityCatalog::KIND_ABSENCE => 0.0];
		$entryKind = new EntryKind(kinds: $activityKinds);

		foreach ($entries as $entry) {
			$entryHours = (float)($entry['hours'] ?? 0);
			$hours += $entryHours;
			$kind = $entryKind->kindOf(entry: $entry);
			$byKind[$kind] = ($byKind[$kind] + $entryHours);
			if (($entry['overtime'] ?? false) === true) {
				$overtimeHours += $entryHours;
			}
		}

		return ['hours' => $hours, 'overtimeHours' => $overtimeHours, 'byKind' => $byKind];
	}//end entryTotals()

	/**
	 * The absence hours of the timesheet's period, or the stored value when
	 * the absence records cannot be read: a display total must not stop the
	 * hours aggregates from being kept.
	 *
	 * @param array<string, mixed>             $timesheet The stored Timesheet.
	 * @param array<int, array<string, mixed>> $entries   Its entries.
	 *
	 * @return float The absence hours.
	 *
	 * @spec openspec/specs/time-activities/spec.md#requirement-leave-and-sickness-shall-show-on-the-weekly-timesheet-from-their-own-records-req-tac-002
	 */
	private function absenceHoursOf(array $timesheet, array $entries): float {
		try {
			return $this->weekService->absenceHoursFor($timesheet, $entries);
		} catch (\Throwable $e) {
			return (float)($timesheet['absenceHours'] ?? 0.0);
		}
	}//end absenceHoursOf()

	/**
	 * The single value every entry shares, or null (mixed, empty, or no
	 * entries) — the REQ-TEC-003 aggregate semantics.
	 *
	 * @param array<int, string> $values One (trimmed) value per entry.
	 *
	 * @return string|null The homogeneous value, or null.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-The-event-carries-what-a-finance-consumer-needs-(REQ-TEC-003)
	 */
	private function homogeneousOrNull(array $values): ?string {
		$distinct = array_values(array_unique($values));
		if (count($distinct) !== 1 || $distinct[0] === '') {
			return null;
		}

		return $distinct[0];
	}//end homogeneousOrNull()

	/**
	 * The TimeEntry payloads referencing a timesheet. Pushed-down filter,
	 * re-checked in PHP (belt and braces against filter-grammar drift).
	 *
	 * @param string $timesheetId The timesheet uuid.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function findEntries(string $timesheetId): array {
		$rows = $this->objects()
			->setRegister($this->settingsService->getRegisterSlug())
			->setSchema('TimeEntry')
			->findAll(['limit' => self::LOOKUP_LIMIT, 'filters' => ['timesheetId' => $timesheetId]], false, false);

		$entries = [];
		foreach ((is_array($rows) === true ? $rows : []) as $row) {
			$entry = $this->toArray($row);
			if (trim((string)($entry['timesheetId'] ?? '')) === $timesheetId) {
				$entries[] = $entry;
			}
		}

		return $entries;
	}//end findEntries()

	/**
	 * Load the timesheet's stored payload, or null when it is gone.
	 *
	 * @param string $timesheetId The timesheet uuid.
	 *
	 * @return array<string, mixed>|null The payload, or null.
	 */
	private function findTimesheet(string $timesheetId): ?array {
		try {
			$entity = $this->objects()->find(
				id: $timesheetId,
				options: new ObjectFindOptions(
					register: $this->settingsService->getRegisterSlug(),
					schema: 'Timesheet'
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		$data = $entity->getObject();

		return is_array($data) === true ? $data : null;
	}//end findTimesheet()

	/**
	 * Drop the read-model `@self` envelope before writing back (the
	 * AssetDialectMigrationService stripSelf precedent).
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
	 * register/schema context may belong to an outer save in progress (this
	 * service runs from a post-save listener and from the repair step).
	 *
	 * @return object The cloned ObjectService.
	 */
	private function objects(): object {
		// ADR-083: establish availability before reaching. class_exists()
		// answers the same question the container would otherwise have
		// answered fatally (the AssetDialectMigrationService precedent).
		if (class_exists('OCA\OpenRegister\Service\ObjectService') === false) {
			throw new RuntimeException(
				'humaniq requires the OpenRegister app, which is not installed on this instance.'
			);
		}

		$service = $this->container->get('OCA\OpenRegister\Service\ObjectService');

		return clone $service;
	}//end objects()

}//end class
