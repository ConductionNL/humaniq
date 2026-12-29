<?php

/**
 * Analytics Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Backs the Dashboard's five trend widgets and the Obligations list
 * (humaniq-dashboard-steering-indicators): `GET /api/analytics/trends` and
 * `GET /api/analytics/obligations`, mirroring pipelinq's `AnalyticsController`
 * shape (401 no session, 403 wrong/no role, 400 unknown metric/period, 500 on
 * unexpected failure).
 *
 * humaniq has NO ambient access control today — 0 of 55 schemas declare an
 * `authorization` block, and OpenRegister's `PermissionHandler` treats an
 * empty block as default-OPEN. This is the first humaniq endpoint that reads
 * `AdministrationAccess.role` past row presence: every action here requires
 * the caller's ACTIVE administration to carry a `hr` or `accountant` role row
 * — resolved server-side via `AdministrationService`, exactly as
 * `PageController::index()` already resolves it for `IInitialState`. NEITHER
 * action accepts an `administrationId` request parameter, ever: trusting a
 * client-supplied value (even a correctly-substituted one) would let a caller
 * ask for a tenant they merely typed rather than one their own
 * `AdministrationAccess` rows grant (design.md D4).
 *
 * @category Controller
 * @package  OCA\Humaniq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Kernel\Contracts\AnalyticsServiceInterface;
use OCA\Humaniq\Kernel\Contracts\ObligationsServiceInterface;
use OCA\Humaniq\Kernel\Contracts\SeriesLatestInterface;
use OCA\Humaniq\Service\AnalyticsAccess;
use OCA\Humaniq\Service\BillableShareService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Guarded read-only analytics endpoints for the Dashboard's steering
 * indicators.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) one controller serves every steering
 * indicator endpoint; its collaborators are the readers behind those figures.
 *
 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-005
 */
class AnalyticsController extends Controller {

	/**
	 * @param IRequest $request The request object.
	 * @param AnalyticsServiceInterface $analyticsService The trends aggregation service.
	 * @param ObligationsServiceInterface $obligationsService The cross-schema obligations merge service.
	 * @param AnalyticsAccess $access Resolves the caller's active administration, role and managed units.
	 * @param IUserSession $userSession The current user session (acting userId).
	 * @param LoggerInterface $logger Logger.
	 * @param BillableShareService|null $billableShare The billable share per team and per person (REQ-DSI-010); null answers 403.
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly AnalyticsServiceInterface $analyticsService,
		private readonly ObligationsServiceInterface $obligationsService,
		private readonly AnalyticsAccess $access,
		private readonly SeriesLatestInterface $seriesLatest,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly ?BillableShareService $billableShare = null,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);

	}//end __construct()

	/**
	 * `GET /api/analytics/trends?metric=&period=` — time-series data for
	 * one of the three `endpointSource`-bound trend widgets.
	 * `metrics=a,b` instead answers several trends at once, keyed by metric.
	 *
	 * @return JSONResponse The trend payload, or an error envelope.
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-004
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-005
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-006
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-007
	 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
	 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-002
	 * @spec openspec/specs/humaniq-dashboard-steering-indicators/spec.md#REQ-DSI-011
	 */
	#[NoAdminRequired]
	public function trends(): JSONResponse {
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null || $userId === '') {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$orgUnitId = trim((string)$this->request->getParam('orgUnitId', ''));
		$access = $this->access->unitReader($userId, $orgUnitId);
		if ($access === null) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		return $this->trendsWithin(access: $access, orgUnitId: $orgUnitId);
	}//end trends()

