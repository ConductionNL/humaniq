<?php

/**
 * Survey invitation notification declaration test.
 *
 * @category Tests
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
 * @spec openspec/specs/engagement-surveys/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * Opening a survey writes one invitation per employee (SurveyServiceTest); this
 * test pins the other half: every created invitation notifies the account in
 * its userId, once, through OpenRegister's notification dialect.
 */
class SurveyInvitationNotificationTest extends TestCase {

	/**
	 * A created invitation notifies the invited account in userId, and only it.
	 *
	 * @return void
	 */
	public function testEveryCreatedInvitationNotifiesItsEmployee(): void {
		$schema = RegisterSchemaValidator::schema('SurveyInvitation');
		$rule   = $schema['configuration']['x-openregister-notifications']['survey-invited'];

		self::assertTrue($rule['enabled']);
		self::assertSame(['type' => 'created'], $rule['trigger']);
		self::assertSame(['nc-notification'], $rule['channels']);
		self::assertSame([['kind' => 'field', 'field' => 'userId']], $rule['recipients']);
		self::assertNotSame('', $rule['subject']['nl']);
		self::assertNotSame('', $rule['subject']['en']);
		self::assertArrayHasKey('userId', $schema['properties']);
	}//end testEveryCreatedInvitationNotifiesItsEmployee()
}//end class
