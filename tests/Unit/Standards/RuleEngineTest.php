<?php

/**
 * Unit tests for RuleEngine, the executable layer over RuleCatalogue.
 *
 * Covers jurisdiction scoping (an NL-only rule does not fire for a US object, an
 * EU-wide rule fires for every EU member state and not for the US, a `global`
 * rule fires everywhere), the `hasMandatory()` block decision, and that
 * `checkedRuleIds()` only returns ids that are machine-checkable catalogue rules.
 *
 * Closes task 3.2 of the archived humaniq-test-coverage-baseline change, which
 * was archived with this test still unwritten.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Standards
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
 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-002
 * @spec openspec/specs/hrm-rule-engine/spec.md#REQ-RULE-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Standards\Checks\CheckProvider;
use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\RuleEngine;
use OCA\Humaniq\Standards\TableCheckEvaluator;
use OCA\Humaniq\Standards\Violation;
use OCA\Humaniq\Tests\Unit\Standards\Fixtures\ThrowingDecisionTableEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RuleEngine jurisdiction scoping and the block decision.
 *
 * RuleEngine reads the whole catalogue on construction, so every test here
 * executes the catalogue and the per-domain check classes it holds. With
 * `beStrictAboutCoverageMetadata` on and coverage collected in CI, an executed
 * class that is neither covered nor used makes the test risky, and
 * `failOnRisky` turns one risky test into a red cell with zero failing
 * assertions. Locally the suite runs `--no-coverage`, so this never shows up.
 * The `UsesClass` attributes below name exactly what the engine pulls in.
 * ShellRegistrations is listed as used: its OpenRegister class loader, registered by an
 * earlier test in the same process, answers testNoGuardActsOnTheVerdict's class_exists() probe.
 */
#[CoversClass(\OCA\Humaniq\Standards\RuleEngine::class)]
#[UsesClass(\OCA\Humaniq\AppInfo\ShellRegistrations::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\CompChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\EuUsPayrollChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\FilingDates::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAbpChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAbsenceChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAdministratieChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAorChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAssetChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAtsChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlAttendanceChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlCaoChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlDgaChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlDocumentChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlDossierRetentionChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlEngineChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlFleetChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlFlexContractChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlGlPostChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlHr21Checks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlLeaveChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlNetPayChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlOffboardingChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlOnboardingChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlOpeningBalanceChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\DateWindow::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\SickPayFloor::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\EngineInputSnapshot::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlEmployeeDocumentChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlThirtyPercentRulingChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlPayslipWithholdingChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlPayslipStatementChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlOrgChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlPayrollChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlPensionFilingChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlPerformanceChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlRetroChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlRosterChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlSignalChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlSinglePersonChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlStagiairChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlThirdPartyChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlTravelExpenseChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlUitzendChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlWageGarnishmentChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlWageTaxFilingChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlWkrChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlWntChecks::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\SickCaseClock::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\WorkingTimeRules::class)]
#[UsesTrait(\OCA\Humaniq\Standards\Checks\PayrollSampleFields::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\RetroRecompute::class)]
#[UsesClass(\OCA\Humaniq\Standards\RuleCatalogue::class)]
#[UsesClass(\OCA\Humaniq\Standards\RuleParameters::class)]
#[UsesClass(\OCA\Humaniq\Standards\TableCheckEvaluator::class)]
#[UsesClass(\OCA\Humaniq\Standards\TableCheckRegistry::class)]
#[UsesClass(\OCA\Humaniq\Standards\Violation::class)]
#[UsesTrait(\OCA\Humaniq\Support\RoundsToCents::class)]
#[UsesTrait(\OCA\Humaniq\Support\ChecksFilingDeadlines::class)]
final class RuleEngineTest extends TestCase {

	/**
	 * A late monthly loonaangifte: tijdvak and retention are fine, the submission
	 * is after the deadline.
	 *
	 * @var array<string, mixed>
	 */
	private const LATE_NL_FILING = [
		'filingType' => 'loonaangifte',
		'tijdvak' => 'maand',
		'electronicallyFiled' => true,
		'period' => '2026-01',
		'retainedUntil' => '2033-12-31',
		'deadline' => '2026-02-27',
		'submittedDate' => '2026-03-15',
	];

