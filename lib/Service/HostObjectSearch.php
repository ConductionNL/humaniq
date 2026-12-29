<?php
/**
 * Humaniq HostObjectSearch
 *
 * Searches the objects other apps provide to book hours on.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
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

namespace OCA\Humaniq\Service;

use OCP\IAppConfig;
use Psr\Container\ContainerInterface;

/**
 * Finds cases, tickets and projects an employee can book hours on.
 *
 * The providers are a list of `<register>:<schema>` literals with a label,
 * kept in the app setting `host_object_providers` (a JSON list) and defaulting
 * to the cases, tickets and projects of the apps that ship them. Every
 * search runs with the caller's access rules and tenancy, so a result is an
 * object the caller may read. A provider that is absent or fails adds nothing.
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */
class HostObjectSearch {

	public const SETTING_PROVIDERS = 'host_object_providers';

	private const LIMIT_PER_PROVIDER = 10;

	private const DEFAULT_PROVIDERS = [
		['label' => 'Zaak', 'type' => 'dossiq:case'],
		['label' => 'Ticket', 'type' => 'pipelinq:ticket'],
		['label' => 'Project', 'type' => 'planninq:project'],
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Reaches OpenRegister's object service when it is installed.
	 * @param IAppConfig         $appConfig The app settings that list the providers.
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The objects whose title matches the text, from every provider.
	 *
	 * @param string $text The words typed by the employee.
	 *
	 * @return array<int, array{type: string, ref: string, title: string, provider: string}>
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	public function search(string $text): array {
		$text = trim($text);
		if ($text === '') {
			return [];
		}

		$found = [];
		foreach ($this->providers() as $provider) {
			$found = array_merge($found, $this->searchProvider(provider: $provider, text: $text));
		}

		return $found;
	}//end search()

	/**
	 * The configured providers, or the defaults when the setting is empty or not a list.
	 *
	 * @return array<int, array{label: string, type: string}>
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	public function providers(): array {
		$decoded = json_decode($this->appConfig->getValueString('humaniq', self::SETTING_PROVIDERS, ''), true);
		$providers = array_values(array_filter(array_map([self::class, 'providerFrom'], is_array($decoded) === true ? $decoded : [])));

		return ($providers === []) ? self::DEFAULT_PROVIDERS : $providers;
	}//end providers()

	/**
	 * One setting entry as a provider, or null when its type is not `<register>:<schema>`.
	 *
	 * @param mixed $entry The decoded entry.
	 *
	 * @return array{label: string, type: string}|null
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	public static function providerFrom(mixed $entry): array|null {
		$type = trim((string)(is_array($entry) === true ? ($entry['type'] ?? '') : ''));
		$label = trim((string)($entry['label'] ?? ''));

		return (preg_match('/^[^:]+:[^:]+$/', $type) === 1) ? ['label' => ($label === '') ? $type : $label, 'type' => $type] : null;
	}//end providerFrom()

	/**
	 * One provider's matches; empty when OpenRegister or the schema is not there.
	 *
	 * @param array{label: string, type: string} $provider The provider.
	 * @param string                             $text     The words typed.
	 *
	 * @return array<int, array{type: string, ref: string, title: string, provider: string}>
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	private function searchProvider(array $provider, string $text): array {
		[$register, $schema] = explode(':', $provider['type']);
		try {
			$rows = $this->container->get('OCA\OpenRegister\Service\ObjectService')
				->setRegister($register)
				->setSchema($schema)
				->findAll(['_search' => $text, 'limit' => self::LIMIT_PER_PROVIDER, '_rbac' => true, '_multitenancy' => true]);
		} catch (\Throwable $e) {
			return [];
		}

		$matches = array_map(static fn ($row): ?array => self::matchOf(row: $row, provider: $provider), is_array($rows) === true ? $rows : []);

		return array_values(array_filter($matches));
	}//end searchProvider()

	/**
	 * One found row as a match, or null when it carries no uuid.
	 *
	 * @param mixed                              $row      The row, an entity or an array.
	 * @param array{label: string, type: string} $provider The provider it came from.
	 *
	 * @return array{type: string, ref: string, title: string, provider: string}|null
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	private static function matchOf(mixed $row, array $provider): array|null {
		$data = (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) ? $row->jsonSerialize() : $row;
		$data = is_array($data) === true ? $data : [];
		$ref = trim((string)($data['uuid'] ?? $data['id'] ?? ''));
		$title = trim((string)($data['title'] ?? $data['name'] ?? $ref));

		return ($ref === '') ? null : ['type' => $provider['type'], 'ref' => $ref, 'title' => $title, 'provider' => $provider['label']];
	}//end matchOf()
}//end class
