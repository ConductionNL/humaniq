<?php

/**
 * The language humaniq writes to one employee in.
 *
 * The employee's own Nextcloud language always wins. An employee who chose
 * none gets the installation's `default_language`, and an installation with
 * none set gets Nextcloud's own language resolution. Notifications and
 * generated documents ask this resolver.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/installation-default-language/specs/first-time-setup/spec.md#requirement-an-employee-without-a-language-shall-get-the-installation-default-req-fts-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\AppInfo\Application;
use OCP\IConfig;
use OCP\IL10N;
use OCP\L10N\IFactory;

/**
 * Resolves an employee's language: their own, else the installation's default.
 *
 * @spec openspec/changes/installation-default-language/specs/first-time-setup/spec.md#requirement-an-employee-without-a-language-shall-get-the-installation-default-req-fts-010
 */
class LanguageResolver {

	/**
	 * Constructor.
	 *
	 * @param IConfig  $config Holds each user's own Nextcloud language.
	 * @param IFactory $l10n   Serves humaniq's catalogue in a given language and finds the installation default.
	 *
	 * @spec openspec/changes/installation-default-language/specs/first-time-setup/spec.md#requirement-an-employee-without-a-language-shall-get-the-installation-default-req-fts-010
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly IFactory $l10n,
	) {
	}//end __construct()

	/**
	 * The language code humaniq writes to this user in.
	 *
	 * @param string $userId The employee's Nextcloud user id; empty for an employee without an account.
	 *
	 * @return string A language code such as `nl` or `en`.
	 *
	 * @spec openspec/changes/installation-default-language/specs/first-time-setup/spec.md#scenario-the-employees-own-language-still-wins
	 */
	public function languageFor(string $userId): string {
		if ($userId !== '') {
			$own = trim($this->config->getUserValue($userId, 'core', 'lang', ''));
			if ($own !== '') {
				return $own;
			}
		}

		return $this->fallback();
	}//end languageFor()

	/**
	 * Humaniq's catalogue in the language this user is written to in.
	 *
	 * @param string $userId The employee's Nextcloud user id.
	 *
	 * @return IL10N
	 *
	 * @spec openspec/changes/installation-default-language/specs/first-time-setup/spec.md#scenario-an-employee-without-a-language-gets-the-installation-default
	 */
	public function l10nFor(string $userId): IL10N {
		return $this->l10n->get(Application::APP_ID, $this->languageFor(userId: $userId));
	}//end l10nFor()

	/**
	 * The installation's default language, else Nextcloud's own resolution.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/installation-default-language/specs/first-time-setup/spec.md#scenario-no-installation-default-set
	 */
	public function fallback(): string {
		$default = trim($this->config->getSystemValueString('default_language', ''));
		if ($default !== '') {
			return $default;
		}

		return $this->l10n->findLanguage(Application::APP_ID);
	}//end fallback()
}//end class
