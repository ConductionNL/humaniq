<?php

/**
 * Humaniq WpmTemplateRender
 *
 * Renders the report template `wpm-report`, which humaniq ships as a seed
 * object in OpenRegister's report-templates register, through OpenRegister's
 * report engine: for one administration over one calendar year, as json. The
 * engine reads with the caller's rights, so what the reader may not see is not
 * counted. WpmTemplateFigures turns the render into the report's business
 * kilometres.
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
 * @spec openspec/changes/wpm-report-template/specs/expenses-travel-calculation/spec.md#requirement-the-wpm-report-is-a-report-template-on-openregisters-engine
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The `wpm-report` template rendered by OpenRegister's report engine.
 *
 * @spec openspec/changes/wpm-report-template/specs/expenses-travel-calculation/spec.md#requirement-the-wpm-report-is-a-report-template-on-openregisters-engine
 */
final class WpmTemplateRender {

	/**
	 * OpenRegister's register and schema of report templates.
	 *
	 * @var string
	 */
	public const TEMPLATES = ReportTemplateEngine::TEMPLATES;

	/**
	 * The slug humaniq's template is shipped under.
	 *
	 * @var string
	 */
	public const SLUG = 'wpm-report';

	/**
	 * Build the render.
	 *
	 * @param ContainerInterface $container The server container, for OpenRegister's object service and report engine.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The business kilometres of one administration in one year, from the engine.
	 *
	 * @param string $administrationId The administration.
	 * @param int    $year             The calendar year.
	 *
	 * @return array{businessKm: list<array{transportMode: string, fuelType: string|null, km: float}>, totalBusinessKm: float}
	 *
	 * @throws RuntimeException When the template is not installed or the engine answers no json.
	 *
	 * @spec openspec/changes/wpm-report-template/specs/expenses-travel-calculation/spec.md#requirement-the-wpm-report-is-a-report-template-on-openregisters-engine
	 */
	public function business(string $administrationId, int $year): array {
		return (new WpmTemplateFigures())->business(render: $this->render(administrationId: $administrationId, year: $year));
	}//end business()

	/**
	 * The engine's json render of the template, decoded.
	 *
	 * @param string $administrationId The administration.
	 * @param int    $year             The calendar year.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the template is not installed or the engine answers no json.
	 *
	 * @spec openspec/changes/wpm-report-template/specs/expenses-travel-calculation/spec.md#requirement-the-wpm-report-is-a-report-template-on-openregisters-engine
	 */
	public function render(string $administrationId, int $year): array {
		$engine = new ReportTemplateEngine(container: $this->container);
		$template = (new ReportParameters())->bind(template: $engine->installed(slug: self::SLUG), values: ['administrationId' => $administrationId]);

		return $engine->rendered(template: $template, period: new ReportPeriod(from: sprintf('%04d-01-01', $year), to: sprintf('%04d-12-31', $year)));
	}//end render()
}//end class
