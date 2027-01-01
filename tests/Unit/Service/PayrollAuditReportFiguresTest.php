<?php

/**
 * Tests for PayrollAuditReportFigures.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayrollAuditReportFigures;
use PHPUnit\Framework\TestCase;

/**
 * Scenario: A report assembles the full provenance picture.
 */
class PayrollAuditReportFiguresTest extends TestCase {

	/**
	 * A calculated run.
	 *
	 * @var array<string, mixed>
	 */
	private const RUN = [
		'id' => 'run-1',
		'period' => '2026-11',
		'engineVersion' => 'nl-2026@3.2.0',
		'calculatedAt' => '2026-11-25T10:00:00+00:00',
	];

	/**
	 * The engine's render with both chain sections.
	 *
	 * @param bool|null $payslipsValid The payslip chain's verdict.
	 * @param bool|null $runValid      The run chain's verdict.
	 *
	 * @return array<string, mixed>
	 */
	private function render(?bool $payslipsValid, ?bool $runValid): array {
		return [
			'sections' => [
				['title' => 'Payslips in the run', 'type' => 'total', 'groups' => [['key' => 'total', 'value' => 3]]],
				[
					'title' => PayrollAuditReportFigures::PAYSLIP_CHAIN,
					'type' => 'audit-chain',
					'auditChain' => ['valid' => $payslipsValid, 'entriesVerified' => 9, 'brokenAt' => null, 'range' => ['from' => 10, 'to' => 40]],
				],
				[
					'title' => PayrollAuditReportFigures::RUN_CHAIN,
					'type' => 'audit-chain',
					'auditChain' => ['valid' => $runValid, 'entriesVerified' => 2, 'brokenAt' => null, 'range' => ['from' => 5, 'to' => 41]],
				],
			],
		];
	}//end render()

	/**
	 * Three engine-produced payslips of the run.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function payslips(): array {
		return [
			['id' => 'ps-1', 'employeeId' => 'emp-1', 'payrollRunId' => 'run-1', 'engineInputSnapshot' => '{"grossMonthlySalaryCents":400000}'],
			['id' => 'ps-2', 'employeeId' => 'emp-2', 'payrollRunId' => 'run-1', 'engineInputSnapshot' => '{"grossMonthlySalaryCents":350000}'],
			['id' => 'ps-3', 'employeeId' => 'emp-3', 'payrollRunId' => 'run-1', 'engineInputSnapshot' => ['taxTableColor' => 'wit', 'grossMonthlySalaryCents' => 300000]],
		];
	}//end payslips()

	/**
	 * Every payslip carries its run's engine version and calculation time and its own snapshot.
	 *
	 * @return void
	 */
	public function testNamesEveryPayslipsProvenance(): void {
		$report = (new PayrollAuditReportFigures())->report(render: $this->render(payslipsValid: true, runValid: true), subject: ['run' => self::RUN, 'payslips' => $this->payslips()]);

		self::assertSame('run-1', $report['runId']);
		self::assertSame('2026-11', $report['period']);
		self::assertCount(3, $report['payslips']);
		self::assertSame(['ps-1', 'ps-2', 'ps-3'], array_column($report['payslips'], 'payslipId'));
		self::assertSame(['emp-1', 'emp-2', 'emp-3'], array_column($report['payslips'], 'employeeId'));
		foreach ($report['payslips'] as $payslip) {
			self::assertSame('nl-2026@3.2.0', $payslip['engineVersion']);
			self::assertSame('2026-11-25T10:00:00+00:00', $payslip['calculatedAt']);
		}

		self::assertSame('{"grossMonthlySalaryCents":400000}', $report['payslips'][0]['engineInputSnapshot']);
		// A snapshot the mapper already decoded is written back as canonical JSON, keys sorted.
		self::assertSame('{"grossMonthlySalaryCents":300000,"taxTableColor":"wit"}', $report['payslips'][2]['engineInputSnapshot']);
	}//end testNamesEveryPayslipsProvenance()

	/**
	 * The chain verdicts of both sections, and the audit-trail entries they cover, are in the report.
	 *
	 * @return void
	 */
	public function testIncludesTheChainCheckAndTheAuditTrailScope(): void {
		$report = (new PayrollAuditReportFigures())->report(render: $this->render(payslipsValid: true, runValid: true), subject: ['run' => self::RUN, 'payslips' => $this->payslips()]);

		self::assertTrue($report['chainVerification']['valid']);
		self::assertSame(9, $report['chainVerification']['payslips']['entriesVerified']);
		self::assertSame(['entries' => 9, 'range' => ['from' => 10, 'to' => 40]], $report['auditTrail']['payslips']);
		self::assertSame(['entries' => 2, 'range' => ['from' => 5, 'to' => 41]], $report['auditTrail']['run']);
	}//end testIncludesTheChainCheckAndTheAuditTrailScope()

	/**
	 * One broken chain makes the whole verification fail; a missing check leaves it undecided.
	 *
	 * @return void
	 */
	public function testABrokenOrMissingChainIsNeverReportedValid(): void {
		$figures = new PayrollAuditReportFigures();

		self::assertFalse($figures->report(render: $this->render(payslipsValid: true, runValid: false), subject: ['run' => self::RUN, 'payslips' => $this->payslips()])['chainVerification']['valid']);
		self::assertNull($figures->report(render: $this->render(payslipsValid: null, runValid: true), subject: ['run' => self::RUN, 'payslips' => $this->payslips()])['chainVerification']['valid']);

		$withoutChains = $figures->report(render: ['sections' => []], subject: ['run' => self::RUN, 'payslips' => $this->payslips()]);
		self::assertNull($withoutChains['chainVerification']['valid']);
		self::assertNull($withoutChains['chainVerification']['run']);
		self::assertSame(['entries' => 0, 'range' => null], $withoutChains['auditTrail']['payslips']);
	}//end testABrokenOrMissingChainIsNeverReportedValid()

	/**
	 * The section titles the figures look for are the ones the shipped template uses.
	 *
	 * @return void
	 */
	public function testReadsTheSectionsTheShippedTemplateHas(): void {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-report-templates.json'), true, 512, JSON_THROW_ON_ERROR);
		$templates = array_column($fragment['components']['objects'], null, 'slug');
		$sections = array_column($templates['payroll-audit-report']['sections'], null, 'key');

		self::assertSame(['audit-chain', PayrollAuditReportFigures::PAYSLIP_CHAIN], [$sections['payslipChain']['type'], $sections['payslipChain']['title']]);
		self::assertSame(['audit-chain', PayrollAuditReportFigures::RUN_CHAIN], [$sections['runChain']['type'], $sections['runChain']['title']]);
		self::assertSame(['payrollRunId' => ['$param' => 'payrollRunId']], $templates['payroll-audit-report']['dataSource']['filters']);
		self::assertSame('PayrollRun', $sections['runChain']['schema']);
	}//end testReadsTheSectionsTheShippedTemplateHas()
}//end class
