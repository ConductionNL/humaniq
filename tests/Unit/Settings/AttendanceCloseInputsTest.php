<?php

/**
 * @category Test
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
 * @spec openspec/specs/time-attendance/spec.md#requirement-an-employee-shall-clock-in-and-clock-out-from-my-attendance-req-ta-008
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The AttendanceRecord `sluiten` transition accepts what clocking out sends.
 *
 * OpenRegister's TransitionEngine refuses every payload key a transition does
 * not declare under `inputs` ("Transition "sluiten" does not accept input
 * field(s)"), so AttendanceClockService::clockOut() answered 502 on every
 * clock out until the three fields it writes were declared.
 */
#[CoversNothing]
class AttendanceCloseInputsTest extends TestCase {

	/**
	 * Sluiten declares clockOut and workedHours as required, breakMinutes as optional.
	 *
	 * @return void
	 */
	public function testSluitenDeclaresTheClockOutFields(): void {
		$data = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-attendance.json'), true);
		$sluiten = $data['components']['schemas']['AttendanceRecord']['configuration']['x-openregister-lifecycle']['transitions']['sluiten'];

		$declared = [];
		foreach ($sluiten['inputs'] as $input) {
			$declared[$input['field']] = $input['required'];
		}

		self::assertSame(['clockOut' => true, 'breakMinutes' => false, 'workedHours' => true], $declared);
		self::assertSame(['open'], $sluiten['from']);
		self::assertSame('gesloten', $sluiten['to']);
	}//end testSluitenDeclaresTheClockOutFields()

	/**
	 * Every key clockOut() hands the transition is a declared input.
	 *
	 * Reads the payload keys from the service source, so a field added there
	 * without a declaration fails here rather than as a 502 on a live clock out.
	 *
	 * @return void
	 */
	public function testTheServicePayloadIsDeclared(): void {
		$source = (string)file_get_contents(__DIR__ . '/../../../lib/Service/AttendanceClockService.php');
		self::assertSame(1, preg_match('/\$data = \[(.*?)\];/s', $source, $match));
		preg_match_all("/'([A-Za-z]+)' =>/", $match[1], $keys);

		$data = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-attendance.json'), true);
		$inputs = $data['components']['schemas']['AttendanceRecord']['configuration']['x-openregister-lifecycle']['transitions']['sluiten']['inputs'];

		self::assertSame(['clockOut', 'breakMinutes', 'workedHours'], $keys[1]);
		self::assertSame([], array_diff($keys[1], array_column($inputs, 'field')));
	}//end testTheServicePayloadIsDeclared()

}//end class
