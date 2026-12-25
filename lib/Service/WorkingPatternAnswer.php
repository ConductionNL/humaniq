<?php

/**
 * Working Pattern Answer
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One person's working pattern in the shape OpenRegister's term engine asks
 * for (openregister working-calendar-admin D-C67-2, decision D19): which
 * weekdays they work, how many hours a working day has, and which dates they
 * are away on top of the calendar's own closure days.
 *
 * Built from humaniq's own records and nothing else. The weekdays and hours
 * come from the `WorkingPattern` in force today; the absences are the days
 * that pattern counts as working but the person does not work, either because
 * a `NonWorkingTime` takes the whole day (read through
 * {@see WorkingHoursService::hoursOn()}, so humaniq has one rule for that) or
 * because an approved `LeaveRequest` covers it. A partly reduced day is not an
 * absence: the person is at work that day.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateInterval;
use DateTimeImmutable;

/**
 * Turns one employee's records into the pattern OpenRegister's term engine reads.
 *
 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
 */
class WorkingPatternAnswer {

	/**
	 * Days before today an absence is still reported, for a term that started earlier.
	 *
	 * @var int
	 */
	public const DAYS_BACK = 31;

	/**
	 * Days after today absences are reported.
	 *
	 * @var int
	 */
	public const DAYS_AHEAD = 366;

	/**
	 * ISO weekday numbers by the lowercase weekday name.
	 *
	 * @var array<string, int>
	 */
	private const ISO_WEEKDAYS = [
		'monday' => 1,
		'tuesday' => 2,
		'wednesday' => 3,
		'thursday' => 4,
		'friday' => 5,
		'saturday' => 6,
		'sunday' => 7,
	];

	/**
	 * Constructor.
	 *
	 * @param WorkingHoursService $workingHours The one rule for contracted hours on a date.
	 *
	 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
	 */
	public function __construct(
		private readonly WorkingHoursService $workingHours,
	) {

	}//end __construct()

	/**
	 * The pattern for one employee, or null when no pattern is in force today.
	 *
	 * @param EmployeeWorkingTime              $time  The employee with their patterns and non-working times.
	 * @param array<int, array<string, mixed>> $leave The employee's leave requests.
	 * @param DateTimeImmutable                $today Today.
	 *
	 * @return array{workingWeekdays: array<int, int>, hoursPerWorkingDay: float, absences: array<int, array{date: string, name: string}>}|null
	 *
	 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
	 */
	public function answer(EmployeeWorkingTime $time, array $leave, DateTimeImmutable $today): array|null {
		$today   = $today->setTime(0, 0);
		$pattern = $this->workingHours->patternInForce(employeeId: $time->employeeId, date: $today, patterns: $time->sources->workingPatterns);
		if ($pattern === null) {
			return null;
		}

		$weekdays = [];
		$hours    = [];
		foreach (WorkingHoursService::WEEKDAY_PROPERTIES as $name => $property) {
			$value = $pattern[$property] ?? null;
			if (is_numeric($value) === true && (float) $value > 0.0) {
				$weekdays[] = self::ISO_WEEKDAYS[$name];
				$hours[]    = (float) $value;
			}
		}

		return [
			'workingWeekdays' => $weekdays,
			'hoursPerWorkingDay' => self::averageHours(hours: $hours),
			'absences' => $this->absences(time: $time, leave: $leave, today: $today),
		];
	}//end answer()

	/**
	 * The average hours over the working days, to four decimals; 0.0 when
	 * the pattern has no working day.
	 *
	 * @param array<int, float> $hours The hours per working day.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-004
	 */
	private static function averageHours(array $hours): float {
		if ($hours === []) {
			return 0.0;
		}

		return round(num: (array_sum($hours) / count($hours)), precision: 4);
	}//end averageHours()

