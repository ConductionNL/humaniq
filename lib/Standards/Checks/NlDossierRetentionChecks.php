<?php

/**
 * NL Dossier Retention Checks
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * hrmq#99 hole #2 (consume-not-rebuild correction): nothing in this
 * corpus previously flagged the OPPOSITE direction from every existing
 * bewaarplicht-floor check (`nl-id-bewaarplicht-5jaar` and siblings check
 * that a retention field is populated FAR ENOUGH in the future -- has the
 * record not been destroyed too early). Nothing checked whether a record is
 * still present PAST its own retention ceiling -- the AVG art. 5 lid 1 sub e
 * storage-limitation direction ("this should probably be gone by now").
 *
 * `nl-bewaartermijn-verstreken` reads OpenRegister's own computed
 * `retention.archiefactiedatum` (`RetentionService::applyArchivalMetadata()`/
 * `calculateArchiefactiedatum()`, populated automatically on save for any
 * schema with an `archive` config) -- NEVER a bespoke humaniq field. This is
 * deliberately the SAME ceiling `Archival\DestructionService
 * ::findEligibleObjects()` already reads to list destruction candidates; this
 * check surfaces the fact at audit time (`occ humaniq:rules:audit`), it does
 * not act on it. Acting on it is `RetentionExpiryJob`'s job
 * (compliance-retention-expiry): off by default, it releases humaniq's lapsed
 * floor holds and marks the record for OpenRegister's destruction list.
 *
 * Scoped to the payroll/loonadministratie schema family (the same set the
 * now-deleted `AvgDsrRetentionClassifier` covered) plus `GeneratedDocument`
 * (hrmq#99 hole #1 -- a generated PDF that inherited a legal hold from its
 * source carries no expiry date on the hold itself, so it is naturally
 * vacuous here until/unless a future change gives `GeneratedDocument` its
 * own `archive` config).
 *
 * Converted to the table-backed check form (rules-onto-or-decision-tables,
 * next conversion wave): `nl-bewaartermijn-verstreken`, on every schema it covers, declared as an OpenRegister decision table via
 * the ProvidesTables capability. The derivations stay here; the shared
 * Dmn\DecisionTableEvaluator decides. The closure predicate remains
 * available as legacyChecks() -- the parity oracle, NOT registered in the
 * engine -- until staged retirement (REQ-RULE-009).
 *
 * @category Standards
 * @package  OCA\Humaniq\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards\Checks;

use DateTimeImmutable;
use Override;

/**
 * Storage-limitation-ceiling check: an object still present past its own
 * OpenRegister-computed `retention.archiefactiedatum`.
 *
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
 */
final class NlDossierRetentionChecks implements CheckProvider, ProvidesTables {

	use BuildsSatisfiedTables;

	/**
	 * The payroll/loonadministratie schema family this check applies to,
	 * plus `GeneratedDocument` (hrmq#99 hole #1). Mirrors the deleted
	 * `AvgDsrRetentionClassifier::PAYROLL_FAMILY_SCHEMAS` scope.
	 *
	 * @var array<int, string>
	 */
	private const SCOPED_SCHEMAS = [
		'Payslip',
		'PayrollRun',
		'LoonaangifteFiling',
		'PayrollMutationReport',
		'WkrDeclaration',
		'WkrAssessment',
		'PensionFiling',
		'HrGeneratedDocument',
	];

	/**
	 * {@inheritDoc}
	 *
	 * Empty: the check this provider owns is table-declared (see tables()).
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	#[Override]
	public static function checks(): array {
		return [];

	}//end checks()

	/**
	 * {@inheritDoc}
	 *
	 * `nl-bewaartermijn-verstreken` as derivation + FIRST-hit decision table on
	 * each of its three shapes: an OpenRegister retention ceiling (payroll
	 * family), an Employee's two document-retention dates, and a closed
	 * employee relations case's own retention date. A ceiling that cannot be
	 * read derives null and passes, as before.
	 *
	 * @return array<string, array<string, array{derive: callable, table: array<string, mixed>}>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
	 */
	#[Override]
	public static function tables(): array {
		$ceilingTable = [
			'derive' => static fn (array $object): ?array => self::ceilingInputs($object),
			'table' => self::satisfiedTable(
				[['name' => 'destroyed', 'type' => 'boolean'], ['name' => 'ceilingPassed', 'type' => 'boolean']],
				[['id' => 'kept-past-ceiling', 'inputEntries' => ['false', 'true'], 'outputEntries' => [false]]]
			),
		];

		$tables = [];
		foreach (self::SCOPED_SCHEMAS as $schema) {
			$tables[$schema] = ['nl-bewaartermijn-verstreken' => $ceilingTable];
		}

		$tables['Employee'] = ['nl-bewaartermijn-verstreken' => self::employeeTable()];

		$tables['EmployeeRelationsCase'] = ['nl-bewaartermijn-verstreken' => self::relationsCaseTable()];

		return $tables;

	}//end tables()

