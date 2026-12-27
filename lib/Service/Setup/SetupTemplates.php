<?php
/**
 * Humaniq SetupTemplates.
 *
 * The setup wizard's Sjablonen step, server side. It lists the configuration
 * sets the Marketplace page lists and installs a picked one, both through the
 * store controller OpenRegister binds for this app. humaniq holds no store or
 * install code of its own: this class only asks that controller and records
 * what the administrator answered.
 *
 * @category Service
 * @package  OCA\Humaniq\Service\Setup
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\Setup;

use OCA\Humaniq\AppInfo\Application;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Lists, installs and records the configuration sets of the Sjablonen step.
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
 */
class SetupTemplates {

	/**
	 * The store controller OpenRegister binds under this app's namespace.
	 *
	 * @var string
	 */
	public const STORE_CONTROLLER = 'OCA\\Humaniq\\Controller\\StoreController';

	/**
	 * App-config key holding the step's answer: a JSON list of installed set slugs, or `["none"]`.
	 *
	 * It is also the step's `configKey`, so the wizard's own save and an install write the same key.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'setup_templates';

	/**
	 * The card that installs nothing.
	 *
	 * @var string
	 */
	public const NONE = 'none';

	/**
	 * The slug shape the store's install route accepts.
	 *
	 * @var string
	 */
	private const SLUG_PATTERN = '/^[a-z0-9][a-z0-9-]*[a-z0-9]$/';

	/**
	 * Cache key of the step's cards.
	 *
	 * @var string
	 */
	public const CHOICES_CACHE_KEY = 'setup-template-choices';

	/**
	 * How long the step's cards are kept, in seconds.
	 *
	 * The setup status carries them and every page boot reads that status, so
	 * without this each page waited on the store registry (about a second on
	 * the reference stack) for cards only the wizard shows. A failing registry
	 * is kept too, or every page would wait out its timeout again.
	 *
	 * @var int
	 */
	public const CHOICES_TTL = 300;