	/**
	 * The dates in the window a pattern counts as working but the person does not work.
	 *
	 * @param EmployeeWorkingTime              $time  The employee and their records.
	 * @param array<int, array<string, mixed>> $leave The employee's leave requests.
	 * @param DateTimeImmutable                $today Today, at midnight.
	 *
	 * @return array<int, array{date: string, name: string}> One entry per date, in date order.
	 */
	private function absences(EmployeeWorkingTime $time, array $leave, DateTimeImmutable $today): array {
		$onLeave = $this->leaveDates(leave: $leave);
		$day     = $today->sub(new DateInterval('P' . self::DAYS_BACK . 'D'));
		$last    = $today->add(new DateInterval('P' . self::DAYS_AHEAD . 'D'));
		// Without the calendar's dates the answer is about the person only;
		// the term engine applies its own calendar on top.
		$patternOnly = new EmployeeWorkingTime(
			employeeId: $time->employeeId,
			sources: new WorkingTimeSources(workingPatterns: $time->sources->workingPatterns, nonWorkingTimes: $time->sources->nonWorkingTimes)
		);

		$absences = [];
		while ($day <= $last) {
			$iso = $day->format('Y-m-d');
			if ($this->scheduled(time: $patternOnly, day: $day) === true) {
				$name = $this->absenceName(time: $patternOnly, day: $day, onLeave: isset($onLeave[$iso]));
				if ($name !== null) {
					$absences[] = ['date' => $iso, 'name' => $name];
				}
			}

			$day = $day->add(new DateInterval('P1D'));
		}

		return $absences;
	}//end absences()

	/**
	 * Why a scheduled day is not worked, or null when it is worked.
	 *
	 * @param EmployeeWorkingTime $time    The employee and their records, without calendar dates.
	 * @param DateTimeImmutable   $day     The day.
	 * @param bool                $onLeave Whether approved leave covers the day.
	 *
	 * @return string|null `leave`, `non-working-time`, or null.
	 */
	private function absenceName(EmployeeWorkingTime $time, DateTimeImmutable $day, bool $onLeave): ?string {
		if ($onLeave === true) {
			return 'leave';
		}

		if ($this->workingHours->hoursOn(time: $time, date: $day)['hours'] <= 0.0) {
			return 'non-working-time';
		}

		return null;
	}//end absenceName()

	/**
	 * Whether the pattern in force on the day gives it contracted hours.
	 *
	 * @param EmployeeWorkingTime $time The employee and their records.
	 * @param DateTimeImmutable   $day  The day.
	 *
	 * @return bool
	 */
	private function scheduled(EmployeeWorkingTime $time, DateTimeImmutable $day): bool {
		$pattern = $this->workingHours->patternInForce(employeeId: $time->employeeId, date: $day, patterns: $time->sources->workingPatterns);
		if ($pattern === null) {
			return false;
		}

		$property = WorkingHoursService::WEEKDAY_PROPERTIES[strtolower($day->format('l'))];
		$value    = $pattern[$property] ?? null;

		return (is_numeric($value) === true && (float) $value > 0.0);
	}//end scheduled()

	/**
	 * Every date an approved leave request covers, as a set.
	 *
	 * @param array<int, array<string, mixed>> $leave The leave requests.
	 *
	 * @return array<string, true> `Y-m-d` dates.
	 */
	private function leaveDates(array $leave): array {
		$dates = [];
		foreach ($leave as $request) {
			if (($request['status'] ?? '') === 'approved') {
				$dates += $this->requestDates($request);
			}
		}

		return $dates;
	}//end leaveDates()

	/**
	 * Every date one leave request covers, empty when its dates are malformed.
	 *
	 * @param array<string, mixed> $request The leave request.
	 *
	 * @return array<string, true> `Y-m-d` dates.
	 */
	private function requestDates(array $request): array {
		$start = substr((string) ($request['startDate'] ?? ''), 0, 10);
		$end   = substr((string) ($request['endDate'] ?? $start), 0, 10);
		$end   = ($end === '' ? $start : $end);
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) !== 1) {
			return [];
		}

		return $this->daysBetween(from: new DateTimeImmutable($start), until: new DateTimeImmutable($end));
	}//end requestDates()

	/**
	 * Every day from the first to the last, inclusive, as a set of `Y-m-d`.
	 * A request spanning more than a year is a data error; it stops at the window.
	 *
	 * @param DateTimeImmutable $from  The first day.
	 * @param DateTimeImmutable $until The last day.
	 *
	 * @return array<string, true>
	 */
	private function daysBetween(DateTimeImmutable $from, DateTimeImmutable $until): array {
		$dates = [];
		$guard = 0;
		while ($from <= $until && $guard <= (self::DAYS_BACK + self::DAYS_AHEAD + 366)) {
			$dates[$from->format('Y-m-d')] = true;
			$from = $from->add(new DateInterval('P1D'));
			$guard++;
		}

		return $dates;
	}//end daysBetween()
}//end class
