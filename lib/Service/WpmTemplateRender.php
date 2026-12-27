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

use JsonSerializable;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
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
	public const TEMPLATES = 'report-templates';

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
		$template = (new ReportParameters())->bind(template: $this->template(), values: ['administrationId' => $administrationId]);
		$period = new ReportPeriod(from: sprintf('%04d-01-01', $year), to: sprintf('%04d-12-31', $year));
		$generator = $this->container->get(ReportTemplateGenerator::class);
		if (($generator instanceof ReportTemplateGenerator) === false) {
			throw new RuntimeException('OpenRegister\'s report engine is not available');
		}

		$rendered = $generator->generate(template: $template, period: $period, format: 'json');
		$document = json_decode((string)($rendered['bytes'] ?? ''), true);
		if (is_array($document) === false) {
			throw new RuntimeException('The report engine answered no json for the template ' . self::SLUG);
		}

		return $document;
	}//end render()

	/**
	 * The installed `wpm-report` template's data.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the template is not installed.
	 */
	private function template(): array {
		if (class_exists('OCA\OpenRegister\Service\ObjectService') === false) {
			throw new RuntimeException('OpenRegister is not available to render the template ' . self::SLUG);
		}

		foreach ($this->templateRows() as $row) {
			$data = $this->toArray(row: $row);
			if (($data['slug'] ?? null) === self::SLUG) {
				return $data;
			}
		}

		throw new RuntimeException('The report template ' . self::SLUG . ' is not installed; reimport the humaniq register');
	}//end template()

	/**
	 * The report-templates objects with the template's slug, as the object service answers.
	 *
	 * @return array<int|string, mixed>
	 */
	private function templateRows(): array {
		$rows = $this->container->get('OCA\OpenRegister\Service\ObjectService')
			->setRegister(self::TEMPLATES)
			->setSchema(self::TEMPLATES)
			->findAll(['filters' => ['slug' => self::SLUG], 'limit' => 1]);

		return (is_array($rows) === true ? $rows : []);
	}//end templateRows()

	/**
	 * A row of the object service as an array.
	 *
	 * @param mixed $row An array, or an object entity.
	 *
	 * @return array<string, mixed>
	 */
	private function toArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			$row = $row->getObject();
		} else if ($row instanceof JsonSerializable) {
			$row = $row->jsonSerialize();
		}

		return (is_array($row) === true ? $row : []);
	}//end toArray()
}//end class
