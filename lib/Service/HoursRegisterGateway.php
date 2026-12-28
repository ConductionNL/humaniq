<?php

/**
 * Humaniq HoursRegisterGateway
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The hours-process listeners' one door to OpenRegister: object reads,
 * filtered queries, schema-slug resolution and the org-chain index building
 * the stamping listeners share (hours-process-redesign Decisions 3-5).
 * Extracted so each listener carries only its DECISION logic — the plumbing
 * (lazy container lookups, entity-to-array normalisation, index shapes)
 * lives once, here.
 *
 * Every read/write goes through a CLONED ObjectService: the shared
 * instance's register/schema context is live state of whatever outer save a
 * pre-save listener runs inside, and mutating it mid-save poisons the outer
 * call's post-save phase (the openbuild#75 stale-context lesson).
 *
 * The index builders return the exact shapes
 * `RuleAuditService::buildRelatedContext()` feeds the
 * nl-mss-manager-consistency audit, so {@see OrgResolutionService} resolves
 * identically for the stamp and the audit.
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
 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use Override;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Shared OpenRegister plumbing for the hours-process listeners.
 *
 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
 */
class HoursRegisterGateway implements RecordStoreInterface, OrgLookupInterface {

	use ConvertsRowsToArrays;

	/**
	 * Rows per page of a lookup query (the
	 * AdministrationService findAll-then-filter precedent).
	 *
	 * @var int
	 */
	private const LOOKUP_LIMIT = 500;

	/**
	 * The most pages a read follows (100,000 rows), so a store that ignores
	 * `offset` cannot keep the loop going.
	 *
	 * @var int
	 */
	private const MAX_PAGES = 200;

	/**
	 * The most rows one read returns. A read that returns this many may
	 * have stopped before the end.
	 *
	 * @var int
	 */
	public const MAX_ROWS = (self::LOOKUP_LIMIT * self::MAX_PAGES);

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (lazy OpenRegister lookups).
	 * @param SettingsService $settingsService The humaniq settings (register slug).
	 * @param OrgResolutionService $orgResolution The shared org-chain resolver (the audit's code path).
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly OrgResolutionService $orgResolution,
	) {

	}//end __construct()

	/**
	 * Load one object's payload by uuid, or null when unresolvable. The
	 * entity's uuid is echoed into `id` so index shapes stay uniform. The
	 * whole register is read.
	 *
	 * @param string $uuid   The object uuid.
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed>|null The payload, or null.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-Entries-of-a-submitted-or-approved-timesheet-are-immutable-(REQ-TEC-005)
	 */
	#[Override]
	public function findObjectData(string $uuid, string $schema): ?array {
		return $this->readPayload(uuid: $uuid, scope: ['schema' => $schema, 'asCaller' => false]);
	}//end findObjectData()

	/**
	 * Like findObjectData, but the read runs under the caller's RBAC and
	 * multitenancy, so an object the caller may not see reads as null.
	 *
	 * @param string $uuid   The object uuid.
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed>|null The payload, or null.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-Entries-of-a-submitted-or-approved-timesheet-are-immutable-(REQ-TEC-005)
	 */
	#[Override]
	public function findObjectDataAsCaller(string $uuid, string $schema): ?array {
		return $this->readPayload(uuid: $uuid, scope: ['schema' => $schema, 'asCaller' => true]);
	}//end findObjectDataAsCaller()

	/**
	 * Read one object and return its payload with the uuid echoed into `id`.
	 *
	 * @param string                                $uuid  The object uuid.
	 * @param array{schema: string, asCaller: bool} $scope The schema slug and whether the read is limited to what the caller may see.
	 *
	 * @return array<string, mixed>|null The payload, or null.
	 */
	private function readPayload(string $uuid, array $scope): ?array {
		$entity = $this->readEntity(uuid: $uuid, scope: $scope);
		$data = ($entity === null) ? null : $entity->getObject();
		if (is_array($data) === false) {
			return null;
		}

		return $this->withId(data: $data, id: (string)$entity->getUuid());
	}//end readPayload()

	/**
	 * Find one entity, or null when the lookup fails.
	 *
	 * @param string                                $uuid  The object uuid.
	 * @param array{schema: string, asCaller: bool} $scope The schema slug and whether the read is limited to what the caller may see.
	 *
	 * @return object|null The entity, or null.
	 */
	private function readEntity(string $uuid, array $scope): ?object {
		try {
			return $this->objects()->find(
				id: $uuid,
				options: new ObjectFindOptions(register: $this->settingsService->getRegisterSlug(), schema: $scope['schema']),
				_rbac: $scope['asCaller'],
				_multitenancy: $scope['asCaller']
			);
		} catch (\Throwable $e) {
			return null;
		}
	}//end readEntity()

