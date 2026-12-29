<?php

/**
 * Humaniq PayrollAuditReportFigures
 *
 * Assembles the `auditReport` of one payroll run from the engine's json render
 * of the report template `payroll-audit-report` and the run's own payslips.
 * The engine gives the payslip count, the count per engine version and the
 * audit-trail chain check of the payslips and of the run. The engine cannot
 * list rows yet, so each payslip's engine version, calculation time and input
 * snapshot are read from the run and the payslips here.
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

/**
 * The audit report of one payroll run, from the engine's render and the run's payslips.
 *
 * @spec openspec/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
 */
final class PayrollAuditReportFigures {

	/**
	 * The template's section that checks the chain of the run's payslips.
	 *
	 * @var string
	 */
	public const PAYSLIP_CHAIN = 'Audit-trail chain of the payslips';

	/**
	 * The template's section that checks the chain of the run itself.
	 *
	 * @var string
	 */
	public const RUN_CHAIN = 'Audit-trail chain of the payroll run';

	/**
	 * The audit report.
	 *
	 * @param array<string, mixed>                                                        $render  The engine's json render of the template, decoded.
	 * @param array{run: array<string, mixed>, payslips: list<array<string, mixed>>} $subject The PayrollRun object and its Payslip objects.
	 *
	 * @return array{runId: string, period: string|null, payslips: list<array<string, string|null>>, chainVerification: array<string, mixed>, auditTrail: array<string, mixed>}
	 *
	 * @spec openspec/changes/payroll-audit-report/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
	 */
	public function report(array $render, array $subject): array {
		$run = $subject['run'];
		$checks = [
			'payslips' => $this->chain(render: $render, title: self::PAYSLIP_CHAIN),
			'run' => $this->chain(render: $render, title: self::RUN_CHAIN),
		];

		return [
			'runId' => $this->idOf(row: $run) ?? '',
			'period' => $this->text(value: $run['period'] ?? null),
			'payslips' => array_map(fn (array $payslip): array => $this->provenance(run: $run, payslip: $payslip), array_values($subject['payslips'])),
			'chainVerification' => $checks + ['valid' => $this->valid(checks: array_values($checks))],
			'auditTrail' => array_map(fn (?array $check): array => $this->scope(check: $check), $checks),
		];
	}//end report()

	/**
	 * One payslip's provenance: its run's engine version and calculation time, and its own input snapshot.
	 *
	 * @param array<string, mixed> $run     The PayrollRun object.
	 * @param array<string, mixed> $payslip The Payslip object.
	 *
	 * @return array{payslipId: string, employeeId: string|null, engineVersion: string|null, calculatedAt: string|null, engineInputSnapshot: string|null}
	 */
	private function provenance(array $run, array $payslip): array {
		return [
			'payslipId' => $this->idOf(row: $payslip) ?? '',
			'employeeId' => $this->text(value: $payslip['employeeId'] ?? null),
			'engineVersion' => $this->text(value: $run['engineVersion'] ?? null),
			'calculatedAt' => $this->text(value: $run['calculatedAt'] ?? null),
			'engineInputSnapshot' => $this->snapshot(value: $payslip['engineInputSnapshot'] ?? null),
		];
	}//end provenance()

	/**
	 * An object's id, from its data or its metadata.
	 *
	 * @param array<string, mixed> $row The object.
	 *
	 * @return string|null
	 */
	private function idOf(array $row): ?string {
		return $this->text(value: $row['id'] ?? ($row['@self']['id'] ?? null));
	}//end idOf()

	/**
	 * The chain check of the section with this title, or null when the render has none.
	 *
	 * @param array<string, mixed> $render The render.
	 * @param string               $title  The section's title.
	 *
	 * @return array<string, mixed>|null
	 */
	private function chain(array $render, string $title): ?array {
		foreach ((array)($render['sections'] ?? []) as $section) {
			if (is_array($section) === true && ($section['title'] ?? null) === $title && is_array($section['auditChain'] ?? null) === true) {
				return $section['auditChain'];
			}
		}

		return null;
	}//end chain()

	/**
	 * Both checks together: false when one is broken, null when one is missing or verified nothing, true otherwise.
	 *
	 * @param list<array<string, mixed>|null> $checks The checks.
	 *
	 * @return bool|null
	 */
	private function valid(array $checks): ?bool {
		$valid = true;
		foreach ($checks as $check) {
			$result = ($check['valid'] ?? null);
			if ($result === false) {
				return false;
			}

			if ($result !== true) {
				$valid = null;
			}
		}

		return $valid;
	}//end valid()

	/**
	 * The audit-trail entries a check covered: how many, and their id range.
	 *
	 * @param array<string, mixed>|null $check The check.
	 *
	 * @return array{entries: int, range: array<string, mixed>|null}
	 */
	private function scope(?array $check): array {
		return [
			'entries' => (int)($check['entriesVerified'] ?? 0),
			'range' => (is_array($check['range'] ?? null) === true ? $check['range'] : null),
		];
	}//end scope()

	/**
	 * The input snapshot as stored: canonical JSON, also when it arrives decoded.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null
	 */
	private function snapshot(mixed $value): ?string {
		if (is_array($value) === true) {
			ksort($value);
			return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
		}

		return $this->text(value: $value);
	}//end snapshot()

	/**
	 * A scalar as a string; null for null or an empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function text(mixed $value): ?string {
		if (is_scalar($value) === false || (string)$value === '') {
			return null;
		}

		return (string)$value;
	}//end text()
}//end class
