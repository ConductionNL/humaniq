<?php

/**
 * Calendar Subscription Poller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads each employee's subscribed iCalendar feed and caches the busy periods
 * it declares.
 *
 * READ ONLY, AND THAT IS A DECISION
 * ---------------------------------
 * GLPI imports an external calendar into its own planning; OTOBO does the same
 * through `AdminAppointmentImport`. Neither writes back, and neither should. An
 * employee's private agenda is not humaniq's to edit, and a two way sync makes
 * a deletion ambiguous in a way nobody can debug: did the person cancel it, or
 * did a sync lose it? So the only request this class ever issues against a
 * subscribed URL is a GET, and no humaniq object is ever created from an event
 * in the feed (design D7, REQ-AGD-005).
 *
 * A FAILED POLL KEEPS THE OLD CACHE
 * ---------------------------------
 * Emptying the cache on a failed poll would make a person look completely free
 * the moment their calendar server hiccups, and a planner would book over their
 * day. So a failure records the degradation on the subscription
 * (`lastPollStatus`) and leaves `busyPeriods` alone, the way
 * `leave-calendar-nc` records `skipped-no-calendar` rather than pretending.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateTimeImmutable;
use OCA\Humaniq\Kernel\Contracts\CalendarSubscriptionPollerInterface;
use OCP\Http\Client\IClientService;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Polls subscribed calendars and caches their busy periods.
 *
 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-005
 */
class CalendarSubscriptionPoller implements CalendarSubscriptionPollerInterface {

	/**
	 * How long one feed may take before the poll gives up on it, in seconds.
	 *
	 * @var int
	 */
	public const TIMEOUT_SECONDS = 15;

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $gateway The shared register plumbing.
	 * @param IClientService $clientService Nextcloud's HTTP client factory.
	 * @param IcalBusyParser $parser Reads periods, and only periods, out of a feed.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
		private readonly IClientService $clientService,
		private readonly IcalBusyParser $parser,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Poll every active subscription.
	 *
	 * @return array{polled: int, ok: int, degraded: int} What the run did.
	 *
	 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-005
	 */
	#[Override]
	public function pollAll(): array {
		$report = ['polled' => 0, 'ok' => 0, 'degraded' => 0];

		foreach ($this->gateway->loadAll('CalendarSubscription') as $subscription) {
			if (($subscription['active'] ?? true) === false) {
				continue;
			}

			++$report['polled'];
			if ($this->poll($subscription) === true) {
				++$report['ok'];
				continue;
			}

			++$report['degraded'];
		}

		return $report;
	}//end pollAll()

	/**
	 * Poll one subscription, writing the cache on success and only the
	 * degradation on failure.
	 *
	 * @param array<string, mixed> $subscription The CalendarSubscription row.
	 *
	 * @return bool True when the feed was read.
	 *
	 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-005
	 */
	public function poll(array $subscription): bool {
		$uuid = trim((string)($subscription['id'] ?? ''));
		if (trim((string)($subscription['feedUrl'] ?? '')) === '' || $uuid === '') {
			return false;
		}

		$body = $this->fetched(subscription: $subscription, uuid: $uuid);
		if ($body === null) {
			return false;
		}

		$periods = $this->parser->busyPeriods($body);
		if (self::notACalendar(periods: $periods, body: $body) === true) {
			return $this->unreadable(subscription: $subscription, uuid: $uuid);
		}

		return $this->cached(subscription: $subscription, periods: $periods);
	}//end poll()

	/**
	 * Mark a feed that answered something other than a calendar as unreadable.
	 *
	 * Treated as a failed read rather than as an empty one, because an empty cache reads as
	 * "this person is free all week".
	 *
	 * @param array<string, mixed> $subscription The subscription.
	 * @param string               $uuid         Its id.
	 *
	 * @return bool Always false: nothing was cached.
	 */
	private function unreadable(array $subscription, string $uuid): bool {
		$this->degrade(
			subscription: $subscription,
			uuid: $uuid,
			status: 'unreadable',
			detail: 'the feed did not answer an iCalendar document'
		);

		return false;
	}//end unreadable()

	/**
	 * Whether the feed answered something that is not a calendar: no busy
	 * period and no VCALENDAR in the body.
	 *
	 * @param array<int, mixed> $periods The busy periods parsed.
	 * @param string            $body    The feed body.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-005
	 */
	private static function notACalendar(array $periods, string $body): bool {
		return $periods === [] && str_contains($body, 'BEGIN:VCALENDAR') === false;
	}//end notACalendar()

	/**
	 * The body the subscribed address answers to a GET, or null after the
	 * failed read was recorded as unreachable.
	 *
	 * @param array<string, mixed> $subscription The CalendarSubscription row.
	 * @param string               $uuid         Its trimmed id.
	 *
	 * @return string|null
	 */
	private function fetched(array $subscription, string $uuid): ?string {
		try {
			// A GET, and never anything else. This is the only request humaniq
			// makes against a subscribed address.
			$response = $this->clientService->newClient()->get(
				trim((string)($subscription['feedUrl'] ?? '')),
				['timeout' => self::TIMEOUT_SECONDS]
			);

			return (string)$response->getBody();
		} catch (\Throwable $e) {
			$this->degrade(subscription: $subscription, uuid: $uuid, status: 'unreachable', detail: $e->getMessage());

			return null;
		}
	}//end fetched()

	/**
	 * Write the read periods onto the subscription as a successful poll.
	 *
	 * @param array<string, mixed>             $subscription The CalendarSubscription row.
	 * @param array<int, array<string, mixed>> $periods      The busy periods read from the feed.
	 *
	 * @return bool True when the cache was written.
	 */
	private function cached(array $subscription, array $periods): bool {
		$uuid    = trim((string)($subscription['id'] ?? ''));
		$payload = $subscription;
		unset($payload['@self'], $payload['id']);
		$payload['busyPeriods']    = $periods;
		$payload['lastPolledAt']   = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:sP');
		$payload['lastPollStatus'] = 'ok';

		try {
			$this->gateway->save($payload, 'CalendarSubscription', $uuid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'humaniq: the busy periods of calendar subscription ' . $uuid . ' could not be cached: ' . $e->getMessage()
			);
			return false;
		}

		return true;
	}//end cached()

	/**
	 * Record a failed poll and leave the cached periods where they are.
	 *
	 * @param array<string, mixed> $subscription The CalendarSubscription row.
	 * @param string $uuid Its uuid.
	 * @param string $status `unreachable` or `unreadable`.
	 * @param string $detail What happened, for the log line.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-and-resource-booking/spec.md#REQ-AGD-005
	 */
	private function degrade(array $subscription, string $uuid, string $status, string $detail): void {
		$this->logger->info(
			'humaniq: kalenderabonnement ' . $uuid . ' kon niet worden gelezen (' . $status . '): ' . $detail
			. '. De eerder opgehaalde bezette tijd blijft staan.'
		);

		$payload = $subscription;
		unset($payload['@self'], $payload['id']);
		// busyPeriods is carried over UNCHANGED on purpose: a feed that is
		// briefly down must not empty somebody's agenda.
		$payload['lastPolledAt'] = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:sP');
		$payload['lastPollStatus'] = $status;

		try {
			$this->gateway->save($payload, 'CalendarSubscription', $uuid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'humaniq: the degradation of calendar subscription ' . $uuid . ' could not be recorded: ' . $e->getMessage()
			);
		}
	}//end degrade()
}//end class