	/**
	 * Reset memoised engine and catalogue state before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		RuleEngine::reset();
		RuleCatalogue::reset();
	}//end setUp()

	/**
	 * Collect the rule ids from a set of violations.
	 *
	 * @param array<int, Violation> $violations Violations to inspect.
	 *
	 * @return array<int, string>
	 */
	private function ruleIds(array $violations): array {
		return array_map(static fn (Violation $violation): string => $violation->ruleId, $violations);
	}//end ruleIds()

	/**
	 * A check whose predicate throws is reported as VIOLATED, not skipped and
	 * not allowed to escape: a refused decision table (an unimplemented hit
	 * policy, a malformed expression) must not let an object through
	 * unflagged, and must not take the whole audit down either.
	 *
	 * The stand-in evaluator is the only way to reach this: every shipped
	 * table is accepted by the real evaluator.
	 *
	 * @return void
	 */
	public function testACheckWhosePredicateThrowsIsReportedAsViolated(): void {
		$balance = [
			'employeeId' => 'employee-jansen',
			'year' => 2026,
			'leaveType' => 'holiday',
			'entitledHours' => 160,
			'bovenwettelijkHours' => 40,
			'usedHours' => 56,
			'contractHoursPerWeek' => 40,
			'expiryDate' => '2027-07-01',
		];

		$clean = $this->ruleIds(RuleEngine::evaluate('LeaveBalance', $balance, ['jurisdiction' => 'NL']));
		$this->assertSame([], $clean, 'the fixture is compliant while the real evaluator answers');

		try {
			TableCheckEvaluator::overrideEvaluatorClass(ThrowingDecisionTableEvaluator::class);
			$refused = $this->ruleIds(RuleEngine::evaluate('LeaveBalance', $balance, ['jurisdiction' => 'NL']));
		} finally {
			TableCheckEvaluator::reset();
		}

		$this->assertNotSame([], $refused, 'a refused table flags its rule rather than passing the object');
		$this->assertContains('nl-verlof-wettelijk-minimum', $refused);

	}//end testACheckWhosePredicateThrowsIsReportedAsViolated()

	/**
	 * The NL-only `nl-loonaangifte-termijn` rule fires under an NL audit and not
	 * under a US audit.
	 *
	 * @return void
	 */
	public function testNlOnlyRuleDoesNotFireForUsContext(): void {
		$nl = $this->ruleIds(RuleEngine::evaluate('LoonaangifteFiling', self::LATE_NL_FILING, ['jurisdiction' => 'NL']));
		$this->assertContains('nl-loonaangifte-termijn', $nl, 'The NL deadline rule must fire under an NL audit.');

		$us = $this->ruleIds(RuleEngine::evaluate('LoonaangifteFiling', self::LATE_NL_FILING, ['jurisdiction' => 'US']));
		$this->assertNotContains('nl-loonaangifte-termijn', $us, 'The NL-only rule must not fire under a US audit.');
	}//end testNlOnlyRuleDoesNotFireForUsContext()

	/**
	 * The EU-wide `eu-a1-posted-worker` rule fires for a posted worker without an
	 * A1 certificate under every EU member-state audit.
	 *
	 * @return void
	 */
	public function testEuRuleFiresForEveryEuMemberState(): void {
		// Deliberately missing a1CertificateNumber and a1ValidUntil.
		$postedNoA1 = ['postedWorker' => true, 'startDate' => '2026-01-01'];

		foreach (RuleEngine::EU_MEMBER_STATES as $state) {
			$ids = $this->ruleIds(RuleEngine::evaluate('Employee', $postedNoA1, ['jurisdiction' => $state]));
			$this->assertContains('eu-a1-posted-worker', $ids, 'The EU A1 rule must fire for EU member state ' . $state . '.');
		}
	}//end testEuRuleFiresForEveryEuMemberState()

	/**
	 * The EU-wide rule does not fire for a non-EU jurisdiction.
	 *
	 * @return void
	 */
	public function testEuRuleDoesNotFireForNonEuContext(): void {
		$postedNoA1 = ['postedWorker' => true, 'startDate' => '2026-01-01'];
		$ids = $this->ruleIds(RuleEngine::evaluate('Employee', $postedNoA1, ['jurisdiction' => 'US']));

		$this->assertNotContains('eu-a1-posted-worker', $ids, 'The EU A1 rule must not fire under a US audit.');
	}//end testEuRuleDoesNotFireForNonEuContext()

