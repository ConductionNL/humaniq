<?php

/**
 * The reader's stored preferences, carried in the page so the shell does not ask for them one by one.
 *
 * @category Support
 * @package  OCA\Humaniq\Support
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
 * @spec openspec/specs/first-time-setup/spec.md#REQ-FTS-013
 */

declare(strict_types=1);

namespace OCA\Humaniq\Support;

use OCA\Humaniq\AppInfo\Application;
use OCP\IConfig;

/**
 * Builds nextcloud-vue's `user_preferences` initial state:
 * `{values: {<key>: <value>}}`, every preference the reader stored through
 * `PUT /api/preferences/{key}` (kept as `pref_<key>` user values). The library
 * answers a preference read from it without a request, so the saved-view menu,
 * column layouts and dashboard layouts leave the boot of every page.
 *
 * The library looks a preference up by its key lower-cased with every
 * character outside `[a-z0-9-]` removed. When two stored keys reduce to one,
 * or the values together exceed MAX_BYTES, nothing is carried and every read
 * asks the endpoint.
 *
 * @spec openspec/specs/first-time-setup/spec.md#REQ-FTS-013
 */
final class CarriedUserPreferences {

	/**
	 * The initial-state key nextcloud-vue reads.
	 */
	public const STATE_KEY = 'user_preferences';

	/**
	 * The user-value prefix the preferences controller stores under.
	 */
	private const STORED_PREFIX = 'pref_';

	/**
	 * Above this many bytes of values the page carries nothing.
	 */
	public const MAX_BYTES = 32768;

	/**
	 * Constructor.
	 *
	 * @param IConfig $config The Nextcloud config (user values).
	 */
	public function __construct(
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * The reader's stored preferences by lookup key, or null when they cannot all be carried.
	 *
	 * @param string $uid The reader.
	 *
	 * @return array{values: object}|null `values` is an object, so an empty set is `{}` in JSON.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#REQ-FTS-013
	 */
	public function carried(string $uid): ?array {
		$values = [];
		$bytes  = 0;
		foreach ($this->storedValues(uid: $uid) as $storedKey => $value) {
			$lookupKey = self::lookupKey(key: substr($storedKey, strlen(self::STORED_PREFIX)));
			$bytes    += strlen($value);
			if ($lookupKey === '' || array_key_exists($lookupKey, $values) === true || $bytes > self::MAX_BYTES) {
				return null;
			}

			$values[$lookupKey] = $value;
		}

		return ['values' => (object) $values];
	}//end carried()

	/**
	 * The reader's set preference values, by stored key; an empty value reads as never set and is left out.
	 *
	 * @param string $uid The reader.
	 *
	 * @return array<string, string>
	 */
	private function storedValues(string $uid): array {
		$stored = [];
		foreach ($this->config->getUserKeys($uid, Application::APP_ID) as $storedKey) {
			if (str_starts_with($storedKey, self::STORED_PREFIX) === false) {
				continue;
			}

			$value = $this->config->getUserValue($uid, Application::APP_ID, $storedKey, '');
			if ($value !== '') {
				$stored[$storedKey] = $value;
			}
		}

		return $stored;
	}//end storedValues()

	/**
	 * The key nextcloud-vue looks a carried preference up by: lower-cased, only `[a-z0-9-]`, at most 64 characters.
	 *
	 * @param string $key The preference key as stored, without its prefix.
	 *
	 * @return string The lookup key, empty when nothing is left.
	 */
	private static function lookupKey(string $key): string {
		$reduced = preg_replace('/[^a-z0-9-]/', '', strtolower($key));
		return substr((string) $reduced, 0, 64);
	}//end lookupKey()
}//end class
