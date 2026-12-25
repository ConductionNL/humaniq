<?php
/**
 * Humaniq Migration Entry Identity
 *
 * The one deterministic uuid of the `origin: "migration"` time entry that
 * MigrateHoursProcess synthesizes for a legacy timesheet: a UUIDv5 over the
 * timesheet uuid. Saving with this uuid is an upsert, so a second run of the
 * repair step overwrites the entry the first run created instead of adding
 * another one.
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Deterministic identity of a timesheet's migration entry.
 *
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-004
 */
class MigrationEntryIdentity {

	/**
	 * The UUIDv5 namespace of humaniq migration entries (fixed forever:
	 * changing it would make a re-run miss every entry created before).
	 *
	 * @var string
	 */
	public const NAMESPACE_UUID = '6f1c2b0e-8a4d-5c3e-9b7a-1d2e3f405162';

	/**
	 * The origin marker every synthesized entry carries.
	 *
	 * @var string
	 */
	public const ORIGIN = 'migration';

	/**
	 * The migration entry's uuid for a timesheet.
	 *
	 * @param string $timesheetId The timesheet uuid.
	 *
	 * @return string The RFC 4122 version-5 uuid.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-004
	 */
	public function uuidFor(string $timesheetId): string {
		$namespace = (string)hex2bin(str_replace('-', '', self::NAMESPACE_UUID));
		$hash = sha1($namespace . 'timesheet-migration-entry:' . trim($timesheetId));

		$timeHi = ((hexdec(substr($hash, 12, 4)) & 0x0fff) | 0x5000);
		$clockSeq = ((hexdec(substr($hash, 16, 4)) & 0x3fff) | 0x8000);

		return sprintf(
			'%s-%s-%04x-%04x-%s',
			substr($hash, 0, 8),
			substr($hash, 8, 4),
			$timeHi,
			$clockSeq,
			substr($hash, 20, 12)
		);
	}//end uuidFor()

}//end class
