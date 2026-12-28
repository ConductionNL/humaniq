<?php
/**
 * Humaniq SetupTemplateChoices.
 *
 * Turns the configuration store's listing into the cards of the setup
 * wizard's Sjablonen step: the "no templates" card first, then each distinct
 * set with a usable slug, built-in sets before the others.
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

/**
 * The cards of the Sjablonen step, built from a store listing.
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
 */
final class SetupTemplateChoices {

	/**
	 * The step's cards: "no templates" first, then the listing's distinct sets.
	 *
	 * @param array<string,mixed>|null $data The store's listing, or null when the store did not answer.
	 *
	 * @return array<int,array{id:string,name:string,description:string}>
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
	 */
	public function fromListing(?array $data): array {
		$choices = [self::noneChoice()];
		if ($data === null) {
			return $choices;
		}

		$seen = [SetupTemplates::NONE => true];
		foreach ([...self::listOf(value: ($data['builtIn'] ?? [])), ...self::listOf(value: ($data['cards'] ?? []))] as $item) {
			$choice = self::choiceOf(item: $item);
			if ($choice !== null && isset($seen[$choice['id']]) === false) {
				$seen[$choice['id']] = true;
				$choices[]           = $choice;
			}
		}

		return $choices;
	}//end fromListing()

	/**
	 * The choice to start without a published set.
	 *
	 * @return array{id:string,name:string,description:string}
	 */
	private static function noneChoice(): array {
		return [
			'id'          => SetupTemplates::NONE,
			'name'        => 'No templates',
			'description' => 'Start without a published set. You can install one later from the Marketplace.',
		];
	}//end noneChoice()

	/**
	 * A list of arrays out of a value that should be one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function listOf(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, static fn (mixed $item): bool => is_array($item) === true));
	}//end listOf()

	/**
	 * One card from one store item, or null for an item without a usable slug.
	 *
	 * @param array<string,mixed> $item The store item.
	 *
	 * @return array{id:string,name:string,description:string}|null
	 */
	private static function choiceOf(array $item): array|null {
		$slug = $item['slug'] ?? null;
		if (is_string($slug) === false || preg_match(SetupTemplates::SLUG_PATTERN, $slug) !== 1) {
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