	/**
	 * A `global` rule fires under every audit jurisdiction.
	 *
	 * @return void
	 */
	public function testGlobalRuleFiresEverywhere(): void {
		// A posted run with no GL figures fails the global GL-reconciliation
		// control. The control only applies once a run is posted or paid.
		foreach (['NL', 'US', 'DE', 'FR'] as $jurisdiction) {
			$ids = $this->ruleIds(RuleEngine::evaluate('PayrollRun', ['status' => 'posted'], ['jurisdiction' => $jurisdiction]));
			$this->assertContains(
				'xc-payroll-gl-reconciliation',
				$ids,
				'The global GL-reconciliation rule must fire under a ' . $jurisdiction . ' audit.'
			);
		}
	}//end testGlobalRuleFiresEverywhere()

	/**
	 * hasMandatory() is true exactly when at least one violation is `mandatory`.
	 *
	 * @return void
	 */
	public function testHasMandatoryReflectsMandatorySeverity(): void {
		$this->assertFalse(RuleEngine::hasMandatory([]), 'No violations means nothing to block.');

		$softOnly = [new Violation('r1', 'conditional', 's', ''), new Violation('r2', 'recommended', 's', '')];
		$this->assertFalse(RuleEngine::hasMandatory($softOnly), 'Conditional and recommended violations do not block.');

		$withMandatory = [new Violation('r1', 'recommended', 's', ''), new Violation('r2', 'mandatory', 's', '')];
		$this->assertTrue(RuleEngine::hasMandatory($withMandatory), 'One mandatory violation is enough to block.');
	}//end testHasMandatoryReflectsMandatorySeverity()

