<?php

/**
 * The register Repair import seeds every demo object exactly once.
 *
 * OpenRegister's seed import finds a stored seed object per schema by its
 * `@self.slug` and updates it instead of creating a second one. So a seed
 * that runs twice yields each object exactly once as long as every seed
 * object Humaniq ships carries a slug and no slug is used twice for the same
 * register and schema, across the base register, its register.d fragments
 * and the mock register. This test holds that half of the guarantee.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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
 * @spec openspec/specs/abp-aansluiting/spec.md
 * @spec openspec/specs/aor-ambtenarenrecht/spec.md
 * @spec openspec/specs/functiehuis-hr21/spec.md
 * @spec openspec/specs/leave-management/spec.md
 * @spec openspec/specs/offboarding-wizard/spec.md
 * @spec openspec/specs/onboarding-wizard/spec.md
 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
 * @spec openspec/specs/performance-review-cycles/spec.md
 * @spec openspec/specs/performance-reviews/spec.md
 * @spec openspec/specs/recruiting-applications/spec.md
 * @spec openspec/specs/recruiting-vacancies/spec.md
 * @spec openspec/specs/time-attendance/spec.md
 * @spec openspec/specs/verzuim-analytics-widgets/spec.md
 * @spec openspec/specs/verzuim-wvp/spec.md
 * @spec openspec/specs/wnt-disclosure/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Every shipped seed object carries a slug that is unique per register and schema.
 */
class SeedIdempotencyTest extends TestCase {

	/**
	 * The register files the Repair import reads, relative to the app root.
	 *
	 * @return list<string>
	 */
	private function registerFiles(): array {
		$root = dirname(__DIR__, 3);
		$files = ['lib/Settings/humaniq_register.json', 'lib/Settings/humaniq_mock_register.json'];
		foreach (glob($root . '/lib/Settings/{register.d,demo.d}/*.json', GLOB_BRACE) ?: [] as $fragment) {
			$files[] = substr($fragment, strlen($root) + 1);
		}

		return $files;
	}//end registerFiles()

	/**
	 * Every seed object, keyed by the file it comes from.
	 *
	 * @return list<array{file: string, object: array<string, mixed>}>
	 */
	private function seedObjects(): array {
		$seeds = [];
		foreach ($this->registerFiles() as $file) {
			$raw = file_get_contents(dirname(__DIR__, 3) . '/' . $file);
			self::assertNotFalse($raw, $file);
			$register = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
			foreach (($register['components']['objects'] ?? []) as $object) {
				$seeds[] = ['file' => $file, 'object' => $object];
			}
		}

		return $seeds;
	}//end seedObjects()

	/**
	 * The import has seed objects to check at all.
	 *
	 * @return void
	 */
	public function testTheRegisterShipsSeedObjects(): void {
		self::assertGreaterThan(100, count($this->seedObjects()));
	}//end testTheRegisterShipsSeedObjects()

	/**
	 * A seed object without a slug would be created again on every import.
	 *
	 * @return void
	 */
	public function testEverySeedObjectCarriesASchemaAndASlug(): void {
		foreach ($this->seedObjects() as $seed) {
			$self = ($seed['object']['@self'] ?? []);
			self::assertNotSame('', trim((string) ($self['schema'] ?? '')), $seed['file'] . ': a seed object names no schema');
			self::assertNotSame('', trim((string) ($self['slug'] ?? '')), $seed['file'] . ': a ' . ($self['schema'] ?? '?') . ' seed has no slug');
		}
	}//end testEverySeedObjectCarriesASchemaAndASlug()

	/**
	 * Two seeds with one slug in one schema would collapse into one object, or the second would get a new slug and be duplicated.
	 *
	 * @return void
	 */
	public function testNoSlugIsSeededTwiceForOneSchema(): void {
		$seen = [];
		foreach ($this->seedObjects() as $seed) {
			$self = $seed['object']['@self'];
			$key = strtolower(($self['register'] ?? 'humaniq') . '/' . $self['schema'] . '/' . $self['slug']);
			self::assertArrayNotHasKey($key, $seen, $key . ' is seeded in ' . ($seen[$key] ?? '') . ' and again in ' . $seed['file']);
			$seen[$key] = $seed['file'];
		}
	}//end testNoSlugIsSeededTwiceForOneSchema()

