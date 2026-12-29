<?php

/**
 * Humaniq DayTimelineWiring
 *
 * Registers the day timeline service with the sources it reads. A new source
 * (the OpenRegister audit trail, Files activity, integriq code activity) is
 * one more entry in sources().
 *
 * @category Service
 * @package  OCA\Humaniq\Service\DayTimeline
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
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\DayTimeline;

use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The day timeline's composition.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */
final class DayTimelineWiring {

	/**
	 * The source classes the day timeline reads, in order.
	 */
	public const SOURCES = [AuditTimelineSource::class, FilesActivityTimelineSource::class, CalendarTimelineSource::class];

	/**
	 * Register DayTimelineService with its sources.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerService(
			DayTimelineService::class,
			fn (ContainerInterface $container): DayTimelineService => $this->build(container: $container)
		);
	}//end register()

	/**
	 * The service, with every source the container can give.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return DayTimelineService
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function build(ContainerInterface $container): DayTimelineService {
		return new DayTimelineService(
			settings: $container->get(DayTimelineSettings::class),
			builder: new TimelineBlockBuilder(),
			division: new TimeDivision(),
			logger: $container->get(LoggerInterface::class),
			sources: $this->sources(container: $container),
		);
	}//end build()

	/**
	 * The sources the container can give, in the order of SOURCES.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return list<TimelineSourceInterface>
	 */
	private function sources(ContainerInterface $container): array {
		$sources = [];
		foreach (self::SOURCES as $class) {
			$source = $container->get($class);
			if ($source instanceof TimelineSourceInterface) {
				$sources[] = $source;
			}
		}

		return $sources;
	}//end sources()
}//end class
