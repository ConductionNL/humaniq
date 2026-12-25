<?php

/**
 * Declaration tests for the Interview schema and its lifecycle.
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
 * @spec openspec/specs/interview-scheduling/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the Interview register declaration.
 */
class InterviewDeclarationTest extends TestCase {

	/**
	 * The Interview schema.
	 *
	 * @return array<string, mixed>
	 */
	private function interview(): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-ats.json');
		return json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['components']['schemas']['Interview'];
	}//end interview()

	/**
	 * An interview references its application and starts scheduled with no calendar event.
	 *
	 * @return void
	 */
	public function testAnInterviewReferencesItsApplicationAndStartsScheduled(): void {
		$interview = $this->interview();

		self::assertContains('applicationId', $interview['required']);
		self::assertSame('scheduled', $interview['properties']['status']['default']);
		self::assertTrue($interview['properties']['calendarEventUid']['nullable']);
		self::assertNotContains('calendarEventUid', $interview['required']);
	}//end testAnInterviewReferencesItsApplicationAndStartsScheduled()

	/**
	 * Only voltooien and annuleren exist, both leave scheduled for a terminal state.
	 *
	 * @return void
	 */
	public function testTheLifecycleExposesExactlyTwoTerminalTransitions(): void {
		$lifecycle = $this->interview()['configuration']['x-openregister-lifecycle'];

		self::assertSame(['voltooien', 'annuleren'], array_keys($lifecycle['transitions']));
		self::assertSame(['completed', 'cancelled'], $lifecycle['terminal']);
		foreach ($lifecycle['transitions'] as $edge) {
			self::assertSame(['scheduled'], $edge['from']);
			self::assertContains($edge['to'], $lifecycle['terminal']);
		}
	}//end testTheLifecycleExposesExactlyTwoTerminalTransitions()
}//end class
