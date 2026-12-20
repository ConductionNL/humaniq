<?php

/**
 * Declaration tests for the PerformanceReview schema and its lifecycle.
 *
 * Pins what hr-performance.json declares: the embedded goals array, the
 * required properties OpenRegister validates on write, and the lifecycle
 * edges (vaststellen guarded, heropenen as the only correction path).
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
 * @spec openspec/specs/performance-reviews/spec.md#REQ-PRV-001
 * @spec openspec/specs/performance-reviews/spec.md#REQ-PRV-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Lifecycle\NoSelfApprovalGuard;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the PerformanceReview register declaration.
 */
class PerformanceReviewDeclarationTest extends TestCase {

	/**
	 * Decode a register file.
	 *
	 * @param string $relative Path under lib/Settings.
	 *
	 * @return array<string, mixed>
	 */
	private function load(string $relative): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/' . $relative);
		self::assertNotFalse($raw);
		return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
	}//end load()

	/**
	 * The PerformanceReview schema.
	 *
	 * @return array<string, mixed>
	 */
	private function review(): array {
		return $this->load('register.d/hr-performance.json')['components']['schemas']['PerformanceReview'];
	}//end review()

	/**
	 * Goals live inside the review as an array of objects and no Goal schema exists.
	 *
	 * @return void
	 */
	public function testGoalsAreEmbeddedAndThereIsNoGoalSchema(): void {
		$goals = $this->review()['properties']['goals'];
		self::assertSame('array', $goals['type']);
		self::assertSame('object', $goals['items']['type']);
		self::assertSame(['titel'], $goals['items']['required']);
		self::assertSame(['titel', 'status', 'toelichting'], array_keys($goals['items']['properties']));
		self::assertContains('behaald', $goals['items']['properties']['status']['enum']);

		$files = array_merge(['humaniq_register.json', 'humaniq_mock_register.json'], array_map(
			static fn (string $path): string => 'register.d/' . basename($path),
			glob(dirname(__DIR__, 3) . '/lib/Settings/register.d/*.json') ?: []
		));
		foreach (array_unique($files) as $file) {
			if (is_file(dirname(__DIR__, 3) . '/lib/Settings/' . $file) === false) {
				continue;
			}
			$schemas = $this->load($file)['components']['schemas'] ?? [];
			self::assertArrayNotHasKey('Goal', $schemas, $file . ' declares a Goal schema');
		}
	}//end testGoalsAreEmbeddedAndThereIsNoGoalSchema()

	/**
	 * A review without employeeId or cycleId fails schema validation.
	 *
	 * @return void
	 */
	public function testEmployeeAndCycleAreRequired(): void {
		$required = $this->review()['required'];
		self::assertContains('employeeId', $required);
		self::assertContains('cycleId', $required);
	}//end testEmployeeAndCycleAreRequired()

	/**
	 * The lifecycle walks concept to vastgesteld through the four named edges.
	 *
	 * @return void
	 */
	public function testTheLifecycleWalksConceptToVastgesteld(): void {
		$lifecycle = $this->review()['configuration']['x-openregister-lifecycle'];
		$edges     = $lifecycle['transitions'];
		self::assertSame('status', $lifecycle['field']);
		self::assertSame('concept', $lifecycle['initial']);

		$state = 'concept';
		foreach (['indienen' => 'ingediend', 'bespreken' => 'besproken', 'vaststellen' => 'vastgesteld'] as $action => $to) {
			self::assertContains($state, $edges[$action]['from'], $action . ' must leave ' . $state);
			self::assertSame($to, $edges[$action]['to']);
			$state = $to;
		}

		self::assertSame('vastgesteld', $state);
		self::assertStringContainsString('besprokenOp', $edges['bespreken']['description']);
		self::assertStringContainsStringIgnoringCase('vastgesteldDoor', $edges['vaststellen']['description']);
		foreach (['besprokenOp', 'vastgesteldDoor'] as $stamped) {
			self::assertArrayHasKey($stamped, $this->review()['properties']);
		}
	}//end testTheLifecycleWalksConceptToVastgesteld()

	/**
	 * Vaststellen is guarded by NoSelfApprovalGuard, which exists and is the only guarded edge into vastgesteld.
	 *
	 * @return void
	 */
	public function testVaststellenRequiresTheNoSelfApprovalGuard(): void {
		$edges = $this->review()['configuration']['x-openregister-lifecycle']['transitions'];
		self::assertSame(NoSelfApprovalGuard::class, $edges['vaststellen']['requires']);
		self::assertTrue(class_exists(NoSelfApprovalGuard::class));

		$into = array_keys(array_filter($edges, static fn (array $edge): bool => $edge['to'] === 'vastgesteld'));
		self::assertSame(['vaststellen'], $into, 'vaststellen is the only path to vastgesteld');
	}//end testVaststellenRequiresTheNoSelfApprovalGuard()

	/**
	 * Heropenen returns a vastgesteld review to besproken, so only vaststellen leads back.
	 *
	 * @return void
	 */
	public function testHeropenenReturnsToBesproken(): void {
		$edges = $this->review()['configuration']['x-openregister-lifecycle']['transitions'];
		self::assertContains('vastgesteld', $edges['heropenen']['from']);
		self::assertSame('besproken', $edges['heropenen']['to']);
		self::assertArrayNotHasKey('requires', $edges['heropenen']);
	}//end testHeropenenReturnsToBesproken()

	/**
	 * Self-vaststellen is denied: the guard the vaststellen edge declares
	 * refuses a besproken review whose employee is the acting user, and lets
	 * another user through.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/performance-reviews/spec.md
	 */
	public function testTheEmployeeCannotVaststellenTheirOwnReview(): void {
		$guardClass = $this->review()['configuration']['x-openregister-lifecycle']['transitions']['vaststellen']['requires'];
		$guard = new $guardClass();
		$review = ['employeeId' => 'employee-visser', 'userId' => 'pvisser', 'status' => 'besproken'];

		self::assertFalse($guard->check($review, 'vaststellen', 'pvisser')->isAllowed(), 'the employee may not vaststellen their own review');
		self::assertTrue($guard->check($review, 'vaststellen', 'manager')->isAllowed(), 'control: another user may');
	}//end testTheEmployeeCannotVaststellenTheirOwnReview()

}//end class
