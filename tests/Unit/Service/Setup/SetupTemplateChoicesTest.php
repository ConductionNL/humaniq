<?php

/**
 * Unit tests for SetupTemplateChoices (configuration-store, REQ-FTS-007).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-wizard-shall-offer-a-sjablonen-step-that-installs-chosen-sets-req-fts-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service\Setup;

use OCA\Humaniq\Service\Setup\SetupTemplateChoices;
use OCA\Humaniq\Service\Setup\SetupTemplates;
use PHPUnit\Framework\TestCase;

/**
 * The Sjablonen step's cards, built from a store listing.
 */
class SetupTemplateChoicesTest extends TestCase {

	/**
	 * No listing gives the "no templates" card alone.
	 *
	 * @return void
	 */
	public function testNoListingGivesOnlyTheNoTemplatesCard(): void {
		$choices = (new SetupTemplateChoices())->fromListing(data: null);

		$this->assertSame([SetupTemplates::NONE], array_column($choices, 'id'));
		$this->assertSame('No templates', $choices[0]['name']);
	}//end testNoListingGivesOnlyTheNoTemplatesCard()

	/**
	 * Built-in sets come before cards, each slug once, "none" never twice.
	 *
	 * @return void
	 */
	public function testBuiltInSetsComeFirstAndSlugsAreDistinct(): void {
		$choices = (new SetupTemplateChoices())->fromListing(data: [
			'cards'   => [['slug' => 'nl-cao'], ['slug' => 'hr-basis'], ['slug' => SetupTemplates::NONE]],
			'builtIn' => [['slug' => 'hr-basis', 'title' => 'HR basis']],
		]);

		$this->assertSame([SetupTemplates::NONE, 'hr-basis', 'nl-cao'], array_column($choices, 'id'));
		$this->assertSame('HR basis', $choices[1]['name']);
	}//end testBuiltInSetsComeFirstAndSlugsAreDistinct()

	/**
	 * Items without a usable slug, and values that are not lists, are left out.
	 *
	 * @return void
	 */
	public function testUnusableItemsAreLeftOut(): void {
		$choices = (new SetupTemplateChoices())->fromListing(data: [
			'builtIn' => 'not a list',
			'cards'   => [['slug' => 'Bad Slug'], ['title' => 'no slug'], 'text', ['slug' => 'ok-set', 'description' => 'Ready']],
		]);

		$this->assertSame([SetupTemplates::NONE, 'ok-set'], array_column($choices, 'id'));
		$this->assertSame('Ready', $choices[1]['description']);
	}//end testUnusableItemsAreLeftOut()

	/**
	 * A blank or missing title falls back to the slug; a missing description is empty.
	 *
	 * @return void
	 */
	public function testNameFallsBackToTheSlug(): void {
		$choices = (new SetupTemplateChoices())->fromListing(data: ['cards' => [['slug' => 'set-a', 'title' => '  '], ['slug' => 'set-b', 'title' => ' B ']]]);

		$this->assertSame(['id' => 'set-a', 'name' => 'set-a', 'description' => ''], $choices[1]);
		$this->assertSame('B', $choices[2]['name']);
	}//end testNameFallsBackToTheSlug()
}//end class
