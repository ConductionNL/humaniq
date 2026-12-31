<?php

/**
 * Payroll Reproduce Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `occ humaniq:payroll:reproduce --payslip <uuid>` (audit-trail-payroll
 * design.md D1, REQ-AUDP-002, fixing hrmq#98): reloads a sealed Payslip's
 * stored `engineInputSnapshot` — NEVER the live Employee/EmploymentContract
 * state — resolves the exact jurisdiction-pack artefact that produced its
 * run, recomputes through `PayrollCalculator`, and compares every D2 output
 * component against the payslip's stored values cents-exact. This is the
 * "verifier re-runs and re-derives" mechanism the reproducibility guarantee
 * actually rests on: `engineInputSnapshot` alone is inert data until
 * something recomputes from it and confirms the figures still match.
 *
 * `PayrollCalculator` is never modified and stays pure (design.md, this
 * service only calls its existing public `calculate()`); post-tax folds this
 * service is not the engine's business (`retroAdjustment`/`loonbeslag`) are
 * read back from the SEALED payslip itself — they are
 * independently-settled figures the engine never computed and an Employee/
 * Contract edit cannot affect, so folding them back onto the recomputed
 * engine net is the correct like-for-like comparison, not a shortcut. A
 * settled leave buy/sell (`leaveBuySell`) is NOT a post-tax fold: it entered
 * the engine's gross (humaniq#513), so the stored snapshot already carries it
 * and adding it onto net again would double it.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\PayrollReproduceServiceInterface;
use OCA\Humaniq\Payroll\CalculationInput;
use OCA\Humaniq\Payroll\CalculationResult;
use OCA\Humaniq\Payroll\PackRepository;
use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Payroll\TaxTables;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Support\ResolvesObjectService;

/**
 * Recomputes a sealed Payslip from its own stored `engineInputSnapshot` and
 * compares the result cents-exact against the stored figures.
 */
final class PayrollReproduceService implements PayrollReproduceServiceInterface {

	use ResolvesObjectService;

	/**
	 * @var string
	 */
	private const PAYSLIP_SCHEMA = 'Payslip';

	/**
	 * @var string
	 */
	private const RUN_SCHEMA = 'PayrollRun';

	/**
	 * Max objects loaded per type.
	 *
	 * @var int
	 */
	private const LIMIT = 10000;

	/**
	 * The D2 output components compared cents-exact, mapped
	 * `payslipField => CalculationResult property`. `nettoPay` is handled
	 * separately (post-tax folds).
	 *
	 * @var array<string, string>
	 */
	private const COMPARED_COMPONENTS = [
		'grossPay' => 'grossPayCents',
		'loonheffing' => 'loonheffingCents',
		'arbeidskorting' => 'arbeidskortingCents',
		'volksverzekeringen' => 'volksverzekeringenCents',
		'werknemersverzekeringen' => 'werknemersverzekeringenCents',
		'zvw' => 'zvwCents',
		'vakantiegeldReserved' => 'vakantiegeldReservedCents',
	];