	/**
	 * Echo the uuid into `id` when the payload has none.
	 *
	 * @param array<string, mixed> $data The payload.
	 * @param string               $id   The entity uuid.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function withId(array $data, string $id): array {
		if ($id !== '' && isset($data['id']) === false) {
			$data['id'] = $id;
		}

		return $data;
	}//end withId()

	/**
	 * Every row of a schema, as arrays, page by page up to MAX_ROWS (the
	 * AssetDialectMigrationService loadAll precedent).
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	#[\Override]
	public function loadAll(string $schema): array {
		return $this->query($schema, []);
	}//end loadAll()

	/**
	 * Rows of a schema matching top-level equality filters. Pushed-down AND
	 * re-checked in PHP — belt and braces against filter-grammar drift.
	 *
	 * With `$asCaller` OpenRegister applies the signed-in caller's access rules
	 * and tenancy to the read, so only rows the caller may see come back;
	 * without it the whole register is read.
	 *
	 * @param string $schema The schema slug.
	 * @param array<string, mixed> $filters Top-level equality filters.
	 * @param bool $asCaller Whether the read is limited to what the caller may see.
	 *
	 * @return array<int, array<string, mixed>> The matching rows.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-humaniq-captures-time-entries-under-a-submit→approve-lifecycle-(REQ-TEC-001)
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-the-hours-surface-shows-the-week-per-person
	 */
	#[\Override]
	public function findFiltered(string $schema, array $filters, bool $asCaller = false): array {
		$matches = [];
		foreach ($this->query($schema, $filters, $asCaller) as $row) {
			if ($this->matchesFilters($row, $filters) === true) {
				$matches[] = $row;
			}
		}

		return $matches;
	}//end findFiltered()

	/**
	 * Create or update one object.
	 *
	 * @param array<string, mixed> $payload The object payload.
	 * @param string $schema The schema slug.
	 * @param string|null $uuid The uuid (null creates).
	 *
	 * @return object The saved ObjectEntity.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-humaniq-captures-time-entries-under-a-submit→approve-lifecycle-(REQ-TEC-001)
	 */
	#[\Override]
	public function save(array $payload, string $schema, ?string $uuid = null): object {
		return $this->objects()->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $this->settingsService->getRegisterSlug(), schema: $schema),
				uuid: $uuid
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()

	/**
	 * Create one object owned by the system rather than by the signed-in
	 * caller, for a write that must not name who caused it (an anonymous
	 * survey answer).
	 *
	 * @param array<string, mixed> $payload The object payload.
	 * @param string $schema The schema slug.
	 *
	 * @return object The saved ObjectEntity.
	 *
	 * @spec openspec/specs/engagement-surveys/spec.md#REQ-SRV-002
	 */
	#[\Override]
	public function createUnowned(array $payload, string $schema): object {
		return $this->objects()->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $this->settingsService->getRegisterSlug(), schema: $schema),
				actor: new SaveActor(unowned: true)
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end createUnowned()

