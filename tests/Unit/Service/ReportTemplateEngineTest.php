<?php

/**
 * Tests for ReportTemplateEngine.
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

use OCA\Humaniq\Service\ReportTemplateEngine;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Finding, rendering and reading through OpenRegister's report engine.
 */
class ReportTemplateEngineTest extends TestCase {

	/**
	 * An engine access over a store and an engine double that answers the given bytes.
	 *
	 * @param FakeObjectStore $store The object store.
	 * @param string          $bytes The engine's answer.
	 *
	 * @return ReportTemplateEngine
	 */
	private function engine(FakeObjectStore $store, string $bytes): ReportTemplateEngine {
		$generator = $this->createMock(ReportTemplateGenerator::class);
		$generator->method('generate')->willReturn(['mime' => 'application/json', 'filename' => 'r.json', 'bytes' => $bytes]);

		return new ReportTemplateEngine(container: new FakeContainer([
			'OCA\OpenRegister\Service\ObjectService' => $store,
			ReportTemplateGenerator::class => $generator,
		]));
	}//end engine()

	/**
	 * The installed template is found by its slug, and a missing one is refused by name.
	 *
	 * @return void
	 */
	public function testFindsTheInstalledTemplateBySlug(): void {
		$store = new FakeObjectStore();
		$store->seed('report-templates', 'tpl-1', ['slug' => 'one', 'name' => 'One']);
		$engine = $this->engine(store: $store, bytes: '{}');

		self::assertSame('One', $engine->installed(slug: 'one')['name']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('two is not installed');
		$engine->installed(slug: 'two');
	}//end testFindsTheInstalledTemplateBySlug()

	/**
	 * The render is the engine's json, decoded; an answer that is not json is refused.
	 *
	 * @return void
	 */
	public function testDecodesTheRenderAndRefusesAnythingElse(): void {
		$period = new ReportPeriod(from: '2026-01-01', to: '2026-12-31');

		self::assertSame(['sections' => []], $this->engine(store: new FakeObjectStore(), bytes: '{"sections":[]}')->rendered(template: ['slug' => 'one'], period: $period));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no json for the template one');
		$this->engine(store: new FakeObjectStore(), bytes: 'not json')->rendered(template: ['slug' => 'one'], period: $period);
	}//end testDecodesTheRenderAndRefusesAnythingElse()

	/**
	 * Objects are read filtered and limited, and one object by id, empty when it is missing.
	 *
	 * @return void
	 */
	public function testReadsObjectsAndOneObject(): void {
		$store = new FakeObjectStore();
		$store->seed('Payslip', 'ps-1', ['payrollRunId' => 'run-1']);
		$store->seed('Payslip', 'ps-2', ['payrollRunId' => 'run-1']);
		$store->seed('Payslip', 'ps-3', ['payrollRunId' => 'run-2']);
		$engine = $this->engine(store: $store, bytes: '{}');

		$rows = $engine->objects(query: ['register' => 'humaniq', 'schema' => 'Payslip', 'filters' => ['payrollRunId' => 'run-1'], 'limit' => 10]);
		self::assertSame(['ps-1', 'ps-2'], array_column($rows, 'id'));
		self::assertCount(1, $engine->objects(query: ['register' => 'humaniq', 'schema' => 'Payslip', 'filters' => [], 'limit' => 1]));

		self::assertSame('run-2', $engine->object(where: new ObjectFindOptions(register: 'humaniq', schema: 'Payslip'), id: 'ps-3')['payrollRunId']);
		self::assertSame([], $engine->object(where: new ObjectFindOptions(register: 'humaniq', schema: 'Payslip'), id: 'ps-missing'));
	}//end testReadsObjectsAndOneObject()
}//end class