	/**
	 * The cache, once asked for; null without a cache factory or cache.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Whether the cache factory was already asked.
	 *
	 * @var bool
	 */
	private bool $cacheResolved = false;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's store controller for this app.
	 * @param IAppConfig         $appConfig Records the answer.
	 * @param LoggerInterface    $logger    Records a failing store.
	 * @param ICacheFactory|null $caches    Keeps the step's cards between page loads.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ?ICacheFactory $caches=null,
	) {
	}//end __construct()

	/**
	 * The step's cards: "no templates" first, then the sets the store lists.
	 *
	 * A missing or failing store leaves only the "no templates" card, so the
	 * step can always be answered and never blocks the app. The answer is kept
	 * for CHOICES_TTL seconds, so page loads do not wait on the store registry.
	 *
	 * @return array<int,array{id:string,name:string,description:string}>
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
	 */
	public function choices(): array {
		$kept = $this->cache()?->get(self::CHOICES_CACHE_KEY);
		if (is_string($kept) === true) {
			$decoded = json_decode($kept, true);
			if (is_array($decoded) === true) {
				return $decoded;
			}
		}

		$choices = $this->fetchChoices();
		$this->cache()?->set(self::CHOICES_CACHE_KEY, (string)json_encode($choices), self::CHOICES_TTL);

		return $choices;
	}//end choices()

	/**
	 * The step's cards as the store lists them now.
	 *
	 * @return array<int,array{id:string,name:string,description:string}>
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
	 */
	private function fetchChoices(): array {
		$data = $this->ask(call: static fn (object $store): mixed => $store->search());

		return [self::noTemplatesChoice(), ...($data === null ? [] : self::storeChoices(data: $data))];
	}//end fetchChoices()

	/**
	 * The card that starts without a published set.
	 *
	 * @return array{id:string,name:string,description:string}
	 */
	private static function noTemplatesChoice(): array {
		return [
			'id'          => self::NONE,
			'name'        => 'No templates',
			'description' => 'Start without a published set. You can install one later from the Marketplace.',
		];
	}//end noTemplatesChoice()

	/**
	 * The distinct cards of a store listing, built-in sets first.
	 *
	 * @param array<string,mixed> $data The store's listing.
	 *
	 * @return array<int,array{id:string,name:string,description:string}>
	 */
	private static function storeChoices(array $data): array {
		$seen    = [self::NONE => true];
		$choices = [];
		foreach ([...self::listOf(value: ($data['builtIn'] ?? [])), ...self::listOf(value: ($data['cards'] ?? []))] as $item) {
			$choice = self::choiceOf(item: $item);
			if ($choice !== null && isset($seen[$choice['id']]) === false) {
				$seen[$choice['id']] = true;
				$choices[]           = $choice;
			}
		}

		return $choices;
	}//end storeChoices()

	/**
	 * Whether the step holds an answer: a set installed, or "no templates" picked.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-a-skipped-step-stays-closed
	 */
	public function isAnswered(): bool {
		return $this->appConfig->getValueString(Application::APP_ID, self::CONFIG_KEY, '') !== '';
	}//end isAnswered()

	/**
	 * Record "no templates" as the step's answer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-a-skipped-step-stays-closed
	 */
	public function skip(): void {
		if ($this->installed() === []) {
			$this->appConfig->setValueString(Application::APP_ID, self::CONFIG_KEY, (string)json_encode([self::NONE]));
		}
	}//end skip()

	/**
	 * Install one set through the store and record it, or record a skip for "none".
	 *
	 * @param mixed $slug The posted card value.
	 *
	 * @return array{success:bool,message:string,status:int}
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-picked-templates-show-in-the-summary
	 */
	public function install(mixed $slug): array {
		if ($slug === self::NONE) {
			$this->skip();

			return ['success' => true, 'message' => 'No template installed, as chosen.', 'status' => 200];
		}

		$failure = (is_string($slug) === false || preg_match(self::SLUG_PATTERN, $slug) !== 1)
			? ['success' => false, 'message' => 'Pick a template first.', 'status' => 400]
			: $this->installFailure(slug: $slug);
		if ($failure === null) {
			$this->record(slug: (string)$slug);
		}

		return ($failure ?? ['success' => true, 'message' => 'Template installed.', 'status' => 200]);
	}//end install()

	/**
	 * Install a valid slug through the store; the failed outcome, or null when it installed.
	 *
	 * @param string $slug The slug.
	 *
	 * @return array{success: bool, message: string, status: int}|null
	 */
	private function installFailure(string $slug): ?array {
		$response = $this->respond(call: static fn (object $store): mixed => $store->install($slug));
		if ($response === null) {
			return ['success' => false, 'message' => 'The store is not available on this server.', 'status' => 503];
		}

		return self::storeFailure($response);
	}//end installFailure()

	/**
	 * The failed outcome when the store refused the install, or null.
	 *
	 * @param JSONResponse $response The store's answer.
	 *
	 * @return array{success: bool, message: string, status: int}|null
	 */
	private static function storeFailure(JSONResponse $response): ?array {
		$data = $response->getData();
		if ($response->getStatus() >= 400 || (is_array($data) === true && ($data['success'] ?? true) === false)) {
			return ['success' => false, 'message' => self::failureMessage($data), 'status' => max($response->getStatus(), 400)];
		}

		return null;
	}//end storeFailure()

	/**
	 * The store's own failure message, or a general one.
	 *
	 * @param mixed $data The store's answer data.
	 *
	 * @return string
	 */
	private static function failureMessage(mixed $data): string {
		if (is_array($data) === true && is_string($data['message'] ?? null) === true) {
			return $data['message'];
		}

		return 'The template could not be installed.';
	}//end failureMessage()

	/**
	 * The slugs of the sets the step installed, "none" left out.
	 *
	 * @return array<int,string>
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-picked-templates-show-in-the-summary
	 */
	public function installed(): array {
		$stored = json_decode($this->appConfig->getValueString(Application::APP_ID, self::CONFIG_KEY, ''), true);
		if (is_array($stored) === false) {
			return [];
		}

		return array_values(array_filter($stored, static fn (mixed $slug): bool => is_string($slug) === true && $slug !== self::NONE));
	}//end installed()

	/**
	 * Add an installed slug to the answer, replacing an earlier "none".
	 *
	 * @param string $slug The installed set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-picked-templates-show-in-the-summary
	 */
	private function record(string $slug): void {
		$installed = $this->installed();
		if (in_array($slug, $installed, true) === false) {
			$installed[] = $slug;
		}

		$this->appConfig->setValueString(Application::APP_ID, self::CONFIG_KEY, (string)json_encode($installed));
	}//end record()

	/**
	 * The cache for the step's cards, made on first use; null without one.
	 *
	 * @return ICache|null
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
	 */
	private function cache(): ?ICache {
		if ($this->cacheResolved === false && $this->caches !== null && $this->caches->isAvailable() === true) {
			$this->cache = $this->caches->createDistributed(Application::APP_ID . '-setup');
		}

		$this->cacheResolved = true;
		return $this->cache;
	}//end cache()

	/**
	 * The data of the store's answer to a call, or null when there is no store or it failed.
	 *
	 * @param callable $call Receives the store controller.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
	 */
	private function ask(callable $call): ?array {
		$response = $this->respond(call: $call);
		if ($response === null || $response->getStatus() >= 400) {
			return null;
		}

		$data = $response->getData();
		if (is_array($data) === false) {
			return null;
		}

		return $data;
	}//end ask()

	/**
	 * Run a call on the store controller, or null when there is none or it threw.
	 *
	 * @param callable $call Receives the store controller.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
	 */
	private function respond(callable $call): ?JSONResponse {
		try {
			$response = ($this->container->has(self::STORE_CONTROLLER) === true) ? $call($this->container->get(self::STORE_CONTROLLER)) : null;
		} catch (\Throwable $e) {
			$this->logger->warning('Setup: the configuration store failed: ' . $e::class);

			return null;
		}

		return ($response instanceof JSONResponse) ? $response : null;
	}//end respond()

	/**
	 * A list of arrays out of a value that should be one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
	 */
	private static function listOf(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, static fn (mixed $item): bool => is_array($item) === true));
	}//end listOf()

	/**
	 * One card of the step from one store item, or null for an item without a usable slug.
	 *
	 * @param array<string,mixed> $item The store item.
	 *
	 * @return array{id:string,name:string,description:string}|null
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
	 */
	private static function choiceOf(array $item): array|null {
		$slug = $item['slug'] ?? null;
		if (is_string($slug) === false || preg_match(self::SLUG_PATTERN, $slug) !== 1) {
			return null;
		}

		$title = is_string($item['title'] ?? null) === true ? trim($item['title']) : '';

		return [
			'id'          => $slug,
			'name'        => ($title !== '' ? $title : $slug),
			'description' => (is_string($item['description'] ?? null) === true ? $item['description'] : ''),
		];
	}//end choiceOf()
}//end class
