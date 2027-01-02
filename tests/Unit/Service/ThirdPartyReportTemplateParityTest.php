<?php

/**
 * Parity of the `third-party-payments` template with the old report code.
 *
 * The old Ib47MessageAdapter summed each payee's payments of one
 * administration and year itself (totalsPerPayee(), removed once this test
 * was green). Its output for the fixture below is recorded in OLD_TOTALS,
 * taken by running that code on this fixture at commit 802ca2a. The template
 * lets OpenRegister's report engine do the sum; ThirdPartyTemplateFigures
 * reads the render back, and must give the same totals in the same order.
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
 * @spec openspec/specs/third-party-payments/spec.md#scenario-the-template-gives-the-same-figures
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ThirdPartyTemplateFigures;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use OCA\Humaniq\Tests\Unit\Support\FakeReportEngine;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ThirdPartyTemplateFigures::class)]
class ThirdPartyReportTemplateParityTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/hr-report-templates.json';

	/**
	 * The old totalsPerPayee() output for the fixture, recorded at 802ca2a.
	 *
	 * @var array<string, array{cents: int, first: string, last: string}>
	 */
	private const OLD_TOTALS = [
		'payee-b' => ['cents' => 14000, 'first' => '2026-01-01', 'last' => '2026-12-31'],
		'payee-a' => ['cents' => 126275, 'first' => '2026-03-15', 'last' => '2026-11-02'],
		'payee-c' => ['cents' => 40, 'first' => '2026-03-15', 'last' => '2026-03-15'],
	];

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

		return (new ThirdPartyTemplateFigures())->totalsPerPayee(render: json_decode($rendered['bytes'], true, 512, JSON_THROW_ON_ERROR));
	}//end newTotals()

	/**
	 * The template gives the old totals per payee, in the old order.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheSameTotalsPerPayeeAsTheOldReport(): void {
		$this->fixture();

		self::assertSame(self::OLD_TOTALS, $this->newTotals());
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
			[['sum', 'amount'], ['sum', 'expenseAllowance']],
			array_map(static fn (array $metric): array => [$metric['metric'], $metric['field']], $template['sections'][0]['metrics'])
		);
		self::assertSame(ThirdPartyTemplateFigures::PAYMENT_DATES_SECTION, $template['sections'][1]['title']);
		self::assertSame('rows', $template['sections'][1]['type']);
		self::assertSame(['payeeId', 'paidOn'], array_column($template['sections'][1]['columns'], 'field'));
	}//end testTheTemplateGroupsPerPayeeOverTheYear()

	/**
	 * The first and last dates are the date strings of the payment rows, not
	 * the numbers a grouped min or max would give.
	 *
	 * @return void
	 */
	public function testTheDatesComeFromThePaymentRows(): void {
		$render = [
			'sections' => [
				['title' => ThirdPartyTemplateFigures::PER_PAYEE_SECTION, 'table' => ['rows' => [['payee-a', 150, 10.5], ['payee-b', 20, 0]]]],
				['title' => ThirdPartyTemplateFigures::PAYMENT_DATES_SECTION, 'table' => ['rows' => [['payee-b', '2026-02-01'], ['payee-a', '2026-11-30'], ['payee-a', '2026-03-15'], ['', '2026-01-01']]]],
			],
		];

		self::assertSame(
			[
				'payee-b' => ['cents' => 2000, 'first' => '2026-02-01', 'last' => '2026-02-01'],
				'payee-a' => ['cents' => 16050, 'first' => '2026-03-15', 'last' => '2026-11-30'],
			],
			(new ThirdPartyTemplateFigures())->totalsPerPayee(render: $render)
		);
	}//end testTheDatesComeFromThePaymentRows()

	/**
	 * A payment dates list cut at its limit is refused, so no date is guessed.
	 *
	 * @return void
	 */
	public function testACutPaymentDatesListIsRefused(): void {
		$render = [
			'sections' => [
				['title' => ThirdPartyTemplateFigures::PER_PAYEE_SECTION, 'table' => ['rows' => [['payee-a', 150, 0]]]],
				['title' => ThirdPartyTemplateFigures::PAYMENT_DATES_SECTION, 'table' => ['rows' => [['payee-a', '2026-03-15'], ['Showing the first 1 of 2 objects (limit 1).']]]],
			],
		];

		$this->expectException(RuntimeException::class);
		(new ThirdPartyTemplateFigures())->totalsPerPayee(render: $render);
	}//end testACutPaymentDatesListIsRefused()

	/**
	 * A render without the per-payee section is refused, never read as no payments.
	 *
	 * @return void
	 */
	public function testARenderWithoutThePerPayeeSectionIsRefused(): void {
		$this->expectException(RuntimeException::class);
		(new ThirdPartyTemplateFigures())->totalsPerPayee(render: ['sections' => [['title' => 'Something else', 'table' => ['rows' => [['payee-a', 1, 0]]]]]]);
	}//end testARenderWithoutThePerPayeeSectionIsRefused()

	/**
	 * A section that is present but empty still means no payments.
	 *
	 * @return void
	 */
	public function testAnEmptyPerPayeeSectionGivesNoTotals(): void {
		self::assertSame([], (new ThirdPartyTemplateFigures())->totalsPerPayee(render: ['sections' => [['title' => 'Payments per payee', 'table' => ['rows' => []]]]]));
	}//end testAnEmptyPerPayeeSectionGivesNoTotals()
}//end class
