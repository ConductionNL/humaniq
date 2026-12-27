<?php

/**
 * Formation Controller
 *
 * people-formation-positions: `GET /api/formation/occupancy`, the budgeted,
 * filled, vacant and net FTE of one unit's formation places, or of one place,
 * computed on read (design.md D3, D5). The unit or place must resolve under
 * the caller's own RBAC first; unknown and unreadable both answer 404, so
 * existence never leaks. The answer holds FTE figures only, never who fills
 * a place or why they are away.
 *
 * @category Controller
 * @package  OCA\Humaniq\Controller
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
 * @spec openspec/specs/formation-positions/spec.md#REQ-FRM-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use DateTimeImmutable;
use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Kernel\Contracts\WorkforceReportSettingsInterface;
use OCA\Humaniq\Service\AbsencePeriod;
use OCA\Humaniq\Service\FormationAbsenceSources;
use OCA\Humaniq\Service\FormationOccupancyService;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\RbacObjectReader;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Reads formation occupancy for a unit or a place.
 *
 * @spec openspec/specs/formation-positions/spec.md#REQ-FRM-002
 */
class FormationController extends Controller {

	/**
	 * @param IRequest                         $request   The request.
	 * @param HoursRegisterGateway             $gateway   Loads the records the count needs.
	 * @param FormationOccupancyService        $occupancy The pure count.
	 * @param RbacObjectReader                 $rbac      Resolves the unit or place under the caller's RBAC.
	 * @param WorkforceReportSettingsInterface $settings  The net-FTE leave types and sickness threshold.
	 */
	public function __construct(
		IRequest $request,
		private readonly HoursRegisterGateway $gateway,
		private readonly FormationOccupancyService $occupancy,
		private readonly RbacObjectReader $rbac,
		private readonly WorkforceReportSettingsInterface $settings,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `GET /api/formation/occupancy?orgUnitId|formatieplaatsId&from&to`.
	 *
	 * @param string|null $orgUnitId        The unit whose places to count.
	 * @param string|null $formatieplaatsId One place to count instead.
	 * @param string|null $from             First day (ISO date), default today.
	 * @param string|null $to               Last day (ISO date), default `from`.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/formation-positions/spec.md#REQ-FRM-002
	 */
	#[NoAdminRequired]
	public function occupancy(
		string|null $orgUnitId = null,
		string|null $formatieplaatsId = null,
		string|null $from = null,
		string|null $to = null,
	): JSONResponse {
		$window = $this->window(from: $from, to: $to);
		if ($window === null) {
			return new JSONResponse(['error' => 'from en to moeten geldige datums zijn, met to op of na from.'], Http::STATUS_BAD_REQUEST);
		}

		$places = $this->places(orgUnitId: trim((string)$orgUnitId), placeId: trim((string)$formatieplaatsId));
		if ($places === null) {
			return new JSONResponse(['error' => 'Eenheid of formatieplaats niet gevonden.'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($this->occupancyBody(places: $places, window: $window));
	}//end occupancy()

	/**
	 * The occupancy of the places over the window, with the window echoed back.
	 *
	 * @param list<array<string, mixed>>                          $places The formation places.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $window The inclusive window.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/formation-positions/spec.md#REQ-FRM-002
	 */
	private function occupancyBody(array $places, array $window): array {
		$weeks = $this->settings->getFormationLongTermSickWeeks();
		$result = $this->occupancy->occupancy(
			places: $places,
			contracts: $this->gateway->loadAll('EmploymentContract'),
			absences: $this->absenceSources(longTermSickWeeks: $weeks),
			period: new AbsencePeriod(start: $window[0], end: $window[1])
		);

		return array_merge(
			$result,
			['from' => $window[0]->format('Y-m-d'), 'to' => $window[1]->format('Y-m-d'), 'longTermSickWeeks' => $weeks]
		);
	}//end occupancyBody()


	/**
	 * The leave and sickness rows and the settings that take FTE off a place.
	 *
	 * @param int $longTermSickWeeks The weeks after which sickness counts as long-term.
	 *
	 * @return FormationAbsenceSources
	 *
	 * @spec openspec/specs/formation-positions/spec.md#REQ-FRM-002
	 */
	private function absenceSources(int $longTermSickWeeks): FormationAbsenceSources {
		return new FormationAbsenceSources(
			leaveRequests: $this->gateway->loadAll('LeaveRequest'),
			sickCases: $this->gateway->loadAll('SickLeaveCase'),
			netLeaveTypes: $this->settings->getFormationNetFteLeaveTypes(),
			longTermSickWeeks: $longTermSickWeeks
		);
	}//end absenceSources()

	/**
	 * The places to count, or null when the unit or place does not resolve
	 * for this caller. A retired place (`opgeheven`) is left out of a unit.
	 *
	 * @param string $orgUnitId The unit id, or ''.
	 * @param string $placeId   The place id, or ''.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	private function places(string $orgUnitId, string $placeId): array|null {
		if ($placeId !== '') {
			$place = $this->rbac->findOrNull(id: $placeId, schema: 'Formatieplaats');
			return ($place === null) ? null : [$place];
		}

		if ($orgUnitId === '' || $this->rbac->findOrNull(id: $orgUnitId, schema: 'OrgUnit') === null) {
			return null;
		}

		return $this->activePlacesOf($orgUnitId);
	}//end places()

	/**
	 * The places of an org unit that are not abolished.
	 *
	 * @param string $orgUnitId The org unit id.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function activePlacesOf(string $orgUnitId): array {
		$places = [];
		foreach ($this->gateway->findFiltered('Formatieplaats', ['orgUnitId' => $orgUnitId]) as $place) {
			if (($place['status'] ?? 'actief') !== 'opgeheven') {
				$places[] = $place;
			}
		}

		return $places;
	}//end activePlacesOf()

	/**
	 * Parse the window, defaulting to today.
	 *
	 * @param string|null $from First day.
	 * @param string|null $to   Last day.
	 *
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}|null
	 */
	private function window(string|null $from, string|null $to): array|null {
		try {
			$start = (new DateTimeImmutable(trim((string)$from) === '' ? 'today' : (string)$from))->setTime(0, 0);
			$end = $this->endDay(to: $to, fallback: $start);
		} catch (\Exception $e) {
			return null;
		}

		return ($end < $start) ? null : [$start, $end];
	}//end window()

	/**
	 * The last day of a window: the parsed value, or the fallback when none is given.
	 *
	 * @param string|null       $to       Last day.
	 * @param DateTimeImmutable $fallback The day to use when `to` is blank.
	 *
	 * @return DateTimeImmutable
	 *
	 * @throws \Exception When `to` is not a date.
	 */
	private function endDay(?string $to, DateTimeImmutable $fallback): DateTimeImmutable {
		return (trim((string)$to) === '') ? $fallback : (new DateTimeImmutable((string)$to))->setTime(0, 0);
	}//end endDay()

}//end class
