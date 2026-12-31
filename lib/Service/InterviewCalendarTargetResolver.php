<?php

/**
 * Interview Calendar Target Resolver
 *
 * Resolves the calendar an interview sync writes to (design.md D1/D6): the
 * configured principal and URI, the duck-typed CalDavBackend and the
 * calendar itself. A miss at any step is answered with the human-readable
 * reason the run is skipped for, never an exception.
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
 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves the sync target of an interview calendar run.
 *
 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-006
 */
final class InterviewCalendarTargetResolver {

	/**
	 * @param ContainerInterface $container DI container for the CalDavBackend resolution.
	 * @param CalendarSettings   $calendars Target-calendar config (design.md D6).
	 * @param LoggerInterface    $logger    Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly CalendarSettings $calendars,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Resolve the sync target (design.md D1/D6): the configured principal/
	 * URI, the duck-typed CalDavBackend, and the resolved calendar. Returns
	 * the human-readable skip reason instead of the target when any step
	 * misses.
	 *
	 * @return InterviewCalendarTarget|string
	 *
	 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-006
	 */
	public function resolve(): InterviewCalendarTarget|string {
		$principal = $this->calendars->getInterviewCalendarPrincipal();
		$uri = $this->calendars->getInterviewCalendarUri();
		if ($principal === '' || $uri === '') {
			return 'interview_calendar_principal/interview_calendar_uri is niet geconfigureerd.';
		}

		$backend = (new CalDavBackendResolver($this->container, $this->logger))->resolve('InterviewCalendarService');
		if ($backend === null) {
			return 'De CalDAV-back-end kon niet worden opgelost (dav-app afwezig of onverwachte methodesignatuur).';
		}

		$calendar = $this->probeCalendar($backend, $principal, $uri);
		if ($calendar === null) {
			return sprintf('Kalender "%s" niet gevonden voor principal "%s".', $uri, $principal);
		}

		return new InterviewCalendarTarget($backend, $calendar['id'], $principal, $uri);
	}//end resolve()

	/**
	 * The per-run availability check (design.md D1): the configured
	 * calendar must resolve on the configured principal.
	 *
	 * @param mixed  $backend   The duck-typed CalDavBackend.
	 * @param string $principal The configured CalDAV principal.
	 * @param string $uri       The configured calendar URI.
	 *
	 * @return array<string, mixed>|null The calendar row (with an `id` key), or null.
	 */
	private function probeCalendar(mixed $backend, string $principal, string $uri): ?array {
		try {
			$calendar = $backend->getCalendarByUri($principal, $uri);
		} catch (Throwable $e) {
			return null;
		}

		return is_array($calendar) === true ? $calendar : null;
	}//end probeCalendar()
}//end class
