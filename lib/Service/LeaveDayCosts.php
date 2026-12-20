<?php

/**
 * Humaniq LeaveDayCosts.
 *
 * What each day of a leave request costs, from the person's working time: the
 * working pattern in force minus their non-working times, zero on a day
 * openregister's working calendar marks non-working
 * ({@see WorkingHoursService::contractedHoursOn()}). A day without a pattern
 * costs the contract hours divided by five on a weekday that the calendar does
 * not mark. The answer states its basis: `pattern`, `pattern-only` (calendar
 * unread) or `contract-average` (leave-hours-from-the-working-pattern D1, D2).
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
 * @spec openspec/specs/leave-hours-from-pattern/spec.md#REQ-LHP-001
 * @spec openspec/specs/leave-hours-from-pattern/spec.md#REQ-LHP-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateInterval;
use DateTimeImmutable;

/**
 * Per-day leave cost.
 *
 * @spec openspec/specs/leave-hours-from-pattern/spec.md#REQ-LHP-001
 */
final class LeaveDayCosts {

	/**
	 * The cost of a request day by day inside one balance year.
	 *
	 * @param array<string, mixed> $request              The LeaveRequest row.
	 * @param float|null           $contractHoursPerWeek The contract hours snapshot, for days without a pattern.
	 * @param int                  $year                 The balance year.
	 * @param array<string, mixed> $workingTime          patterns, nonWorkingTimes, nonWorkingDates (null or absent: calendar unread).
	 *
	 * @return array{hours: float, derivable: bool, basis: string, days: list<array{date: string, hours: float, reason: string}>}
	 *
	 * @spec openspec/specs/leave-hours-from-pattern/spec.md#REQ-LHP-001
	 * @spec openspec/specs/leave-hours-from-pattern/spec.md#REQ-LHP-002
	 */
	public function cost(array $request, float|null $contractHoursPerWeek, int $year, array $workingTime): array {
		$calendar = (is_array($workingTime['nonWorkingDates'] ?? null) === true ? array_values($workingTime['nonWorkingDates']) : null);
		$average = self::averageDayHours($contractHoursPerWeek);

		$hoursService = new WorkingHoursService();
		$employeeTime = self::employeeTimeOf(request: $request, workingTime: $workingTime);
		$total = 0.0;
		$days = [];
		$usedPattern = false;
		foreach ($this->datesIn(request: $request, year: $year) as $date) {
			$answer = $hoursService->hoursOn(time: $employeeTime, date: $date);
			$day = $this->dayCost(date: $date, answer: $answer, average: $average, calendar: $calendar);
			if ($day === null) {
				return ['hours' => 0.0, 'derivable' => false, 'basis' => 'contract-average', 'days' => []];
			}

			$usedPattern = ($usedPattern || $answer['patternFound']);
			$total += $day['hours'];
			$days[] = $day;
		}

		return ['hours' => round($total, 2), 'derivable' => true, 'basis' => $this->basis(usedPattern: $usedPattern, calendar: $calendar), 'days' => $days];
	}//end cost()

	/**
	 * The contracted hours of an average day (a five-day week), null when no positive contract hours are known.
	 *
	 * @param float|null $contractHoursPerWeek The contracted hours per week.
	 *
	 * @return float|null
	 */
	private static function averageDayHours(?float $contractHoursPerWeek): ?float {
		return ($contractHoursPerWeek !== null && $contractHoursPerWeek > 0) ? ($contractHoursPerWeek / 5) : null;
	}//end averageDayHours()

	/**
	 * The requester and the records their contracted hours are read from.
	 *
	 * @param array<string, mixed> $request     The LeaveRequest row.
	 * @param array<string, mixed> $workingTime patterns, nonWorkingTimes, nonWorkingDates (null or absent: calendar unread).
	 *
	 * @return EmployeeWorkingTime
	 *
	 * @spec openspec/specs/leave-hours-from-pattern/spec.md#REQ-LHP-001
	 */
	private static function employeeTimeOf(array $request, array $workingTime): EmployeeWorkingTime {
		return new EmployeeWorkingTime(
			employeeId: (string)($request['employeeId'] ?? ''),
			sources: new WorkingTimeSources(
				workingPatterns: (array)($workingTime['patterns'] ?? []),
				nonWorkingTimes: (array)($workingTime['nonWorkingTimes'] ?? []),
				nonWorkingDates: (is_array($workingTime['nonWorkingDates'] ?? null) === true ? array_values($workingTime['nonWorkingDates']) : null)
			)
		);
	}//end employeeTimeOf()