	/**
	 * `GET /api/analytics/billable-share?period=YYYY-MM`: the billable share
	 * of approved hours per unit the caller may read. HR and accountants read
	 * every unit of the administration; anyone else the units they lead.
	 *
	 * @return JSONResponse 200 {period, units}, 400 for a bad period, 401 signed out, 403 without an administration.
	 *
	 * @spec openspec/specs/humaniq-dashboard-steering-indicators/spec.md#requirement-the-billable-share-shall-be-readable-per-team-and-per-person-req-dsi-010
	 */
	#[NoAdminRequired]
	public function billableShare(): JSONResponse {
		return $this->billableShareRead(read: fn (string $userId, string $period): ?array => $this->billableShare?->perUnit(userId: $userId, period: $period));
	}//end billableShare()

	/**
	 * `GET /api/analytics/billable-share/people?orgUnitId=&period=YYYY-MM`:
	 * the billable share per person placed in one unit. Refused (403) for a
	 * unit the caller does not lead, unless they are HR or an accountant.
	 *
	 * @return JSONResponse 200 {period, orgUnitId, name, people}, 400 for a bad period, 401 signed out, 403 for a unit the caller may not read.
	 *
	 * @spec openspec/specs/humaniq-dashboard-steering-indicators/spec.md#requirement-the-billable-share-shall-be-readable-per-team-and-per-person-req-dsi-010
	 */
	#[NoAdminRequired]
	public function billableSharePeople(): JSONResponse {
		$orgUnitId = trim((string)$this->request->getParam('orgUnitId', ''));

		return $this->billableShareRead(read: fn (string $userId, string $period): ?array => $this->billableShare?->perEmployee(userId: $userId, orgUnitId: $orgUnitId, period: $period));
	}//end billableSharePeople()

