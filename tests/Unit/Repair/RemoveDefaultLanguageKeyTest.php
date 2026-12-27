<?php

/**
 * RemoveDefaultLanguageKey unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Repair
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
 * @spec openspec/changes/installation-default-language/specs/first-time-setup/spec.md#scenario-an-install-that-answered-the-old-taal-step
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Repair;

use OCA\Humaniq\Repair\RemoveDefaultLanguageKey;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The repair step deletes the removed Taal step's stored answer, once.
 */
#[CoversClass(RemoveDefaultLanguageKey::class)]
class RemoveDefaultLanguageKeyTest extends TestCase {

	public function testTheStoredAnswerIsDeleted(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getKeys')->with('humaniq')->willReturn(['working_mode', 'default_language']);
		$appConfig->expects($this->once())->method('deleteKey')->with('humaniq', 'default_language');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info');

		(new RemoveDefaultLanguageKey($appConfig))->run($output);
	}

	public function testAnInstallWithoutTheKeyIsLeftAlone(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getKeys')->with('humaniq')->willReturn(['working_mode']);
		$appConfig->expects($this->never())->method('deleteKey');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		(new RemoveDefaultLanguageKey($appConfig))->run($output);
	}
}
