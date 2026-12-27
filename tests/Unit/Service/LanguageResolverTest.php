<?php

/**
 * Unit tests for LanguageResolver (installation-default-language, REQ-FTS-010).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/installation-default-language/specs/first-time-setup/spec.md#requirement-an-employee-without-a-language-shall-get-the-installation-default-req-fts-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\LanguageResolver;
use OCP\IConfig;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The employee's own language, else the installation default, else Nextcloud's resolution.
 */
#[CoversClass(LanguageResolver::class)]
class LanguageResolverTest extends TestCase {

	/**
	 * A resolver over one user's Nextcloud language and the installation's settings.
	 *
	 * @param string        $userLanguage  The user's `core/lang`, empty for none.
	 * @param string        $installation  The system config `default_language`, empty for none.
	 * @param IFactory|null $factory       The l10n factory.
	 *
	 * @return LanguageResolver
	 */
	private function resolver(string $userLanguage, string $installation, ?IFactory $factory = null): LanguageResolver {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			static fn (string $userId, string $app, string $key, mixed $default): string => ($userId === 'jdevries' && $app === 'core' && $key === 'lang') ? $userLanguage : (string)$default
		);
		$config->method('getSystemValueString')->with('default_language', '')->willReturn($installation);

		return new LanguageResolver($config, $factory ?? $this->createMock(IFactory::class));
	}

	public function testAnEmployeeWithoutALanguageGetsTheInstallationDefault(): void {
		$this->assertSame('en', $this->resolver('', 'en')->languageFor(userId: 'jdevries'));
	}

	public function testTheEmployeesOwnLanguageWins(): void {
		$this->assertSame('en', $this->resolver('en', 'nl')->languageFor(userId: 'jdevries'));
	}

	public function testWithoutAnInstallationDefaultNextcloudResolvesTheLanguage(): void {
		$factory = $this->createMock(IFactory::class);
		$factory->expects($this->once())->method('findLanguage')->with('humaniq')->willReturn('de');

		$this->assertSame('de', $this->resolver('', '', $factory)->languageFor(userId: 'jdevries'));
	}

	public function testAnEmployeeWithoutAnAccountGetsTheInstallationDefault(): void {
		$this->assertSame('en', $this->resolver('de', 'en')->languageFor(userId: ''));
	}

	public function testTheCatalogueIsServedInTheResolvedLanguage(): void {
		$l10n = $this->createMock(IL10N::class);
		$factory = $this->createMock(IFactory::class);
		$factory->expects($this->once())->method('get')->with('humaniq', 'en')->willReturn($l10n);

		$this->assertSame($l10n, $this->resolver('', 'en', $factory)->l10nFor(userId: 'jdevries'));
	}
}