	/**
	 * The retention-ceiling table of the Employee schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function employeeTable(): array {
		return [
			'derive' => static fn (array $object): array => [
				'identityDocumentHeldPast' => self::heldPastCeiling($object, 'identityDocumentVerified', 'identityDocumentRetainedUntil'),
				'verklaringHeldPast' => self::heldPastCeiling($object, 'loonheffingenVerklaringOnFile', 'loonheffingenVerklaringRetainedUntil'),
			],
			'table' => self::satisfiedTable(
				[['name' => 'identityDocumentHeldPast', 'type' => 'boolean'], ['name' => 'verklaringHeldPast', 'type' => 'boolean']],
				[
					['id' => 'identity-document-past-ceiling', 'inputEntries' => ['true', '-'], 'outputEntries' => [false]],
					['id' => 'verklaring-past-ceiling', 'inputEntries' => ['-', 'true'], 'outputEntries' => [false]],
				]
			),
		];
	}//end employeeTable()

	/**
	 * The retention table of an employee relations case.
	 *
	 * @return array<string, mixed>
	 */
	private static function relationsCaseTable(): array {
		return [
			'derive' => static fn (array $object): ?array => self::relationsCaseInputs($object),
			'table' => self::satisfiedTable(
				[['name' => 'closed', 'type' => 'boolean'], ['name' => 'retentionPassed', 'type' => 'boolean']],
				[['id' => 'closed-case-past-retention', 'inputEntries' => ['true', 'true'], 'outputEntries' => [false]]]
			),
		];
	}//end relationsCaseTable()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
	 */
	#[Override]
	public static function seedSpec(): array {
		return [];
	}//end seedSpec()

	/**
	 * Vacuous when no `retention.archiefactiedatum` is populated, or when
	 * the object's `archiefstatus` is already `vernietigd` (properly
	 * destroyed -- not "still present"). Violates when a populated
	 * `archiefactiedatum` date is before today and the object is not
	 * `vernietigd`.
	 *
	 * @param array<string, mixed> $object The object (as `RuleAuditService` passes it -- `@self.retention` carries OpenRegister's archival metadata).
	 *
	 * @return bool
	 */
	private static function notPastCeiling(array $object): bool {
		$self = (array)($object['@self'] ?? []);
		$retention = (array)($self['retention'] ?? []);

		$archiefstatus = (string)($retention['archiefstatus'] ?? '');
		if ($archiefstatus === 'vernietigd') {
			return true;
		}

		$archiefactiedatum = trim((string)($retention['archiefactiedatum'] ?? ''));
		if ($archiefactiedatum === '') {
			return true;
		}

		$ceiling = strtotime($archiefactiedatum);
		if ($ceiling === false) {
			return true;
		}

		return $ceiling >= (new DateTimeImmutable('today'))->getTimestamp();
	}//end notPastCeiling()

	/**
	 * The `Employee` ceiling: a retention period that has EXPIRED while the
	 * document is still on file.
	 *
	 * This is the opposite end of the same clock as
	 * `nl-id-bewaarplicht-5jaar` and
	 * `nl-loonbelastingverklaring-bewaarplicht-5jaar`, which fail when a
	 * document is kept for too SHORT a time. AVG storage limitation
	 * (art. 5(1)(e)) says a bewaarplicht is also a bewaartermijn: once it
	 * lapses, continuing to hold the copy needs its own justification.
	 *
	 * @param array<string, mixed> $object The Employee.
	 *
	 * @return bool True when neither document is past its recorded ceiling.
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
	 */
	private static function employeeDocumentsNotPastCeiling(array $object): bool {
		return self::heldPastCeiling($object, 'identityDocumentVerified', 'identityDocumentRetainedUntil') === false
			&& self::heldPastCeiling($object, 'loonheffingenVerklaringOnFile', 'loonheffingenVerklaringRetainedUntil') === false;
	}//end employeeDocumentsNotPastCeiling()

