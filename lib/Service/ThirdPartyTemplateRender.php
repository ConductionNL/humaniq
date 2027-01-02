<?php

/**
 * Humaniq ThirdPartyTemplateRender
 *
 * Renders the report template `third-party-payments` through OpenRegister's
 * report engine for one administration and calendar year, with the caller's
 * rights, and hands back the totals per payee the IB47 adapter maps.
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
 * @spec openspec/changes/third-party-payments-template/specs/third-party-payments/spec.md#requirement-the-yearly-third-party-payments-report-shall-take-its-figures-from-a-report-template-req-ubd-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The third-party payments figures from OpenRegister's report engine.
 *
 * @spec openspec/changes/third-party-payments-template/specs/third-party-payments/spec.md#scenario-the-screen-and-the-route-read-the-engine
 */
class ThirdPartyTemplateRender {

	/**
	 * The slug of the template humaniq ships for this report.
	 *
	 * @var string
	 */
	public const SLUG = 'third-party-payments';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Reaches OpenRegister's report engine and object service.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The totals per payee of one administration in one calendar year.
	 *
	 * @param string $administrationId The administration.
	 * @param int    $year             The calendar year.
	 *
	 * @return array<string, array{cents: int, first: string, last: string}>
	 *
	 * @throws RuntimeException When the template is not installed or the engine answers no json.
	 *
	 * @spec openspec/changes/third-party-payments-template/specs/third-party-payments/spec.md#scenario-the-screen-and-the-route-read-the-engine
	 */
	public function totalsPerPayee(string $administrationId, int $year): array {
		$engine = new ReportTemplateEngine(container: $this->container);
		$template = (new ReportParameters())->bind(template: $engine->installed(slug: self::SLUG), values: ['administrationId' => $administrationId]);
		$render = $engine->rendered(template: $template, period: new ReportPeriod(from: sprintf('%04d-01-01', $year), to: sprintf('%04d-12-31', $year)));

		return (new ThirdPartyTemplateFigures())->totalsPerPayee(render: $render);
	}//end totalsPerPayee()
}//end class
