<?php
/**
 * HostObjectSearch tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HostObjectSearch;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Humaniq\Service\HostObjectSearch::class)]
class HostObjectSearchTest extends TestCase {

	/**
	 * The fake object service of the last service() call.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * A search service whose providers setting holds `$setting` and whose object service answers `$rows` per `register:schema`.
	 *
	 * @param string                              $setting The providers setting.
	 * @param array<string, array<int, mixed>|\Throwable> $rows    Answers per provider type.
	 *
	 * @return HostObjectSearch
	 */
	private function service(string $setting, array $rows): HostObjectSearch {
		$objects = new class($rows) {
			/** @var string The register set last. */
			private string $register = '';

			/** @var string The schema set last. */
			private string $schema = '';

			/** @var array<int, array<string, mixed>> Every findAll call, in order. */
			public array $calls = [];

			/**
			 * @param array<string, mixed> $rows Answers per provider type.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * @param string $register The register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				$this->register = $register;
				return $this;
			}

			/**
			 * @param string $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $config        The query.
			 * @param bool                 $_rbac         Whether the caller's access rules apply.
			 * @param bool                 $_multitenancy Whether the caller's tenancy applies.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config=[], bool $_rbac=true, bool $_multitenancy=true): array {
				$this->calls[] = ['config' => $config, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				$answer = ($this->rows[$this->register . ':' . $this->schema] ?? []);
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return $answer;
			}
		};
		$this->objects = $objects;
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($setting);

		return new HostObjectSearch(container: new FakeContainer(['OCA\OpenRegister\Service\ObjectService' => $objects]), appConfig: $config);
	}//end service()

	/**
	 * Nothing is searched for empty words.
	 *
	 * @return void
	 */
	public function testEmptyTextFindsNothing(): void {
		$this->assertSame([], $this->service('', ['dossiq:case' => [['uuid' => 'a', 'title' => 'x']]])->search('  '));
	}//end testEmptyTextFindsNothing()

	/**
	 * Matches carry type, uuid, title and the provider's label.
	 *
	 * @return void
	 */
	public function testMatchesNameTheirTypeAndRef(): void {
		$service = $this->service('', ['dossiq:case' => [['uuid' => 'c-1', 'title' => 'Bouwvergunning'], ['uuid' => 'c-2', 'name' => 'Kapvergunning'], ['title' => 'no id']]]);

		$this->assertSame(
			[
				['type' => 'dossiq:case', 'ref' => 'c-1', 'title' => 'Bouwvergunning', 'provider' => 'Zaak'],
				['type' => 'dossiq:case', 'ref' => 'c-2', 'title' => 'Kapvergunning', 'provider' => 'Zaak'],
			],
			$service->search('vergunning')
		);
	}//end testMatchesNameTheirTypeAndRef()

	/**
	 * The words reach the object service as its `search` key, with the caller's access rules and tenancy on.
	 *
	 * @return void
	 */
	public function testTheWordsAreSearchedWithTheCallersAccessRules(): void {
		$this->service('[{"label":"Zaak","type":"dossiq:case"}]', [])->search(' vergunning ');

		$this->assertSame(
			[['config' => ['search' => 'vergunning', 'limit' => 10], 'rbac' => true, 'multitenancy' => true]],
			$this->objects->calls
		);
	}//end testTheWordsAreSearchedWithTheCallersAccessRules()

	/**
	 * A failing provider adds nothing and the others still answer.
	 *
	 * @return void
	 */
	public function testAFailingProviderIsSkipped(): void {
		$service = $this->service('', ['dossiq:case' => new RuntimeException('down'), 'planninq:project' => [['uuid' => 'p-1', 'title' => 'Website']]]);

		$this->assertSame([['type' => 'planninq:project', 'ref' => 'p-1', 'title' => 'Website', 'provider' => 'Project']], $service->search('web'));
	}//end testAFailingProviderIsSkipped()

	/**
	 * The setting replaces the defaults; malformed entries are dropped; an unusable setting keeps the defaults.
	 *
	 * @return void
	 */
	public function testSettingReplacesDefaultsAndDropsMalformedEntries(): void {
		$custom = $this->service('[{"label":"Dossier","type":"x:y"},{"type":"broken"},{"type":":y"},{"type":"a:"},"text"]', []);
		$this->assertSame([['label' => 'Dossier', 'type' => 'x:y']], $custom->providers());

		$this->assertSame('x:y', $this->service('[{"type":"x:y"}]', [])->providers()[0]['label']);
		$this->assertCount(3, $this->service('not json', [])->providers());
		$this->assertCount(3, $this->service('[{"type":"broken"}]', [])->providers());
	}//end testSettingReplacesDefaultsAndDropsMalformedEntries()
}//end class
