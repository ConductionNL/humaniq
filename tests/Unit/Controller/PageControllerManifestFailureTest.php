<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use OCA\Humaniq\Controller\PageController;
use OCA\Humaniq\Tests\Support\FunctionShadow;
use OCP\AppFramework\Http;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The manifest endpoint answers 500 with a reason when the shipped effective
 * manifest is missing, unreadable or not JSON.
 */
#[CoversClass(\OCA\Humaniq\Controller\PageController::class)]
class PageControllerManifestFailureTest extends TestCase {

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	private function controller(): PageController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new PageController(
			$this->createMock(IRequest::class),
			$session,
			$this->createMock(IInitialState::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end controller()

	private static function isManifest(array $args): bool {
		return str_ends_with((string)$args[0], 'manifest.effective.json');
	}//end isManifest()

	public function testAMissingManifestIsAServerError(): void {
		FunctionShadow::override('is_readable', static fn (array $args, callable $real): bool => self::isManifest($args) ? false : $real(...$args));

		$response = $this->controller()->manifest();

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'Effective manifest missing from this build'], $response->getData());
	}//end testAMissingManifestIsAServerError()

	public function testAnUnreadableManifestIsAServerError(): void {
		FunctionShadow::override('file_get_contents', static fn (array $args, callable $real): string|false => self::isManifest($args) ? false : $real(...$args));

		$response = $this->controller()->manifest();

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'Effective manifest missing from this build'], $response->getData());
	}//end testAnUnreadableManifestIsAServerError()

	public function testAManifestThatIsNotJsonIsAServerError(): void {
		FunctionShadow::override('file_get_contents', static fn (array $args, callable $real): string|false => self::isManifest($args) ? '{not json' : $real(...$args));

		$response = $this->controller()->manifest();

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'Effective manifest is not valid JSON'], $response->getData());
	}//end testAManifestThatIsNotJsonIsAServerError()
}//end class
