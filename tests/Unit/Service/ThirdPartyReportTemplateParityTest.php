<?php

/**
 * Parity of the `third-party-payments` template with the old report code.
 *
 * The old ThirdPartyReportService summed each payee's payments of one
 * administration and year itself. The template lets OpenRegister's report
 * engine do that; ThirdPartyTemplateFigures reads the render back. On one
 * fixture both must give the same totals per payee, in the same order.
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
 * @spec openspec/changes/third-party-payments-template/specs/third-party-payments/spec.md#scenario-the-template-gives-the-same-figures
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\Humaniq\Service\ThirdPartyReportService;
use OCA\Humaniq\Service\ThirdPartyTemplateFigures;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use OCA\Humaniq\Tests\Unit\Support\FakeReportEngine;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

#[CoversClass(ThirdPartyTemplateFigures::class)]
#[UsesClass(ThirdPartyReportService::class)]
class ThirdPartyReportTemplateParityTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/hr-report-templates.json';

	/**
	 * The payments of the fixture, by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $payments = [];

	/**
	 * The shipped template, with administrationId bound.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<string, mixed>
	 */
	private function template(string $administrationId): array {
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true, 512, JSON_THROW_ON_ERROR);
		foreach ($fragment['components']['objects'] as $object) {
			if (($object['slug'] ?? null) === 'third-party-payments') {
				$object['dataSource']['filters']['administrationId'] = $administrationId;
				return $object;
			}
		}

		self::fail('The register fragment ships no third-party-payments template.');
	}//end template()

	/**
	 * Add one payment to the fixture.
	 *
	 * @param string               $uuid    The payment's uuid.
	 * @param array<string, mixed> $payment Its fields, over the defaults.
	 *
	 * @return void
	 */
	private function payment(string $uuid, array $payment): void {
		$this->payments[$uuid] = array_merge(['administrationId' => 'ADM-001', 'payeeId' => 'payee-a', 'paidOn' => '2026-03-15', 'amount' => 100, 'expenseAllowance' => 0], $payment);
	}//end payment()

	/**
	 * Payments in and around the year, for two payees and another administration.
	 *
	 * @return void
	 */
	private function fixture(): void {
		$this->payment('a-1', ['amount' => 250.5, 'expenseAllowance' => 12.25]);
		$this->payment('a-2', ['paidOn' => '2026-11-02', 'amount' => 1000]);
		$this->payment('b-1', ['payeeId' => 'payee-b', 'paidOn' => '2026-01-01', 'amount' => 80.1, 'expenseAllowance' => 19.9]);
		$this->payment('b-2', ['payeeId' => 'payee-b', 'paidOn' => '2026-12-31', 'amount' => 40]);
		$this->payment('c-1', ['payeeId' => 'payee-c', 'paidOn' => '2026-03-15', 'amount' => 0.4]);
		$this->payment('no-payee', ['payeeId' => '', 'amount' => 999]);
		$this->payment('last-year', ['paidOn' => '2025-12-31', 'amount' => 999]);
		$this->payment('next-year', ['paidOn' => '2027-01-01', 'amount' => 999]);
		$this->payment('other-admin', ['administrationId' => 'ADM-002', 'amount' => 999]);
	}//end fixture()

	/**
	 * The old code's totals per payee for the fixture.
	 *
	 * @return array<string, array{cents: int, first: string, last: string}>
	 */
	private function oldTotals(): array {
		$gateway = $this->createStub(RecordStoreInterface::class);
		$gateway->method('findFiltered')->willReturnCallback(
			fn (string $schema, array $filters): array => array_values(array_filter(
				$this->payments,
				static fn (array $payment): bool => $schema === 'ThirdPartyPayment' && $payment['administrationId'] === $filters['administrationId']
			))
		);
		$service = new ThirdPartyReportService(gateway: $gateway, appConfig: $this->createStub(IAppConfig::class), logger: new NullLogger());

		return (new ReflectionMethod($service, 'totalsPerPayee'))->invoke($service, 'ADM-001', 2026);
	}//end oldTotals()

	/**
	 * The template's totals per payee for the fixture, through the fake engine.
	 *
	 * @return array<string, array{cents: int, first: string, last: string}>
	 */
	private function newTotals(): array {
		$store = new FakeObjectStore();
		foreach ($this->payments as $uuid => $payment) {
			$store->seed('ThirdPartyPayment', $uuid, $payment);
		}

		$rendered = (new FakeReportEngine($store))->generate(template: $this->template(administrationId: 'ADM-001'), period: new ReportPeriod(from: '2026-01-01', to: '2026-12-31'), format: 'json');

		return ThirdPartyTemplateFigures::totalsPerPayee(render: json_decode($rendered['bytes'], true, 512, JSON_THROW_ON_ERROR));
	}//end newTotals()

	/**
	 * The template gives the old totals per payee, in the old order.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheSameTotalsPerPayeeAsTheOldReport(): void {
		$this->fixture();

		$old = $this->oldTotals();
		self::assertSame(['payee-b', 'payee-a', 'payee-c'], array_keys($old));
		self::assertSame($old, $this->newTotals());
	}//end testTheTemplateGivesTheSameTotalsPerPayeeAsTheOldReport()

	/**
	 * The template's section is what ThirdPartyTemplateFigures reads.
	 *
	 * @return void
	 */
	public function testTheTemplateGroupsPerPayeeOverTheYear(): void {
		$template = $this->template(administrationId: 'ADM-001');

		self::assertSame('paidOn', $template['dateField']);
		self::assertSame('ThirdPartyPayment', $template['dataSource']['schema']);
		self::assertSame(ThirdPartyTemplateFigures::PER_PAYEE_SECTION, $template['sections'][0]['title']);
		self::assertSame('payeeId', $template['sections'][0]['groupBy']);
		self::assertSame(
			[['sum', 'amount'], ['sum', 'expenseAllowance'], ['min', 'paidOn'], ['max', 'paidOn']],
			array_map(static fn (array $metric): array => [$metric['metric'], $metric['field']], $template['sections'][0]['metrics'])
		);
	}//end testTheTemplateGroupsPerPayeeOverTheYear()

	/**
	 * A render without the section gives no totals.
	 *
	 * @return void
	 */
	public function testARenderWithoutTheSectionGivesNoTotals(): void {
		self::assertSame([], ThirdPartyTemplateFigures::totalsPerPayee(render: ['sections' => [['title' => 'Something else', 'table' => ['rows' => [['payee-a', 1, 0, '2026-01-01', '2026-01-01']]]]]]));
	}//end testARenderWithoutTheSectionGivesNoTotals()
}//end class
