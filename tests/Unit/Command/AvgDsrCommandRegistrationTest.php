<?php

/**
 * Registration tests for the three humaniq:avg occ commands.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Command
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
 * @spec openspec/specs/avg-dsr/spec.md#REQ-DSR-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Command;

use OCA\Humaniq\Command\AvgDsrEraseCommand;
use OCA\Humaniq\Command\AvgDsrExportCommand;
use OCA\Humaniq\Command\AvgDsrRectifyCommand;
use OCA\Humaniq\Command\PrivilegedSessionResolver;
use OCA\Humaniq\Kernel\Contracts\AvgDsrServiceInterface;
use OCA\Humaniq\Service\SettingsService;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests for the avg command registration and the --as-user requirement.
 */
class AvgDsrCommandRegistrationTest extends TestCase {

	/**
	 * The three commands are registered in info.xml under their names, each with a mandatory --as-user.
	 *
	 * @return void
	 */
	public function testAllThreeCommandsAreRegisteredAndRequireAsUser(): void {
		$service  = $this->createMock(AvgDsrServiceInterface::class);
		$resolver = new PrivilegedSessionResolver($this->createMock(IUserManager::class), $this->createMock(IGroupManager::class), $this->createMock(IUserSession::class));
		$commands = [
			'humaniq:avg:export'  => new AvgDsrExportCommand($service, $resolver),
			'humaniq:avg:erase'   => new AvgDsrEraseCommand($service, $resolver),
			'humaniq:avg:rectify' => new AvgDsrRectifyCommand($service, $resolver, $this->createMock(ContainerInterface::class), $this->createMock(SettingsService::class)),
		];

		$info = (string) file_get_contents(dirname(__DIR__, 3) . '/appinfo/info.xml');
		foreach ($commands as $name => $command) {
			self::assertSame($name, $command->getName());
			self::assertStringContainsString('<command>' . $command::class . '</command>', $info, $name . ' is not registered in info.xml');
			self::assertTrue($command->getDefinition()->hasOption('as-user'), $name . ' has no --as-user option');
			self::assertTrue($command->getDefinition()->getOption('as-user')->isValueRequired(), $name . ' --as-user takes a value');
		}
	}//end testAllThreeCommandsAreRegisteredAndRequireAsUser()
}//end class
