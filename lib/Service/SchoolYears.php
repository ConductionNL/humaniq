<?php

/**
 * Humaniq SchoolYears
 *
 * The Dutch school year (1 August to 31 July) as the deployment plans and the
 * staff-count export read it: the year a day falls in, and a year's first and
 * last day.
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
 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-each-teacher-shall-have-a-yearly-deployment-plan-against-the-norm-for-their-contract-req-edu-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateTimeImmutable;

/**
 * Names and bounds school years written as `YYYY-YYYY`.
 *
 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-each-teacher-shall-have-a-yearly-deployment-plan-against-the-norm-for-their-contract-req-edu-001
 */
final class SchoolYears {

	/**
	 * The school year a day falls in (`YYYY-YYYY`, 1 August to 31 July).
	 *
	 * @param DateTimeImmutable $day The day.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-a-school-leader-shall-see-every-teacher-s-plan-for-their-school-req-edu-002
	 */
	public function yearOf(DateTimeImmutable $day): string {
		$year = (int)$day->format('Y');
		if ((int)$day->format('n') < 8) {
			$year--;
		}

		return $year.'-'.($year + 1);
	}//end yearOf()

	/**
	 * The first and last day of a school year, or null for a malformed one.
	 *
	 * @param string $schoolYear `YYYY-YYYY`, the second year one after the first.
	 *
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}|null
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-each-teacher-shall-have-a-yearly-deployment-plan-against-the-norm-for-their-contract-req-edu-001
	 */
	public function boundsOf(string $schoolYear): ?array {
		if (preg_match('/^(\d{4})-(\d{4})$/', trim($schoolYear), $match) !== 1 || ((int)$match[2] - (int)$match[1]) !== 1) {
			return null;
		}

		return [new DateTimeImmutable($match[1].'-08-01'), new DateTimeImmutable($match[2].'-07-31')];
	}//end boundsOf()

	/**
	 * How many days of the school year a contract covers; 0 when none or its dates do not parse.
	 *
	 * @param array<string, mixed>                              $contract The contract.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $year     The first and last day of the school year.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-each-teacher-shall-have-a-yearly-deployment-plan-against-the-norm-for-their-contract-req-edu-001
	 */
	public function coveredDays(array $contract, array $year): int {
		$start = $this->dateOf(value: $contract['startDate'] ?? null);
		if ($start === null) {
			return 0;
		}

		$end = $this->dateOf(value: $contract['endDate'] ?? null);
		$from = max($start, $year[0]);
		$until = $year[1];
		if ($end !== null) {
			$until = min($end, $year[1]);
		}

		if ($from > $until) {
			return 0;
		}

		return $this->daysIn(from: $from, until: $until);
	}//end coveredDays()

	/**
	 * The number of days from one date to another, both included.
	 *
	 * @param DateTimeImmutable $from  The first day.
	 * @param DateTimeImmutable $until The last day.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-each-teacher-shall-have-a-yearly-deployment-plan-against-the-norm-for-their-contract-req-edu-001
	 */
	public function daysIn(DateTimeImmutable $from, DateTimeImmutable $until): int {
		return ((int)$from->diff($until)->days + 1);
	}//end daysIn()

	/**
	 * A date (`YYYY-MM-DD`, or the date part of a timestamp), or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function dateOf(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
			return null;
		}

		$date = date_create_immutable_from_format(format: '!Y-m-d', datetime: substr($value, 0, 10));
		if ($date === false) {
			return null;
		}

		return $date;
	}//end dateOf()
}//end class
