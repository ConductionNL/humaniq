<?php
/**
 * HostObjectSearchController tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Controller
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
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use OCA\Humaniq\Controller\HostObjectSearchController;
use OCA\Humaniq\Service\HostObjectSearch;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * HostObjectSearchController refuses a caller without a session and searches for the rest.
 */
#[CoversClass(\OCA\Humaniq\Controller\HostObjectSearchController::class)]
class HostObjectSearchControllerTest extends TestCase {

	/**
	 * A caller without a session is refused and nothing is searched.
	 *
	 * @return void
	 */
	public function testNoSessionIsRefused(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$search = $this->createMock(HostObjectSearch::class);
		$search->expects($this->never())->method('search');

		$response = (new HostObjectSearchController($this->createMock(IRequest::class), $session, $search))->search('x');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testNoSessionIsRefused()

	/**
	 * A signed-in caller gets the matches under `results`.
	 *
	 * @return void
	 */
	public function testSignedInCallerGetsResults(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$match = ['type' => 'dossiq:case', 'ref' => 'c-1', 'title' => 'Zaak', 'provider' => 'Zaak'];
		$search = $this->createMock(HostObjectSearch::class);
		$search->expects($this->once())->method('search')->with('za')->willReturn([$match]);

		$response = (new HostObjectSearchController($this->createMock(IRequest::class), $session, $search))->search('za');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['results' => [$match]], $response->getData());
	}//end testSignedInCallerGetsResults()
}//end class
