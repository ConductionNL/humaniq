<?php

/**
 * Humaniq ReportTemplateEngine
 *
 * The one way humaniq reaches OpenRegister's report engine: it finds an
 * installed report template by slug in OpenRegister's report-templates
 * register, renders it as json with the caller's rights, and reads the
 * objects a render needs beside it. WpmTemplateRender and
 * PayrollAuditReportService both render through it.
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
 * @spec openspec/changes/payroll-audit-report/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use JsonSerializable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Finds, renders and feeds report templates on OpenRegister's report engine.
 *
 * @spec openspec/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
 */
final class ReportTemplateEngine {

	/**
	 * OpenRegister's register and schema of report templates.
	 *
	 * @var string
	 */
	public const TEMPLATES = 'report-templates';

	/**
	 * OpenRegister's object service.
	 *
	 * @var string
	 */
	private const OBJECT_SERVICE = 'OCA\OpenRegister\Service\ObjectService';

	/**
	 * Build the engine access.
	 *
	 * @param ContainerInterface $container The server container, for OpenRegister's object service and report engine.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The installed template with this slug.
	 *
	 * @param string $slug The template's slug.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When OpenRegister or the template is not installed.
	 *
	 * @spec openspec/changes/payroll-audit-report/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
	 */
	public function installed(string $slug): array {
		foreach ($this->objects(query: ['register' => self::TEMPLATES, 'schema' => self::TEMPLATES, 'filters' => ['slug' => $slug], 'limit' => 1]) as $template) {
			if (($template['slug'] ?? null) === $slug) {
				return $template;
			}
		}

		throw new RuntimeException('The report template ' . $slug . ' is not installed; reimport the humaniq register');
	}//end installed()

	/**
	 * The engine's json render of a template with its parameters bound, decoded.
	 *
	 * @param array<string, mixed> $template The template, parameters bound.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the engine is not available or answers no json.
	 *
	 * @spec openspec/changes/payroll-audit-report/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
	 */
	public function rendered(array $template, ReportPeriod $period): array {
		$generator = $this->container->get(ReportTemplateGenerator::class);
		if (($generator instanceof ReportTemplateGenerator) === false) {
			throw new RuntimeException('OpenRegister\'s report engine is not available');
		}

		$document = json_decode((string)($generator->generate(template: $template, period: $period, format: 'json')['bytes'] ?? ''), true);
		if (is_array($document) === false) {
			throw new RuntimeException('The report engine answered no json for the template ' . (string)($template['slug'] ?? ''));
		}

		return $document;
	}//end rendered()

	/**
	 * Objects of one schema, as arrays.
	 *
	 * @param array{register: string, schema: string, filters: array<string, mixed>, limit: int} $query What to read.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 *
	 * @spec openspec/changes/payroll-audit-report/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
	 */
	public function objects(array $query): array {
		$rows = $this->objectService()->setRegister($query['register'])->setSchema($query['schema'])
			->findAll(['filters' => $query['filters'], 'limit' => $query['limit']]);

		return array_values(array_map(fn (mixed $row): array => $this->toArray(row: $row), (is_array($rows) === true ? $rows : [])));
	}//end objects()

	/**
	 * One object as an array; empty when it does not exist.
	 *
	 * @param ObjectFindOptions $where Its register and schema.
	 * @param string            $id    The object.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 *
	 * @spec openspec/changes/payroll-audit-report/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
	 */
	public function object(ObjectFindOptions $where, string $id): array {
		return $this->toArray(row: $this->objectService()->find(id: $id, options: $where));
	}//end object()

	/**
	 * OpenRegister's object service.
	 *
	 * @return mixed
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 */
	private function objectService(): mixed {
		if (class_exists(self::OBJECT_SERVICE) === false) {
			throw new RuntimeException('OpenRegister is not available to render report templates');
		}

		return $this->container->get(self::OBJECT_SERVICE);
	}//end objectService()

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
