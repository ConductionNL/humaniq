<?php

/**
 * ThirdPartyTemplateRender renders the shipped template through the engine.
 *
 * @category Tests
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
 * @spec openspec/changes/third-party-payments-template/specs/third-party-payments/spec.md#scenario-the-screen-and-the-route-read-the-engine
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ReportTemplateEngine;
use OCA\Humaniq\Service\ThirdPartyTemplateFigures;
use OCA\Humaniq\Service\ThirdPartyTemplateRender;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use OCA\Humaniq\Tests\Unit\Support\FakeReportEngine;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ThirdPartyTemplateRender::class)]
#[UsesClass(ThirdPartyTemplateFigures::class)]
#[UsesClass(ReportTemplateEngine::class)]
class ThirdPartyTemplateRenderTest extends TestCase {

	/**
	 * A store with the shipped templates and a few payments.
	 *
	 * @param bool $withTemplates Whether the templates are installed.
	 *
	 * @return FakeObjectStore
	 */
	private function store(bool $withTemplates): FakeObjectStore {
		$store = new FakeObjectStore();
		if ($withTemplates === true) {
			FakeReportEngine::seedShippedTemplates($store);
		}

		$store->seed('ThirdPartyPayment', 'p-1', ['administrationId' => 'ADM-001', 'payeeId' => 'payee-a', 'paidOn' => '2026-05-01', 'amount' => 300, 'expenseAllowance' => 20.5]);
		$store->seed('ThirdPartyPayment', 'p-2', ['administrationId' => 'ADM-001', 'payeeId' => 'payee-a', 'paidOn' => '2026-09-30', 'amount' => 100, 'expenseAllowance' => 0]);
		$store->seed('ThirdPartyPayment', 'p-3', ['administrationId' => 'ADM-002', 'payeeId' => 'payee-b', 'paidOn' => '2026-05-01', 'amount' => 999, 'expenseAllowance' => 0]);
		$store->seed('ThirdPartyPayment', 'p-4', ['administrationId' => 'ADM-001', 'payeeId' => 'payee-a', 'paidOn' => '2027-01-02', 'amount' => 999, 'expenseAllowance' => 0]);

		return $store;
	}//end store()

	/**
	 * The render for one administration and year.
	 *
	 * @param FakeObjectStore $store The store.
	 *
	 * @return ThirdPartyTemplateRender
	 */
	private function render(FakeObjectStore $store): ThirdPartyTemplateRender {
		return new ThirdPartyTemplateRender(container: new FakeContainer([
			'OCA\OpenRegister\Service\ObjectService' => $store,
			ReportTemplateGenerator::class => new FakeReportEngine($store),
		]));
	}//end render()

	/**
	 * The totals come from the template, for the administration and year only.
	 *
	 * @return void
	 */
	public function testTheTemplateRendersForTheAdministrationOverTheYear(): void {
		$totals = $this->render(store: $this->store(withTemplates: true))->totalsPerPayee(administrationId: 'ADM-001', year: 2026);

		self::assertSame(['payee-a' => ['cents' => 42050, 'first' => '2026-05-01', 'last' => '2026-09-30']], $totals);
	}//end testTheTemplateRendersForTheAdministrationOverTheYear()

	/**
	 * Without the installed template the render refuses.
	 *
	 * @return void
	 */
	public function testAMissingTemplateIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('third-party-payments');

		$this->render(store: $this->store(withTemplates: false))->totalsPerPayee(administrationId: 'ADM-001', year: 2026);
	}//end testAMissingTemplateIsRefused()
}//end class