	/**
	 * The four wage tax filings are seeded once each, so a second import
	 * upserts them by slug and never adds a fifth.
	 *
	 * @spec openspec/specs/loonaangifte-filing-lifecycle/spec.md
	 *
	 * @return void
	 */
	public function testTheFourFilingsAreSeededOnce(): void {
		$slugs = [];
		foreach ($this->seedObjects() as $seed) {
			// The mock register is a separate demo import, not the seed.
			if (($seed['object']['@self']['schema'] ?? null) === 'LoonaangifteFiling' && $seed['file'] !== 'lib/Settings/humaniq_mock_register.json') {
				$slugs[] = (string) $seed['object']['@self']['slug'];
			}
		}

		self::assertCount(4, $slugs);
		self::assertSame($slugs, array_values(array_unique($slugs)));
	}//end testTheFourFilingsAreSeededOnce()

	/**
	 * The seed objects with one slug, whatever file carries them.
	 *
	 * @param string $slug The seed slug.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function seedsWithSlug(string $slug): array {
		$found = [];
		foreach ($this->seedObjects() as $seed) {
			if (($seed['object']['@self']['slug'] ?? null) === $slug) {
				$found[] = $seed['object'];
			}
		}

		return $found;
	}//end seedsWithSlug()

	/**
	 * The 2026 review cycle is seeded once, open (REQ-PRC-003).
	 *
	 * @spec openspec/specs/performance-review-cycles/spec.md#requirement-seed-data-shall-provide-one-open-2026-cycle-req-prc-003
	 *
	 * @return void
	 */
	public function testTheReviewCycleIsSeededOnceAndOpen(): void {
		$cycles = $this->seedsWithSlug('review-cycle-2026');
		self::assertCount(1, $cycles);
		self::assertSame('ReviewCycle', $cycles[0]['@self']['schema']);
		self::assertSame('open', $cycles[0]['status']);
	}//end testTheReviewCycleIsSeededOnceAndOpen()

	/**
	 * The three Asset seeds and the two AssetAssignment seeds are seeded
	 * once each, under their schema, so a second import finds them again.
	 *
	 * @spec openspec/specs/asset-management/spec.md
	 *
	 * @return void
	 */
	public function testTheAssetsAndAssignmentsAreSeededOnce(): void {
		$expected = [
			'asset-laptop-latitude' => 'Asset',
			'asset-telefoon-fairphone' => 'Asset',
			'asset-bus-transit' => 'Asset',
			'assetassignment-visser-bus' => 'AssetAssignment',
			'assetassignment-jansen-telefoon' => 'AssetAssignment',
		];
		foreach ($expected as $slug => $schema) {
			$seeds = $this->seedsWithSlug($slug);
			self::assertCount(1, $seeds, $slug . ' is seeded exactly once');
			self::assertSame($schema, $seeds[0]['@self']['schema']);
		}
	}//end testTheAssetsAndAssignmentsAreSeededOnce()

	/**
	 * The seeded net-pay batch is seeded once and totals the seeded payslip's net pay.
	 *
	 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
	 *
	 * @return void
	 */
	public function testThePaymentBatchIsSeededOnceAndTotalsTheSeededNetPay(): void {
		$batches = $this->seedsWithSlug('paybatch-2026-05-adm-001');
		self::assertCount(1, $batches);
		$payslips = $this->seedsWithSlug('payslip-jansen-2026-05');
		self::assertCount(1, $payslips);
		self::assertEqualsWithDelta((float) $payslips[0]['nettoPay'], (float) $batches[0]['totalAmount'], 0.001);
	}//end testThePaymentBatchIsSeededOnceAndTotalsTheSeededNetPay()

	/**
	 * The seeded jaaropgaaf and loonstrook exist once, and the jaaropgaaf totals the one seeded payslip.
	 *
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md
	 *
	 * @return void
	 */
	public function testTheJaaropgaafAndLoonstrookAreSeededOnceAndTotalTheSeededPayslip(): void {
		$statements = $this->seedsWithSlug('jaaropgaaf-jansen-2026');
		self::assertCount(1, $statements);
		self::assertSame('Jaaropgaaf', $statements[0]['@self']['schema']);
		$loonstrook = $this->seedsWithSlug('gendoc-loonstrook-jansen-2026-05');
		self::assertCount(1, $loonstrook);
		self::assertSame('@ref:payslip-jansen-2026-05', $loonstrook[0]['payslipId']);

		$payslips = $this->seedsWithSlug('payslip-jansen-2026-05');
		self::assertCount(1, $payslips);
		$statement = $statements[0];
		self::assertSame(1, $statement['payPeriodCount']);
		self::assertSame($payslips[0]['employeeId'], $statement['employeeId']);
		self::assertEqualsWithDelta((float) $payslips[0]['grossPay'], (float) $statement['totalGrossPay'], 0.001);
		self::assertEqualsWithDelta((float) $payslips[0]['loonheffing'], (float) $statement['totalLoonheffing'], 0.001);
		self::assertEqualsWithDelta((float) $payslips[0]['nettoPay'], (float) $statement['totalNettoPay'], 0.001);
	}//end testTheJaaropgaafAndLoonstrookAreSeededOnceAndTotalTheSeededPayslip()

