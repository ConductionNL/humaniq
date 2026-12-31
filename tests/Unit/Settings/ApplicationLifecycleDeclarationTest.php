<?php

/**
 * Declaration tests for the recruiting Application schema and its pipeline.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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
 * @spec openspec/specs/recruiting-applications/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Standards\Checks\NlAtsChecks;
use OCA\Humaniq\Standards\RuleCatalogue;
use OCA\Humaniq\Standards\TableCheckRegistry;
use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the Application pipeline declaration.
 */
class ApplicationLifecycleDeclarationTest extends TestCase {

	/**
	 * Decode a JSON file relative to the app root.
	 *
	 * @param string $relative Path under the app root.
	 *
	 * @return array<string, mixed>
	 */
	private function load(string $relative): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/' . $relative);
		self::assertNotFalse($raw);
		return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
	}//end load()

	/**
	 * The Application schema.
	 *
	 * @return array<string, mixed>
	 */
	private function application(): array {
		return $this->load('lib/Settings/register.d/hr-ats.json')['components']['schemas']['job-application'];
	}//end application()

	/**
	 * The pipeline walks nieuw to aangenomen, which is terminal.
	 *
	 * @spec openspec/specs/recruiting-applications/spec.md#scenario-application-walks-the-pipeline-to-hire
	 *
	 * @return void
	 */
	public function testTheApplicationWalksThePipelineToHire(): void {
		$lifecycle = $this->application()['configuration']['x-openregister-lifecycle'];
		$edges     = $lifecycle['transitions'];

		self::assertSame('nieuw', $lifecycle['initial']);
		$state = 'nieuw';
		foreach (['screenen' => 'screening', 'uitnodigen' => 'gesprek', 'aanbieden' => 'aanbod', 'aannemen' => 'aangenomen'] as $action => $to) {
			self::assertContains($state, $edges[$action]['from'], $action . ' must leave ' . $state);
			self::assertSame($to, $edges[$action]['to']);
			$state = $to;
		}
		self::assertContains('aangenomen', $lifecycle['terminal']);
		foreach ($edges as $edge) {
			self::assertNotContains('aangenomen', $edge['from'], 'a hired application offers no further transition');
		}
	}//end testTheApplicationWalksThePipelineToHire()

	/**
	 * Aannemen is declared only from aanbod, so it cannot be attempted from nieuw.
	 *
	 * @spec openspec/specs/recruiting-applications/spec.md#scenario-illegal-transition-rejected
	 *
	 * @return void
	 */
	public function testAannemenIsOnlyDeclaredFromAanbod(): void {
		$edges = $this->application()['configuration']['x-openregister-lifecycle']['transitions'];

		self::assertSame(['aanbod'], $edges['aannemen']['from']);
	}//end testAannemenIsOnlyDeclaredFromAanbod()

	/**
	 * Candidate data lives on the Application; no standalone Candidate schema exists in any fragment.
	 *
	 * @return void
	 */
	public function testThereIsNoSeparateCandidateEntity(): void {
		$properties = $this->application()['properties'];
		foreach (['candidateName', 'email', 'phone', 'cvFile', 'motivation'] as $field) {
			self::assertArrayHasKey($field, $properties);
		}

		$files = glob(dirname(__DIR__, 3) . '/lib/Settings/register.d/*.json') ?: [];
		self::assertNotEmpty($files);
		foreach ($files as $file) {
			$schemas = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['components']['schemas'] ?? [];
			foreach (array_keys($schemas) as $name) {
				self::assertNotContains(strtolower((string) $name), ['candidate', 'candidates'], basename($file) . ' declares a Candidate schema');
			}
		}
	}//end testThereIsNoSeparateCandidateEntity()

	/**
	 * ApplicationDetail offers exactly the declared edges, so Screenen leads to Uitnodigen and Afwijzen.
	 *
	 * @spec openspec/specs/recruiting-applications/spec.md#scenario-detail-page-drives-the-pipeline
	 *
	 * @return void
	 */
	public function testTheDetailPageOffersExactlyTheDeclaredEdges(): void {
		$edges   = $this->application()['configuration']['x-openregister-lifecycle']['transitions'];
		$actions = null;
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] === 'ApplicationDetail') {
				$actions = $page['config']['lifecycleActions']['transitions'];
			}
		}
		self::assertNotNull($actions);

		self::assertEqualsCanonicalizing(array_keys($edges), array_column($actions, 'action'));
		foreach ($actions as $action) {
			self::assertSame($edges[$action['action']]['from'], $action['from']);
			self::assertSame($edges[$action['action']]['to'], $action['to']);
		}

		$fromScreening = array_column(array_filter($actions, static fn (array $action): bool => in_array('screening', $action['from'], true)), 'action');
		self::assertEqualsCanonicalizing(['uitnodigen', 'afwijzen'], $fromScreening);
	}//end testTheDetailPageOffersExactlyTheDeclaredEdges()

	/**
	 * Rejecting from screening ends in afgewezen with both retention dates stamped and persisted.
	 *
	 * @return void
	 */
	public function testRejectionFromScreeningStampsTheRetentionClock(): void {
		$edges = $this->application()['configuration']['x-openregister-lifecycle']['transitions'];
		self::assertContains('screening', $edges['afwijzen']['from']);
		self::assertSame('afgewezen', $edges['afwijzen']['to']);

		$rejected = [
			'vacancyId'           => '4c1d6a2e-7f0b-4e3a-9a51-2b8c0d6e1f37',
			'candidateName'       => 'Jan Voorbeeld',
			'email'               => 'voorbeeld@example.org',
			'status'              => 'afgewezen',
			'talentPoolOptIn'     => false,
			'rejectedDate'        => '2026-06-01',
			'retentionExpiryDate' => '2026-06-29',
		];
		self::assertSame([], RegisterSchemaValidator::errors('job-application', $rejected), 'both dates are persistable');

		$derivation = TableCheckRegistry::checks([NlAtsChecks::class])['job-application']['nl-ats-retentie-derivatie'];
		try {
			self::assertTrue($derivation($rejected, []), 'rejectedDate + 28 days is the stamped clock');
			self::assertFalse($derivation(array_merge($rejected, ['retentionExpiryDate' => null]), []), 'an unstamped rejection is refused');
			self::assertFalse($derivation(array_merge($rejected, ['retentionExpiryDate' => '2026-06-30']), []), 'another offset is refused');
		} finally {
			RuleCatalogue::reset();
		}
	}//end testRejectionFromScreeningStampsTheRetentionClock()
}//end class