	/**
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param SettingsService $settingsService Register slug.
	 * @param PayrollCalculator $calculator The pure gross-to-net calculator (never modified by this service).
	 * @param LoggerInterface $logger Logger.
	 * @param PackRepository $packs The jurisdiction-pack resolver.
	 * @param RegisterRows $registerRows Reads register rows as plain arrays.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly PayrollCalculator $calculator,
		private readonly LoggerInterface $logger,
		private readonly PackRepository $packs = new PackRepository(),
		private readonly RegisterRows $registerRows = new RegisterRows(),
	) {

	}//end __construct()

	/**
	 * Reproduce one Payslip from its stored `engineInputSnapshot` and
	 * compare cents-exact against its stored figures (REQ-AUDP-002).
	 *
	 * @param string $payslipId The Payslip id (uuid).
	 *
	 * @return array<string, mixed> `{payslipId, status: reproduced|mismatch|refused, message, mismatches}`.
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	#[Override]
	public function reproduce(string $payslipId): array {
		$payslipId = trim($payslipId);

		$payslip = $this->findById(self::PAYSLIP_SCHEMA, $payslipId);
		if ($payslip === null) {
			return $this->refused($payslipId, 'Loonstrook ' . $payslipId . ' niet gevonden.');
		}

		$artefact = $this->resolveArtefact($payslip);
		if (is_string($artefact) === true) {
			return $this->refused($payslipId, $artefact);
		}

		[$input, $tables] = $artefact;
		$mismatches       = $this->compareComponents($payslip, $this->calculator->calculate($input, $tables));

		return $this->verdict(payslipId: $payslipId, mismatches: $mismatches);

	}//end reproduce()

	/**
	 * The answer for a reproduced Payslip: reproduced when no component differs, mismatch otherwise.
	 *
	 * @param string                                                                $payslipId  The Payslip id (uuid).
	 * @param array<int, array{component: string, stored: mixed, recomputed: float}> $mismatches The components that differ from the stored figures.
	 *
	 * @return array<string, mixed> `{payslipId, status: reproduced|mismatch, message, mismatches}`.
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	private function verdict(string $payslipId, array $mismatches): array {
		$status  = 'reproduced';
		$message = 'Elke component is byte-voor-byte gereproduceerd vanuit de opgeslagen engineInputSnapshot.';
		if ($mismatches !== []) {
			$status  = 'mismatch';
			$message = 'Reproductie mislukt: ' . count($mismatches) . ' component(en) wijken af van de gearchiveerde waarden.';
		}

		return ['payslipId' => $payslipId, 'status' => $status, 'message' => $message, 'mismatches' => $mismatches];
	}//end verdict()

	/**
	 * Resolve the exact engine artefact (jurisdiction pack + tax tables) and
	 * decoded `CalculationInput` a Payslip's stored snapshot names — every
	 * precondition check and lookup that precedes the actual recomputation
	 * (REQ-AUDP-002), split out of `reproduce()` to keep it small.
	 *
	 * @param array<string, mixed> $payslip The Payslip row.
	 *
	 * @return array{0: CalculationInput, 1: TaxTables}|string A `[input, tables]` pair, or a refusal message string.
	 */
	private function resolveArtefact(array $payslip): array|string {
		$run = $this->resolveRun($payslip);
		if (is_string($run) === true) {
			return $run;
		}

		[$run, $snapshot] = $run;

		return $this->resolveInputAndTables($run, $snapshot);
	}//end resolveArtefact()

	/**
	 * Resolve the PayrollRun a Payslip's snapshot needs, plus the snapshot
	 * itself — the `payrollRunId`/`engineInputSnapshot` presence check, the
	 * run lookup, and the `engineVersion` format check (REQ-AUDP-002).
	 *
	 * `engineInputSnapshot` comes back as EITHER a string or an
	 * already-decoded array (see `resolveInputAndTables()`'s docblock) — the
	 * presence check here only needs "is there something here", the actual
	 * shape is `CalculationInput`'s problem.
	 *
	 * @param array<string, mixed> $payslip The Payslip row.
	 *
	 * @return array{0: array<string, mixed>, 1: mixed}|string A `[run, snapshot]` pair, or a refusal message string.
	 */
	private function resolveRun(array $payslip): array|string {
		$runId = trim((string)($payslip['payrollRunId'] ?? ''));
		$snapshot = ($payslip['engineInputSnapshot'] ?? null);

		if ($runId === '' || empty($snapshot) === true) {
			return self::noSnapshotRefusal(runId: $runId);
		}

		$run = $this->findById(self::RUN_SCHEMA, $runId);
		if ($run === null) {
			return 'De loonrun ' . $runId . ' waarnaar deze loonstrook verwijst bestaat niet meer.';
		}

		// strpos() on an empty haystack also returns false, so this single
		// check already covers BOTH "no engineVersion at all" and "an
		// engineVersion without the {packId}@{packVersion} separator" -- no
		// separate emptiness check needed.
		$storedEngineVersion = trim((string)($run['engineVersion'] ?? ''));
		if (strpos($storedEngineVersion, '@') === false) {
			return 'Loonrun heeft geen (of een legacy, pre-jurisdiction-packs) engineVersion "' . $storedEngineVersion . '" — kan het exacte artefact niet ondubbelzinnig herleiden.';
		}

		return [$run, $snapshot];
	}//end resolveRun()