	/**
	 * The RuleEngine docblock names no guard class and says the engine is
	 * advisory, reporting through the audit command only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#scenario-the-ruleengine-docblock-matches-actual-behaviour
	 */
	public function testTheDocblockNamesNoGuardAndCallsTheAuditReportingOnly(): void {
		$source = (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Standards/RuleEngine.php');
		$docblock = substr($source, 0, (int)strpos($source, 'final class RuleEngine'));

		$this->assertStringNotContainsString('RuleComplianceGuard', $docblock);
		$this->assertStringContainsString('ADVISORY', $docblock);
		$this->assertStringContainsString('occ humaniq:rules:audit', $docblock);
		$this->assertStringContainsString('No lifecycle guard calls this engine', $docblock);
	}//end testTheDocblockNamesNoGuardAndCallsTheAuditReportingOnly()

	/**
	 * The engine only decides: no guard class enforces its verdict, and no
	 * code in lib/ calls hasMandatory() to refuse a write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md#scenario-the-engine-offers-a-decision-and-does-not-act-on-it
	 * @spec openspec/specs/hrm-rule-engine/spec.md#scenario-the-claim-matches-the-code
	 */
	public function testNoGuardActsOnTheVerdict(): void {
		$lib = dirname(__DIR__, 3) . '/lib';
		$this->assertFalse(class_exists('OCA\\Humaniq\\Lifecycle\\RuleComplianceGuard'));
		$this->assertFileDoesNotExist($lib . '/Lifecycle/RuleComplianceGuard.php');

		$callers = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($lib, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			if (preg_match('/RuleEngine::hasMandatory\(\s*\$/', $source) === 1) {
				$callers[] = substr($file->getPathname(), strlen($lib) + 1);
			}
		}

		$this->assertSame([], $callers);
	}//end testNoGuardActsOnTheVerdict()

	/**
	 * A late NL filing produces a mandatory violation, so hasMandatory() on the
	 * engine's own output is true.
	 *
	 * @return void
	 */
	public function testHasMandatoryTrueForLateNlFiling(): void {
		$violations = RuleEngine::evaluate('LoonaangifteFiling', self::LATE_NL_FILING, ['jurisdiction' => 'NL']);

		$this->assertTrue(RuleEngine::hasMandatory($violations));
	}//end testHasMandatoryTrueForLateNlFiling()

	/**
	 * A posted run with no GL figures trips only recommended global controls, so
	 * hasMandatory() is false.
	 *
	 * @return void
	 */
	public function testHasMandatoryFalseForRecommendedOnlyViolations(): void {
		$violations = RuleEngine::evaluate('PayrollRun', ['status' => 'posted'], ['jurisdiction' => 'NL']);

		$this->assertNotEmpty($violations, 'A posted run without GL figures should trip the recommended GL controls.');
		$this->assertFalse(RuleEngine::hasMandatory($violations));
	}//end testHasMandatoryFalseForRecommendedOnlyViolations()

	/**
	 * Every id from checkedRuleIds() is a machine-checkable catalogue rule: the
	 * engine cannot enforce a rule the catalogue does not mark machine-checkable.
	 *
	 * @return void
	 */
	public function testCheckedRuleIdsAreMachineCheckableCatalogueRules(): void {
		$machineIds = array_map(static fn (array $rule): string => (string)$rule['id'], RuleCatalogue::machineCheckable());
		$checked = RuleEngine::checkedRuleIds();

		$this->assertNotEmpty($checked);
		foreach ($checked as $ruleId) {
			$this->assertContains($ruleId, $machineIds, 'Enforced rule ' . $ruleId . ' must be a machine-checkable catalogue rule.');
		}
	}//end testCheckedRuleIdsAreMachineCheckableCatalogueRules()

	/**
	 * supportedTypes() covers the five compliance-checked object types.
	 *
	 * @return void
	 */
	public function testSupportedTypesCoverKnownObjectTypes(): void {
		$types = RuleEngine::supportedTypes();

		foreach (['Employee', 'EmploymentContract', 'Payslip', 'PayrollRun', 'LoonaangifteFiling'] as $expected) {
			$this->assertContains($expected, $types, $expected . ' must be a supported object type.');
		}
	}//end testSupportedTypesCoverKnownObjectTypes()

	/**
	 * Every check class the engine discovers is named in this class's `UsesClass` attributes.
	 *
	 * A new check class that is missing here only shows up in CI, as a risky
	 * test under coverage (see the class docblock). This test makes the same
	 * omission fail locally, without a coverage driver.
	 *
	 * @return void
	 */
	public function testEveryCheckClassIsListedUnderUses(): void {
		$listed = [];
		foreach ((new \ReflectionClass(self::class))->getAttributes(UsesClass::class) as $attribute) {
			$listed[] = ltrim($attribute->getArguments()[0], '\\');
		}

		$missing = [];
		foreach (glob(dirname(__DIR__, 3) . '/lib/Standards/Checks/*.php') ?: [] as $file) {
			$class = 'OCA\\Humaniq\\Standards\\Checks\\' . basename($file, '.php');
			if (class_exists($class) === false || (new \ReflectionClass($class))->isAbstract() === true) {
				continue;
			}

			if (in_array($class, $listed, true) === false) {
				$missing[] = $class;
			}
		}

		$this->assertSame([], $missing, 'Add these as UsesClass attributes of RuleEngineTest.');
	}//end testEveryCheckClassIsListedUnderUses()

	/**
	 * Every CheckProvider in lib/Standards/Checks/ is picked up by the engine,
	 * and the engine names none of them: a new domain is a new file only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hrm-rule-engine/spec.md
	 */
	public function testANewProviderFileIsDiscoveredWithoutChangingTheEngine(): void {
		$expected = [];
		foreach (glob(dirname(__DIR__, 3) . '/lib/Standards/Checks/*.php') ?: [] as $file) {
			$class = '\\OCA\\Humaniq\\Standards\\Checks\\' . basename($file, '.php');
			if (class_exists($class) === true && in_array(CheckProvider::class, class_implements($class), true) === true) {
				$expected[] = $class;
			}
		}

		$providers = (new \ReflectionMethod(RuleEngine::class, 'providers'))->invoke(null);
		sort($expected);
		sort($providers);
		$this->assertGreaterThan(40, count($expected));
		$this->assertSame($expected, $providers);

		// Each provider's checks reach the engine's registry.
		$registry = (new \ReflectionMethod(RuleEngine::class, 'checks'))->invoke(null);
		foreach ($expected as $class) {
			foreach ($class::checks() as $objectType => $ruleChecks) {
				foreach (array_keys($ruleChecks) as $ruleId) {
					$this->assertArrayHasKey($ruleId, ($registry[$objectType] ?? []), $class . ' ' . $ruleId);
				}
			}
		}

		// The engine source names no provider class.
		$engine = (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Standards/RuleEngine.php');
		foreach ($expected as $class) {
			$this->assertStringNotContainsString(basename(str_replace('\\', '/', $class)) . '::', $engine);
		}
	}//end testANewProviderFileIsDiscoveredWithoutChangingTheEngine()
}//end class
