<?php

/**
 * The loonstrook-evidence rule through the real RuleEngine.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payslip-pdf-docudesk/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards\Checks;

use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use PHPUnit\Framework\TestCase;

/**
 * Tests for nl-loonstrook-verplicht.
 */
class NlDocumentChecksTest extends TestCase {

	private const RULE = 'nl-loonstrook-verplicht';

	/**
	 * Fresh catalogue and engine.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		RuleEngine::reset();
		RuleCatalogue::reset();
	}//end setUp()

	/**
	 * The audit's verdict on one payslip, given the ids of payslips with a generated loonstrook.
	 *
	 * @param array<int, string> $documented Payslip ids with an active generated loonstrook.
	 *
	 * @return array<int, \OCA\Humaniq\Standards\Violation>
	 */
	private function violationsFor(array $documented): array {
		$payslip = ['id' => 'payslip-jansen-2026-05', 'employeeId' => 'emp-1', 'period' => '2026-05', 'grossPay' => 3800.0];
		$context = ['jurisdiction' => 'NL', 'documents' => ['generatedLoonstrookByPayslip' => array_fill_keys($documented, true)]];

		return array_values(
			array_filter(
				RuleEngine::evaluate('Payslip', $payslip, $context),
				static fn ($violation): bool => $violation->ruleId === self::RULE
			)
		);
	}//end violationsFor()

	/**
	 * A payslip without a generated loonstrook is reported, as recommended.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md
	 */
	public function testAnUndocumentedPayslipIsFlaggedAsRecommended(): void {
		$violations = $this->violationsFor(['another-payslip']);

		self::assertCount(1, $violations);
		self::assertSame('recommended', $violations[0]->severity);
	}//end testAnUndocumentedPayslipIsFlaggedAsRecommended()

	/**
	 * A payslip with a generated loonstrook passes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payslip-pdf-docudesk/spec.md
	 */
	public function testADocumentedPayslipPasses(): void {
		self::assertSame([], $this->violationsFor(['payslip-jansen-2026-05']));
	}//end testADocumentedPayslipPasses()

}//end class