	/**
	 * The refusal for a payslip without a snapshot or run to reproduce from.
	 *
	 * @param string $runId The payslip's run id, '' when it has none.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/audit-trail-payroll/spec.md#REQ-AUDP-002
	 */
	private static function noSnapshotRefusal(string $runId): string {
		$shown = ($runId === '' ? 'null' : $runId);

		return 'Loonstrook heeft geen engineInputSnapshot (payrollRunId: ' . $shown . ') — niets te reproduceren (handmatig ingevoerde loonstrook, of ouder dan audit-trail-payroll).';
	}//end noSnapshotRefusal()

	/**
	 * Decode the snapshot, resolve the SAME jurisdiction-pack artefact that
	 * produced the run (refusing on drift), and load its tax tables
	 * (REQ-AUDP-002).
	 *
	 * Live-verified against 8080: `OCA\OpenRegister\Db\MagicMapper::rowToObjectEntity()`
	 * blanket `json_decode()`s any string column value that happens to parse
	 * as valid JSON, regardless of the schema's declared `type: string` — so
	 * `engineInputSnapshot` comes back as an already-decoded array through
	 * every real `ObjectService` read, and `CalculationInput::fromDecoded()`
	 * is used; a literal string (only ever seen from a direct-SQL read or a
	 * hand-built test fixture) still decodes via `fromCanonicalJson()`.
	 *
	 * @param array<string, mixed> $run The resolved PayrollRun row.
	 * @param mixed $snapshot The Payslip's `engineInputSnapshot` — string OR already-decoded array.
	 *
	 * @return array{0: CalculationInput, 1: TaxTables}|string A `[input, tables]` pair, or a refusal message string.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CalculationInput::fromCanonicalJson()/fromDecoded()/TaxTables::load() are pure value-object factory methods, the TaxTables::load() precedent already used unguarded in PayrollRunService.
	 */
	private function resolveInputAndTables(array $run, mixed $snapshot): array|string {
		$storedEngineVersion = trim((string)($run['engineVersion'] ?? ''));

		try {
			$input = (is_array($snapshot) === true)
				? CalculationInput::fromDecoded($snapshot)
				: CalculationInput::fromCanonicalJson(trim((string)$snapshot));
		} catch (\InvalidArgumentException $e) {
			return 'engineInputSnapshot kon niet gedecodeerd worden: ' . $e->getMessage();
		}

		try {
			$pack = $this->packs->resolve($input->jurisdiction, $input->period);
		} catch (\Throwable $e) {
			return 'Geen jurisdictiepack beschikbaar voor ' . $input->jurisdiction . ' ' . $input->period . ' — artefact niet herleidbaar: ' . $e->getMessage();
		}

		if ($pack->engineVersion() !== $storedEngineVersion) {
			return 'Het artefact is gedreven: de run is berekend met "' . $storedEngineVersion . '", het momenteel beschikbare pack voor ' . $input->jurisdiction . ' ' . substr($input->period, 0, 4) . ' is "' . $pack->engineVersion() . '" — reproductie met hetzelfde artefact is niet mogelijk.';
		}

		try {
			$tables = TaxTables::load($pack->tablesId());
		} catch (\Throwable $e) {
			return 'Belastingtabellen "' . $pack->tablesId() . '" konden niet geladen worden: ' . $e->getMessage();
		}

		return [$input, $tables];
	}//end resolveInputAndTables()

	/**
	 * Compare every D2 output component (cents-exact) against the payslip's
	 * stored values (REQ-AUDP-002) — one uniform loop over
	 * `expectedComponents()`'s recomputed figures, `nettoPay` included.
	 *
	 * @param array<string, mixed> $payslip The Payslip row.
	 * @param CalculationResult $result The freshly recomputed result.
	 *
	 * @return array<int, array{component: string, stored: mixed, recomputed: float}>
	 */
	private function compareComponents(array $payslip, CalculationResult $result): array {
		$mismatches = [];
		foreach ($this->expectedComponents($payslip, $result) as $field => $recomputed) {
			$stored = ($payslip[$field] ?? null);

			if (is_numeric($stored) === false || $this->centsEqual((float)$stored, $recomputed) === false) {
				$mismatches[] = [
					'component' => $field,
					'stored' => (is_numeric($stored) === true ? (float)$stored : $stored),
					'recomputed' => $recomputed,
				];
			}
		}

		return $mismatches;
	}//end compareComponents()

