<?php

/**
 * OpenRegister report engine stubs — test-only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `WpmTemplateRender` renders humaniq's `wpm-report` template through
 * openregister's report engine: it binds the template's parameters with
 * `ReportParameters`, builds a `ReportPeriod` and asks the container for the
 * `ReportTemplateGenerator`. In the standalone PHPUnit suite openregister is
 * absent, so these declare the public shape the class calls, matching
 * openregister main:
 *
 * - `ReportPeriod::__construct(string $from, string $to)`, both bounds inclusive
 * - `ReportParameters::bind(array $template, array $values): array`
 * - `ReportTemplateGenerator::generate(array $template, ReportPeriod $period, string $format): array`
 *
 * The stand-in `bind` replaces `{"$param": name}` markers in the data source's
 * filters, which is all the template uses. Tests inject a generator double.
 *
 * Loaded ONLY from tests/bootstrap.php, behind a class_exists() check, so the
 * real openregister classes always win on a live instance. Never in
 * composer.json's autoload map.
 *
 * @category Test
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Stub ReportPeriod: a period of whole days, both bounds inclusive.
 */
class ReportPeriod {

	/**
	 * Build the period.
	 *
	 * @param string $from The first day, Y-m-d.
	 * @param string $to   The last day, Y-m-d.
	 */
	public function __construct(public readonly string $from, public readonly string $to) {
	}//end __construct()
}//end class

/**
 * Stub ReportParameters: binds parameter values into the data source's filters.
 */
class ReportParameters {

	/**
	 * The template with every `{"$param": name}` marker in its data-source filters replaced.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $values   The parameter values.
	 *
	 * @return array<string, mixed>
	 */
	public function bind(array $template, array $values): array {
		foreach ((array)($template['dataSource']['filters'] ?? []) as $field => $value) {
			if (is_array($value) === true && isset($value['$param']) === true) {
				$template['dataSource']['filters'][$field] = ($values[$value['$param']] ?? null);
			}
		}

		return $template;
	}//end bind()
}//end class

/**
 * Stub ReportTemplateGenerator; tests inject a double.
 */
class ReportTemplateGenerator {

	/**
	 * Generate a report from a template over a period.
	 *
	 * @param array<string, mixed> $template The template object's data.
	 * @param ReportPeriod         $period   The period.
	 * @param string               $format   The output format.
	 *
	 * @return array{mime: string, filename: string, bytes: string}
	 */
	public function generate(array $template, ReportPeriod $period, string $format): array {
		return ['mime' => 'application/json', 'filename' => 'report.json', 'bytes' => '{"version":1,"sections":[]}'];
	}//end generate()
}//end class
