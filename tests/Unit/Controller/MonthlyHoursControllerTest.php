<?php

/**
 * MonthlyHoursController tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use OCA\Humaniq\Controller\MonthlyHoursController;
use OCA\Humaniq\Service\MonthlyHoursService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for MonthlyHoursController.
 */
class MonthlyHoursControllerTest extends TestCase {

	/**
	 * The controller over a service answering the given year.
	 *
	 * @param array<string, mixed>|null $answer What the service answers.
	 *
	 * @return MonthlyHoursController
	 */
	private function controller(?array $answer): MonthlyHoursController {
		$service = $this->createMock(MonthlyHoursService::class);
		$service->method('forYear')->willReturn($answer);

		return new MonthlyHoursController($this->createMock(IRequest::class), $service);
	}//end controller()

	/**
	 * A missing employee is a 400, a year outside the range is a 400.
	 *
	 * @return void
	 */
	public function testMissingEmployeeOrBadYearIsRefused(): void {
		$controller = $this->controller(['months' => []]);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->monthly(employee: '')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->monthly(employee: 'emp-1', year: 12)->getStatus());
	}//end testMissingEmployeeOrBadYearIsRefused()

	/**
	 * An employee the caller may not read is a 404, the same as an unknown one.
	 *
	 * @return void
	 */
	public function testUnreadableEmployeeIsNotFound(): void {
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller(null)->monthly(employee: 'emp-1', year: 2027)->getStatus());
	}//end testUnreadableEmployeeIsNotFound()

	/**
	 * A readable employee answers the year.
	 *
	 * @return void
	 */
	public function testReadableEmployeeAnswersTheYear(): void {
		$response = $this->controller(['employeeId' => 'emp-1', 'months' => []])->monthly(employee: 'emp-1', year: 2027);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('emp-1', $response->getData()['employeeId']);
	}//end testReadableEmployeeAnswersTheYear()

	/**
	 * A failing read is an answer with a message, not an unhandled exception.
	 *
	 * @return void
	 */
	public function testAFailingReadIsAnErrorResponse(): void {
		$service = $this->createMock(MonthlyHoursService::class);
		$service->method('forYear')->willThrowException(new \RuntimeException('bad stored date'));
		$controller = new MonthlyHoursController($this->createMock(IRequest::class), $service);

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $controller->monthly(employee: 'emp-1', year: 2026)->getStatus());
	}//end testAFailingReadIsAnErrorResponse()
}//end class