	/**
	 * The days of a request that fall in the year; none when the dates are unusable.
	 *
	 * @param array<string, mixed> $request The LeaveRequest row.
	 * @param int                  $year    The balance year.
	 *
	 * @return list<DateTimeImmutable>
	 */
	private function datesIn(array $request, int $year): array {
		$start = (string)($request['startDate'] ?? '');
		$end = (string)($request['endDate'] ?? '');
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) !== 1) {
			return [];
		}

		$dates = [];
		$last = new DateTimeImmutable($end);
		for ($cursor = new DateTimeImmutable($start); $cursor <= $last; $cursor = $cursor->add(new DateInterval('P1D'))) {
			if ((int)$cursor->format('Y') === $year) {
				$dates[] = $cursor;
			}
		}

		return $dates;
	}//end datesIn()

	/**
	 * One day's cost and why, or null when it cannot be derived (no pattern
	 * in force and no contract hours).
	 *
	 * @param DateTimeImmutable                                                                $date     The day.
	 * @param array{hours: float, patternOnly: bool, patternFound: bool, calendarApplied: bool} $answer   WorkingHoursService's answer for the day.
	 * @param float|null                                                                       $average  Contract hours divided by five, or null.
	 * @param list<string>|null                                                                $calendar The calendar's non-working dates, or null when unread.
	 *
	 * @return array{date: string, hours: float, reason: string}|null
	 */
	private function dayCost(DateTimeImmutable $date, array $answer, float|null $average, array|null $calendar): array|null {
		if ($answer['patternFound'] === true) {
			return $this->patternDayCost(date: $date, answer: $answer);
		}

		if ($average === null) {
			return null;
		}

		return $this->averageDayCost(day: ['date' => $date, 'feestdag' => $this->isFeestdag(calendar: $calendar, day: $date->format('Y-m-d'))], average: $average);
	}//end dayCost()

	/**
	 * A day costed from the working pattern.
	 *
	 * @param DateTimeImmutable    $date   The day.
	 * @param array<string, mixed> $answer The pattern answer for the day.
	 *
	 * @return array{date: string, hours: float, reason: string}
	 */
	private function patternDayCost(DateTimeImmutable $date, array $answer): array {
		$hours = (float)$answer['hours'];
		$weekend = ((int)$date->format('N') > 5);
		$reason = ($hours > 0.0 ? 'pattern' : $this->freeReason(feestdag: $answer['calendarApplied'], weekend: $weekend));
		return ['date' => $date->format('Y-m-d'), 'hours' => $hours, 'reason' => $reason];
	}//end patternDayCost()

	/**
	 * Whether the day is listed in the calendar of feestdagen.
	 *
	 * @param array<int, string>|null $calendar The feestdagen as Y-m-d, or null.
	 * @param string                  $day      The day as Y-m-d.
	 *
	 * @return bool
	 */
	private function isFeestdag(?array $calendar, string $day): bool {
		return $calendar !== null && in_array($day, $calendar, true) === true;
	}//end isFeestdag()

	/**
	 * A day costed at the contract average: zero hours on a weekend or a feestdag.
	 *
	 * @param array{date: DateTimeImmutable, feestdag: bool} $day     The day and whether it is a feestdag.
	 * @param float                                          $average The contract's average hours per day.
	 *
	 * @return array{date: string, hours: float, reason: string}
	 */
	private function averageDayCost(array $day, float $average): array {
		$date = $day['date']->format('Y-m-d');
		$weekend = ((int)$day['date']->format('N') > 5);
		if ($weekend === true || $day['feestdag'] === true) {
			return ['date' => $date, 'hours' => 0.0, 'reason' => $this->freeReason(feestdag: $day['feestdag'], weekend: $weekend)];
		}

		return ['date' => $date, 'hours' => $average, 'reason' => 'contract-average'];
	}//end averageDayCost()

	/**
	 * The basis of a cost.
	 *
	 * @param bool              $usedPattern Whether any day came from a pattern.
	 * @param list<string>|null $calendar    The calendar dates, or null when unread.
	 *
	 * @return string pattern, pattern-only or contract-average.
	 */
	private function basis(bool $usedPattern, ?array $calendar): string {
		if ($usedPattern === false) {
			return 'contract-average';
		}

		return ($calendar === null ? 'pattern-only' : 'pattern');
	}//end basis()

	/**
	 * Why a day costs nothing.
	 *
	 * @param bool $feestdag Whether the calendar marks it non-working.
	 * @param bool $weekend  Whether it is a Saturday or Sunday.
	 *
	 * @return string feestdag, weekend or vrije-dag.
	 */
	private function freeReason(bool $feestdag, bool $weekend): string {
		if ($feestdag === true) {
			return 'feestdag';
		}

		return ($weekend === true ? 'weekend' : 'vrije-dag');
	}//end freeReason()

}//end class