	/**
	 * Delete one object.
	 *
	 * @param string $uuid   The object.
	 * @param string $schema The schema slug.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-001
	 */
	#[\Override]
	public function delete(string $uuid, string $schema): void {
		$this->objects()->deleteObject(
			new ObjectDeletion(
				uuid: $uuid,
				target: new ObjectFindTarget(register: $this->settingsService->getRegisterSlug(), schema: $schema)
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end delete()

	/**
	 * The employee's UNIQUE resolved manager Nextcloud user id on a date, or
	 * null (chain unresolved, or ambiguous — never guessed). The chain
	 * itself is {@see OrgResolutionService} — the exact code path the
	 * nl-mss-manager-consistency audit evaluates, fed with live indexes.
	 *
	 * @param string $employeeId The employee id.
	 * @param string $onDate The reference date, `YYYY-MM-DD`.
	 *
	 * @return string|null The manager's Nextcloud user id, or null.
	 *
	 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	#[\Override]
	public function uniqueManagerUserIdFor(string $employeeId, string $onDate): ?string {
		return $this->orgResolution->uniqueOrNull(
			$this->orgResolution->resolveManagerUserIds(employeeId: $employeeId, onDate: $onDate, indexes: ['assignments' => $this->assignmentsIndexFor($employeeId), 'units' => $this->indexById($this->loadAll('OrgUnit')), 'employees' => $this->indexById($this->loadAll('Employee'))])
		);
	}//end uniqueManagerUserIdFor()

	/**
	 * The employee's UNIQUE resolved cost centre on a date, or null (chain
	 * unresolved, or ambiguous — never guessed).
	 *
	 * @param string $employeeId The employee id.
	 * @param string $onDate The reference date, `YYYY-MM-DD`.
	 *
	 * @return string|null The cost centre, or null.
	 *
	 * @spec openspec/specs/employer-hourly-cost-rate/spec.md#Requirement:-Cost-allocation-references-live-on-the-time-entry-and-are-never-employee-typed
	 */
	#[\Override]
	public function uniqueCostCenterFor(string $employeeId, string $onDate): ?string {
		return $this->orgResolution->uniqueOrNull(
			$this->orgResolution->resolveCostCenters(
				employeeId: $employeeId,
				assignmentsByEmployeeId: $this->assignmentsIndexFor($employeeId),
				unitsById: $this->indexById($this->loadAll('OrgUnit')),
				onDate: $onDate
			)
		);
	}//end uniqueCostCenterFor()

	/**
	 * The employee's OrgAssignment rows, in the shared byEmployeeId shape.
	 *
	 * @param string $employeeId The employee id.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The index.
	 */
	private function assignmentsIndexFor(string $employeeId): array {
		$index = [];
		foreach ($this->loadAll('OrgAssignment') as $assignment) {
			if (trim((string)($assignment['employeeId'] ?? '')) === $employeeId) {
				$index[$employeeId][] = $assignment;
			}
		}

		return $index;
	}//end assignmentsIndexFor()

	/**
	 * The Employee whose `nextcloudUserId` equals the given uid, or null —
	 * the mijn-hr account link (the PayrollController::resolveOwnEmployee()
	 * precedent: findAll-then-filter).
	 *
	 * @param string $uid The Nextcloud user id.
	 *
	 * @return array<string, mixed>|null The Employee payload, or null.
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
	 */
	#[\Override]
	public function findEmployeeByUserId(string $uid): ?array {
		if (trim($uid) === '') {
			return null;
		}

		foreach ($this->loadAll('Employee') as $employee) {
			if (trim((string)($employee['nextcloudUserId'] ?? '')) === $uid) {
				return $employee;
			}
		}

		return null;
	}//end findEmployeeByUserId()

	/**
	 * Key rows by their id.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, array<string, mixed>> The byId index.
	 */
	private function indexById(array $rows): array {
		$index = [];
		foreach ($rows as $row) {
			$id = trim((string)($row['id'] ?? $row['@self']['id'] ?? ''));
			if ($id !== '') {
				$index[$id] = $row;
			}
		}

		return $index;
	}//end indexById()

	/**
	 * Resolve a schema id to its slug via OpenRegister's SchemaMapper
	 * (defence in depth under the subscription-level schema filter — the
	 * TimesheetApprovalListener precedent).
	 *
	 * @param string $schemaId The schema id/uuid carried by an object.
	 *
	 * @return string The slug, or '' when unresolvable.
	 *
	 * @spec exclude cross-cutting OpenRegister plumbing (schema-slug resolution, the TimesheetApprovalListener precedent) shared by every hours-process listener; no single requirement owns it
	 */
	#[\Override]
	public function resolveSchemaSlug(string $schemaId): string {
		if ($schemaId === '') {
			return '';
		}

		try {
			$schemaMapper = $this->container->get('OCA\OpenRegister\Db\SchemaMapper');
			return (string)$schemaMapper->find($schemaId)->getSlug();
		} catch (\Throwable $e) {
			return '';
		}
	}//end resolveSchemaSlug()

	/**
	 * Run one findAll against a schema.
	 *
	 * @param string $schema The schema slug.
	 * @param array<string, mixed> $filters Optional pushed-down filters.
	 * @param bool $asCaller Whether OpenRegister applies the caller's access and tenancy (false reads the whole register).
	 *
	 * @return array<int, array<string, mixed>> The rows, as arrays.
	 */
	private function query(string $schema, array $filters, bool $asCaller = false): array {
		$config = ['limit' => self::LOOKUP_LIMIT];
		if ($filters !== []) {
			$config['filters'] = $filters;
		}

		$out = [];
		$offset = 0;
		do {
			$config['offset'] = $offset;
			$rows = $this->findPage(schema: $schema, config: $config, asCaller: $asCaller);
			$pageSize = count($rows);
			foreach ($this->nonEmptyRows(rows: $rows) as $data) {
				$out[] = $data;
			}

			$offset += self::LOOKUP_LIMIT;
		} while ($pageSize === self::LOOKUP_LIMIT && $offset < self::MAX_ROWS);

		return $out;
	}//end query()

	/**
	 * Fetch one page of rows of a schema.
	 *
	 * @param string $schema The schema slug.
	 * @param array<string, mixed> $config The findAll config, offset included.
	 * @param bool $asCaller Whether OpenRegister applies the caller's access and tenancy.
	 *
	 * @return array<int|string, mixed> The raw rows, empty when the answer is not a list.
	 */
	private function findPage(string $schema, array $config, bool $asCaller): array {
		$rows = $this->objects()
			->setRegister($this->settingsService->getRegisterSlug())
			->setSchema($schema)
			->findAll($config, $asCaller, $asCaller);

		return (is_array($rows) === true ? $rows : []);
	}//end findPage()

	/**
	 * The rows that convert to a non-empty array.
	 *
	 * @param array<int|string, mixed> $rows The raw rows.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function nonEmptyRows(array $rows): array {
		$out = [];
		foreach ($rows as $row) {
			$data = $this->toArray($row);
			if ($data !== []) {
				$out[] = $data;
			}
		}

		return $out;
	}//end nonEmptyRows()

	/**
	 * Whether a row satisfies every top-level equality filter.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return bool True on a full match.
	 */
	private function matchesFilters(array $row, array $filters): bool {
		foreach ($filters as $key => $value) {
			if (trim((string)($row[$key] ?? '')) !== trim((string)$value)) {
				return false;
			}
		}

		return true;
	}//end matchesFilters()

	/**
	 * A CLONED OpenRegister ObjectService — never the shared instance.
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