	/**
	 * Run a billable-share read for the caller and the requested month (the
	 * previous month by default) and map refusals and failures onto static
	 * messages.
	 *
	 * @param callable(string, string): (array<string, mixed>|null) $read The read; null means refused.
	 *
	 * @return JSONResponse
	 */
	private function billableShareRead(callable $read): JSONResponse {
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null || $userId === '') {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$figures = $read($userId, $this->requestedMonth());
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => 'Invalid period'], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error('AnalyticsController: the billable share could not be computed.', ['exceptionClass' => $e::class]);
			return new JSONResponse(['message' => 'Analytics unavailable'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($figures === null) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse($figures);
	}//end billableShareRead()

	/**
	 * The month the request names, or the previous month.
	 *
	 * @return string The month as `Y-m` (or whatever the caller sent, validated by the read).
	 */
	private function requestedMonth(): string {
		$period = trim((string)$this->request->getParam('period', ''));
		if ($period === '') {
			return (new DateTimeImmutable('first day of last month'))->format('Y-m');
		}

		return $period;
	}//end requestedMonth()

	/**
	 * The trend the caller asked for, inside the administration and unit
	 * their access allows; service refusals and failures answer a static label.
	 * `metrics=a,b` answers every listed trend in one response, keyed by
	 * metric, so a page that charts several trends pays for one request.
	 *
	 * @param array{administrationId: string, minimumMembers: int} $access    The caller's administration and the small-unit rule.
	 * @param string                                                $orgUnitId The unit asked about, or ''.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/humaniq-dashboard-steering-indicators/spec.md#REQ-DSI-011
	 */
	private function trendsWithin(array $access, string $orgUnitId): JSONResponse {
		$scope = [
			'period'           => (string)$this->request->getParam('period', AnalyticsServiceInterface::DEFAULT_PERIOD),
			'administrationId' => $access['administrationId'],
			'unit'             => ($orgUnitId === '') ? null : ['id' => $orgUnitId, 'minimumMembers' => $access['minimumMembers']],
		];

		try {
			return new JSONResponse($this->requestedTrends(scope: $scope));
		} catch (InvalidArgumentException $e) {
			// Map the (static) service exception text onto a controller-owned
			// static label so the response envelope never carries through any
			// value derived from $e->getMessage() — the pipelinq precedent.
			$label = ($e->getMessage() === 'Invalid period') ? 'Invalid period' : 'Unsupported metric';
			return new JSONResponse(['message' => $label], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error('AnalyticsController: the trends could not be computed.', ['exceptionClass' => $e::class]);
			return new JSONResponse(['message' => 'Analytics unavailable'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end trendsWithin()

	/**
	 * The one trend `metric=` names, or every trend `metrics=a,b` lists keyed by metric.
	 *
	 * @param array{period: string, administrationId: string, unit: array{id: string, minimumMembers: int}|null} $scope The period, administration and unit asked about.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/humaniq-dashboard-steering-indicators/spec.md#REQ-DSI-011
	 */
	private function requestedTrends(array $scope): array {
		$metrics = $this->requestedMetrics();
		if ($metrics === []) {
			return $this->trend(metric: (string)$this->request->getParam('metric', ''), scope: $scope);
		}

		$trends = [];
		foreach ($metrics as $metric) {
			$trends[$metric] = $this->trend(metric: $metric, scope: $scope);
		}

		return $trends;
	}//end requestedTrends()

	/**
	 * The distinct metrics named in `metrics=a,b`, or [] when the parameter is absent.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/humaniq-dashboard-steering-indicators/spec.md#REQ-DSI-011
	 */
	private function requestedMetrics(): array {
		$listed = explode(',', (string)$this->request->getParam('metrics', ''));

		return array_values(array_unique(array_filter(array_map('trim', $listed), static fn (string $metric): bool => $metric !== '')));
	}//end requestedMetrics()

	/**
	 * One trend with the `latest` block the Dashboard's KPI tiles read.
	 *
	 * The tiles read their headline from the same response as the chart, so a
	 * tile can never disagree with the chart drawn underneath it. Composed here
	 * because the envelope is the controller's, and because folding it into
	 * AnalyticsService took that class past phpmd's complexity ceiling and then
	 * its coupling one.
	 *
	 * @param string                                                                                              $metric The metric.
	 * @param array{period: string, administrationId: string, unit: array{id: string, minimumMembers: int}|null} $scope  The period, administration and unit asked about.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/humaniq-dashboard-steering-indicators/spec.md#REQ-DSI-011
	 */
	private function trend(string $metric, array $scope): array {
		$trend = $this->analyticsService->getTrends($metric, $scope['period'], $scope['administrationId'], $scope['unit']);
		$trend['latest'] = $this->seriesLatest->fromSeries($trend['series']);

		return $trend;
	}//end trend()

	/**
	 * `GET /api/analytics/obligations` — the merged, rule-badged Obligations
	 * list backing the Dashboard's full-width `object-table` widget.
	 *
	 * @return JSONResponse `{obligations: [...]}`, or an error envelope.
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-005
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-008
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md#REQ-DSI-009
	 */
	#[NoAdminRequired]
	public function obligations(): JSONResponse {
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null || $userId === '') {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$administrationId = $this->authorizeCaller($userId);
		if ($administrationId === null) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		try {
			return new JSONResponse(['obligations' => $this->obligationsService->getObligations($administrationId)]);
		} catch (\Throwable $e) {
			$this->logger->error('AnalyticsController: the obligations could not be computed.', ['exceptionClass' => $e::class]);
			return new JSONResponse(['message' => 'Analytics unavailable'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end obligations()

	/**
	 * Resolve + authorize the caller (REQ-DSI-005): the caller's active
	 * administration id when their `AdministrationAccess` role for it is
	 * `hr` or `accountant`, else `null`. Deliberately reads NO request
	 * parameter of any name — the only tenant a caller may query is the one
	 * their own access rows already grant.
	 *
	 * @param string $userId The Nextcloud user id.
	 *
	 * @return string|null The authorized active administration id, or null when unauthorized.
	 *
	 * @spec openspec/changes/archive/2026-08-20-hrmq-dashboard-steering-indicators/specs/hrmq-dashboard-steering-indicators/spec.md
	 */
	private function authorizeCaller(string $userId): ?string {
		return $this->access->fullReaderAdministration($userId);
	}//end authorizeCaller()

}//end class