	/**
	 * Every IBAN a seeded employee carries is an obvious placeholder (NL00BANK...), never a real account.
	 *
	 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
	 *
	 * @return void
	 */
	public function testSeededEmployeesCarryPlaceholderIbans(): void {
		$withIban = 0;
		foreach ($this->seedObjects() as $seed) {
			$object = $seed['object'];
			if (($object['@self']['schema'] ?? '') !== 'Employee' || isset($object['iban']) === false) {
				continue;
			}

			$withIban++;
			self::assertStringStartsWith('NL00BANK', (string) $object['iban'], $object['@self']['slug'] . ' carries a non-placeholder IBAN');
		}

		self::assertGreaterThan(0, $withIban);
	}//end testSeededEmployeesCarryPlaceholderIbans()

	/**
	 * The example hierarchy's three units and three placements are seeded
	 * once each, so a second import upserts them by slug.
	 *
	 * @spec openspec/specs/org-chart-basic/spec.md#REQ-ORG-008
	 *
	 * @return void
	 */
	public function testTheOrgHierarchyIsSeededOnce(): void {
		$expected = [
			'OrgUnit' => ['orgunit-directie', 'orgunit-consultancy', 'orgunit-backoffice'],
			'OrgAssignment' => ['orgassignment-jansen-consultancy', 'orgassignment-devries-backoffice', 'orgassignment-bakker-consultancy'],
		];
		foreach ($expected as $schema => $slugs) {
			foreach ($slugs as $slug) {
				$found = $this->seedsWithSlug($slug);
				self::assertCount(1, $found, $slug);
				self::assertSame($schema, $found[0]['@self']['schema']);
			}
		}
	}//end testTheOrgHierarchyIsSeededOnce()

	/**
	 * The two approved runs and the three pension filings are seeded once
	 * each, so a second import upserts them by slug.
	 *
	 * @spec openspec/specs/pension-filing-upa-mvp/spec.md#REQ-PFU-007
	 *
	 * @return void
	 */
	public function testThePensionRunsAndFilingsAreSeededOnce(): void {
		foreach (['payrollrun-2026-05', 'payrollrun-2026-06'] as $slug) {
			$runs = $this->seedsWithSlug($slug);
			self::assertCount(1, $runs, $slug);
			self::assertSame('PayrollRun', $runs[0]['@self']['schema']);
			self::assertSame('approved', $runs[0]['status']);
		}

		foreach (['pensionfiling-2026-05-abp', 'pensionfiling-2026-06-abp', 'pensionfiling-2026-05-spw'] as $slug) {
			$filings = $this->seedsWithSlug($slug);
			self::assertCount(1, $filings, $slug);
			self::assertSame('PensionFiling', $filings[0]['@self']['schema']);
		}
	}//end testThePensionRunsAndFilingsAreSeededOnce()

	/**
	 * The admin login seeds (employee, leave request, payslip, plus the two stamped records) each exist once,
	 * so a second import upserts them by slug and the admin stamp is never doubled.
	 *
	 * @spec openspec/specs/mijn-hr-self-service/spec.md#REQ-MHS-006
	 *
	 * @return void
	 */
	public function testTheAdminLoginSeedsExistOnceEachAndCarryOneAdminStamp(): void {
		$expected = [
			'employee-jansen'          => 'nextcloudUserId',
			'leave-jansen-zomer'       => 'userId',
			'payslip-jansen-2026-05'   => 'userId',
			'timesheet-jansen-2026-05' => 'userId',
			'expense-jansen-hotel'     => 'userId',
		];
		$found    = [];

		foreach ($this->seedObjects() as $seed) {
			$slug = (string) ($seed['object']['@self']['slug'] ?? '');
			if ($seed['file'] === 'lib/Settings/humaniq_mock_register.json' || isset($expected[$slug]) === false) {
				continue;
			}

			$found[$slug] = (($found[$slug] ?? 0) + 1);
			self::assertSame('admin', $seed['object'][$expected[$slug]] ?? null, $slug);
		}

		foreach (array_keys($expected) as $slug) {
			self::assertSame(1, ($found[$slug] ?? 0), $slug . ' must be seeded exactly once');
		}
	}//end testTheAdminLoginSeedsExistOnceEachAndCarryOneAdminStamp()
}//end class