	/**
	 * The recomputed euro value expected for every compared component,
	 * `nettoPay` included.
	 *
	 * `nettoPay` folds the already-sealed, engine-independent post-tax
	 * components (`retroAdjustment`/`loonbeslag`) back onto the recomputed
	 * engine net — those deltas are settled elsewhere
	 * (PayrollAdjustment/Loonbeslag), never affected by an
	 * Employee/Contract edit, so re-adding the SAME stored deltas is the
	 * correct like-for-like comparison, not a shortcut around the
	 * reproducibility check. `leaveBuySell` is not re-added: it is part of
	 * the snapshot's gross (humaniq#513), so the recomputed net carries it.
	 *
	 * @param array<string, mixed> $payslip The Payslip row (for the post-tax fold amounts).
	 * @param CalculationResult $result The freshly recomputed result.
	 *
	 * @return array<string, float> Recomputed euro value keyed by Payslip field name.
	 */
	private function expectedComponents(array $payslip, CalculationResult $result): array {
		$expected = [];
		foreach (self::COMPARED_COMPONENTS as $field => $resultProperty) {
			$expected[$field] = $this->euros((int)$result->{$resultProperty});
		}

		$expected['nettoPay'] = $this->euros(
			$result->nettoPayCents
				+ $this->centsOf($payslip['retroAdjustment'] ?? null)
				- $this->centsOf($payslip['loonbeslag'] ?? null)
		);

		return $expected;
	}//end expectedComponents()

	/**
	 * A `refused` outcome — nothing to reproduce, never a silent pass.
	 *
	 * @param string $payslipId The Payslip id.
	 * @param string $message Why reproduction was refused.
	 *
	 * @return array<string, mixed>
	 */
	private function refused(string $payslipId, string $message): array {
		return [
			'payslipId' => $payslipId,
			'status' => 'refused',
			'message' => $message,
			'mismatches' => [],
		];

	}//end refused()

	/**
	 * A stored euro amount as integer cents, treating null/non-numeric as 0
	 * (the payslip's own null-means-not-applicable convention for
	 * retroAdjustment/loonbeslag).
	 *
	 * @param mixed $value The stored field value.
	 *
	 * @return int
	 */
	private function centsOf(mixed $value): int {
		if (is_numeric($value) === false) {
			return 0;
		}

		return (int)round(((float)$value) * 100);
	}//end centsOf()

	/**
	 * @param int $cents Amount in integer cents.
	 *
	 * @return float Amount in euros, rounded to 2 decimals.
	 */
	private function euros(int $cents): float {
		return round(($cents / 100), 2);
	}//end euros()

	/**
	 * Compare two euro amounts at cent precision.
	 *
	 * @param float $a Left amount.
	 * @param float $b Right amount.
	 *
	 * @return bool
	 */
	private function centsEqual(float $a, float $b): bool {
		return (int)round($a * 100) === (int)round($b * 100);
	}//end centsEqual()

	/**
	 * Find one object by id (uuid) within a schema.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id The object id (uuid).
	 *
	 * @return array<string, mixed>|null
	 */
	private function findById(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		return $this->registerRows->byId($this->loadAll($schema), $id);
	}//end findById()

	/**
	 * Load every object of a schema, normalised to plain arrays.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function loadAll(string $schema): array {
		try {
			// Read past the per-field strip (compliance-roles-and-field-access
			// D6): an audit that is shown no BSN, salary or payslip amount would
			// report them all missing, and under occ there is no user to show
			// them to. Rows are unaffected: no humaniq schema declares
			// object-level authorization.
			$rows = $this->objectService()->setRegister($this->register())->setSchema($schema)->findAll(['limit' => self::LIMIT], false);
		} catch (\Throwable $e) {
			$this->logger->warning('PayrollReproduceService: kon ' . $schema . ' niet laden: ' . $e->getMessage());
			return [];
		}

		return $this->registerRows->fromRows($rows);
	}//end loadAll()

	/**
	 * @return string The configured humaniq register slug.
	 */
	private function register(): string {
		return $this->settingsService->getRegisterSlug();
	}//end register()
}//end class