	/**
	 * A closed relations case must not be kept past its `retainedUntil`.
	 * Vacuous while the case is open, without a date, or on an unparseable one.
	 *
	 * @param array<string, mixed> $object The EmployeeRelationsCase.
	 *
	 * @return bool True when the case is not past its retention date.
	 *
	 * @spec openspec/specs/employee-relations-cases/spec.md#REQ-ERC-003
	 */
	private static function relationsCaseNotPastRetention(array $object): bool {
		if (($object['status'] ?? '') !== 'afgesloten') {
			return true;
		}

		$ceiling = strtotime(trim((string)($object['retainedUntil'] ?? '')));
		if ($ceiling === false) {
			return true;
		}

		return $ceiling >= (new DateTimeImmutable('today'))->getTimestamp();
	}//end relationsCaseNotPastRetention()

	/**
	 * True when one document is still held AND its recorded retention date has
	 * passed.
	 *
	 * Vacuous in both directions: a document not on file has nothing to destroy,
	 * and one with no recorded retention date has no ceiling to breach. Only a
	 * document that is BOTH held and past its date is a finding, which keeps an
	 * unpopulated field from reading as a violation.
	 *
	 * @param array<string, mixed> $object The Employee.
	 * @param string $heldKey Boolean field saying the document is on file.
	 * @param string $untilKey Date field carrying its retention ceiling.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
	 */
	private static function heldPastCeiling(array $object, string $heldKey, string $untilKey): bool {
		if ((bool)($object[$heldKey] ?? false) !== true) {
			return false;
		}

		$until = trim((string)($object[$untilKey] ?? ''));
		if ($until === '') {
			return false;
		}

		$ceiling = strtotime($until);
		if ($ceiling === false) {
			return false;
		}

		return $ceiling < (new DateTimeImmutable('today'))->getTimestamp();
	}//end heldPastCeiling()

	/**
	 * The ceiling table's inputs from the object's `@self.retention`, or null
	 * when its archive action date is empty or cannot be read.
	 *
	 * @param array<string, mixed> $object The scoped object.
	 *
	 * @return array{destroyed: bool, ceilingPassed: bool}|null
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-008
	 */
	private static function ceilingInputs(array $object): ?array {
		$retention = (array)(((array)($object['@self'] ?? []))['retention'] ?? []);
		$archiefactiedatum = trim((string)($retention['archiefactiedatum'] ?? ''));
		$ceiling = ($archiefactiedatum === '') ? false : strtotime($archiefactiedatum);
		if ($ceiling === false) {
			return null;
		}

		return [
			'destroyed' => ((string)($retention['archiefstatus'] ?? '') === 'vernietigd'),
			'ceilingPassed' => ($ceiling < (new DateTimeImmutable('today'))->getTimestamp()),
		];

	}//end ceilingInputs()

	/**
	 * The relations-case table's inputs, or null when its retention date
	 * cannot be read.
	 *
	 * @param array<string, mixed> $object The EmployeeRelationsCase.
	 *
	 * @return array{closed: bool, retentionPassed: bool}|null
	 *
	 * @spec openspec/specs/employee-relations-cases/spec.md#REQ-ERC-003
	 */
	private static function relationsCaseInputs(array $object): ?array {
		$ceiling = strtotime(trim((string)($object['retainedUntil'] ?? '')));
		if ($ceiling === false) {
			return null;
		}

		return [
			'closed' => (($object['status'] ?? '') === 'afgesloten'),
			'retentionPassed' => ($ceiling < (new DateTimeImmutable('today'))->getTimestamp()),
		];

	}//end relationsCaseInputs()

	/**
	 * The retention closures from before the tables, one per shape, held as
	 * the oracle NlDossierRetentionTableParityTest compares with. Never
	 * registered; removed after the OpenRegister audit run confirms them.
	 *
	 * @return array<string, array<string, callable>>
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-009
	 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-005
	 */
	public static function legacyChecks(): array {
		$checks = [];
		foreach (self::SCOPED_SCHEMAS as $schema) {
			$checks[$schema] = [
				'nl-bewaartermijn-verstreken' => static fn (array $object): bool => self::notPastCeiling($object),
			];
		}

		// Employee is scoped differently from the payroll family above. It carries no
		// OpenRegister `@self.retention` ceiling of its own; its two document-retention
		// dates ARE the ceiling, and each is the far end of a bewaarplicht rather than
		// an archive action date. Passing an Employee through notPastCeiling() would
		// therefore read every one of them as vacuous.
		$checks['Employee'] = [
			'nl-bewaartermijn-verstreken' => static fn (array $object): bool => self::employeeDocumentsNotPastCeiling($object),
		];

		// people-employee-relations-cases D3: a closed employee relations case
		// carries its own retention date (two years after closing by default).
		$checks['EmployeeRelationsCase'] = [
			'nl-bewaartermijn-verstreken' => static fn (array $object): bool => self::relationsCaseNotPastRetention($object),
		];

		return $checks;
	}//end legacyChecks()

}//end class
