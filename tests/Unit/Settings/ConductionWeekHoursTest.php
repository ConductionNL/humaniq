<?php

/**
 * Example data for the conduction Vandaag hours card: the staff's contracts and the hours they booked this week.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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
 * @spec exclude example-set data integrity; no requirement covers the demo fragment
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The Conduction set gives Noor, Jules, Sam and Fenna a contract and this week's hours.
 */
class ConductionWeekHoursTest extends TestCase {

	/**
	 * The weekday each pinned date placeholder names, Monday first.
	 *
	 * @var array<int, string>
	 */
	private const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

	/**
	 * The decoded fragment.
	 *
	 * @return array<string, mixed>
	 */
	private function fragment(): array {
		$file     = __DIR__.'/../../../lib/Settings/example-sets/conduction.json';
		$fragment = json_decode((string)file_get_contents($file), true);
		$this->assertIsArray(actual: $fragment, message: 'humaniq ships a conduction fragment');
		$this->assertSame(expected: 'conduction', actual: $fragment['set']);

		return $fragment;
	}//end fragment()

	/**
	 * Booked hours and contract hours per account: Noor's card reads 32 / 8.
	 *
	 * @return void
	 */
	public function testEachAccountHasItsContractAndWeekHours(): void {
		$booked   = [];
		$contract = [];
		foreach ($this->fragment()['objects'] as $object) {
			$this->assertSame(expected: 'humaniq', actual: $object['register'], message: $object['key']);
			$data = $object['data'];
			if ($object['schema'] === 'TimeEntry') {
				$booked[$data['userId']] = (($booked[$data['userId']] ?? 0) + $data['hours']);
			}

			if ($object['schema'] === 'EmploymentContract') {
				$this->assertArrayNotHasKey(key: 'endDate', array: $data, message: $object['key'].' is open-ended');
				$contract[$data['userId']] = $data['hoursPerWeek'];
			}
		}

		$this->assertSame(
			expected: ['{{cast:noor.uid}}' => 32, '{{cast:jules.uid}}' => 24, '{{cast:sam.uid}}' => 36, '{{cast:fenna.uid}}' => 20],
			actual: $booked
		);
		$this->assertSame(
			expected: ['{{cast:noor.uid}}' => 40, '{{cast:jules.uid}}' => 32, '{{cast:sam.uid}}' => 40, '{{cast:fenna.uid}}' => 36],
			actual: $contract
		);
	}//end testEachAccountHasItsContractAndWeekHours()

	/**
	 * Every entry's date is `{{date:k-6@day}}`, the k-th day (Monday = 0) of the install day's ISO week.
	 *
	 * The install day moved k-6 days lies at most six days before that weekday, so the first such
	 * weekday on or after it is always this week's: on a Sunday as on a Monday.
	 *
	 * @return void
	 */
	public function testEveryEntryFallsInTheInstallWeek(): void {
		$entries = 0;
		foreach ($this->fragment()['objects'] as $object) {
			if ($object['schema'] !== 'TimeEntry') {
				continue;
			}

			$entries++;
			$this->assertMatchesRegularExpression(
				pattern: '/^\{\{date:(-\d)@(mon|tue|wed|thu|fri|sat|sun)\}\}$/',
				string: $object['data']['date'],
				message: $object['key']
			);
			preg_match('/^\{\{date:(-\d)@(\w+)\}\}$/', $object['data']['date'], $match);
			$index = (int)array_search($match[2], self::WEEKDAYS, true);
			$this->assertSame(expected: $index - 6, actual: (int)$match[1], message: $object['key']);

			for ($offset = 0; $offset < 7; $offset++) {
				$today  = (new \DateTimeImmutable('2026-12-21'))->modify('+'.$offset.' days');
				$day    = $today->modify($match[1].' days');
				$day    = $day->modify('+'.(((($index + 1) - (int)$day->format('N')) + 7) % 7).' days');
				$monday = $today->modify('-'.((int)$today->format('N') - 1).' days');
				$this->assertSame(
					expected: $monday->modify('+'.$index.' days')->format('Y-m-d'),
					actual: $day->format('Y-m-d'),
					message: $object['key'].' installed on '.$today->format('D')
				);
			}
		}

		$this->assertSame(expected: 15, actual: $entries);
	}//end testEveryEntryFallsInTheInstallWeek()

	/**
	 * Every contract and entry names an employee declared before it, linked to the same account.
	 *
	 * @return void
	 */
	public function testEveryRecordNamesTheEmployeeOfItsAccount(): void {
		$employees = [];
		foreach ($this->fragment()['objects'] as $object) {
			$data = $object['data'];
			if ($object['schema'] === 'Employee') {
				$this->assertNotEmpty(actual: $data['lastName'] ?? null, message: $object['key']);
				$this->assertNotEmpty(actual: $data['startDate'] ?? null, message: $object['key']);
				$employees['{{object:'.$object['key'].'.id}}'] = $data['nextcloudUserId'];
				continue;
			}

			$employeeId = ($data['employeeId'] ?? null);
			$this->assertArrayHasKey(key: (string)$employeeId, array: $employees, message: $object['key'].' names an employee declared before it');
			$this->assertSame(expected: $data['userId'], actual: $employees[$employeeId], message: $object['key']);
		}

		$this->assertSame(
			expected: ['{{cast:noor.uid}}', '{{cast:jules.uid}}', '{{cast:sam.uid}}', '{{cast:fenna.uid}}'],
			actual: array_values($employees)
		);
	}//end testEveryRecordNamesTheEmployeeOfItsAccount()
}//end class
