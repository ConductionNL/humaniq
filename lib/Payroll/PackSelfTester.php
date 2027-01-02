<?php

/**
 * Pack self-test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate 5 of the pack validator: runs every golden vector a pack declares
 * through the interpreter in-process and rejects on any mismatch. Split out of
 * PackValidator so the validator keeps to the structural gates.
 *
 * @category Payroll
 * @package  OCA\Humaniq\Payroll
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll;

use OCA\Humaniq\Payroll\Dsl\DslException;
use OCA\Humaniq\Payroll\Dsl\PackInterpreter;
use OCA\Humaniq\Payroll\Dsl\PackRunResult;

/**
 * Executes a pack's declared golden vectors and reports the provenance of its unverified leaves.
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-006
 */
final class PackSelfTester {

	/**
	 * @param PackInterpreter $interpreter The interpreter used for the dry-run.
	 * @param CalculationInputMapper $mapper The boundary mapper, shared with the façade.
	 */
	public function __construct(
		private readonly PackInterpreter $interpreter,
		private readonly CalculationInputMapper $mapper,
	) {

	}//end __construct()

	/**
	 * Gate 5 — the keystone. Execute every declared golden vector IN-PROCESS
	 * through the interpreter and reject on any mismatch, reporting the
	 * component, the expected value and the computed value.
	 *
	 * @param JurisdictionPack $pack The pack.
	 * @param TaxTables $tables The tables.
	 *
	 * @return array<int, array<string, mixed>> The unverified/placeholder provenance to stamp.
	 *
	 * @throws DslException When the block is absent/empty or any vector mismatches.
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-006
	 */
	public function run(JurisdictionPack $pack, TaxTables $tables): array {
		$block = $pack->selfTest();
		$vectors = ($block['vectors'] ?? null);

		if (is_array($vectors) === false || $vectors === []) {
			throw new DslException('Pack: "selfTest" moet ten minste één golden vector bevatten — een pack dat zijn eigen rekenwerk niet kan reproduceren activeert nooit.');
		}

		$run = new PackSelfTestRun();
		$run->pack = $pack;
		$run->tables = $tables;
		$run->map = (array)($block['fixtureMap'] ?? []);
		$provenance = [];
		foreach ($vectors as $index => $vector) {
			$run->index = (int)$index;
			$result = $this->vector(run: $run, vector: (array)$vector);
			$provenance = array_merge($provenance, $result->unverifiedProvenance());
		}

		return array_values($provenance);
	}//end run()

	/**
	 * Run one golden vector.
	 *
	 * @param PackSelfTestRun      $run    The pack, its tables, the fixture map and the vector's position.
	 * @param array<string, mixed> $vector The declared vector.
	 *
	 * @return PackRunResult
	 *
	 * @throws DslException When the vector is malformed or mismatches.
	 */
	private function vector(PackSelfTestRun $run, array $vector): PackRunResult {
		if (array_key_exists('$fixture', $vector) === true) {
			return $this->fixtureVector(run: $run, name: (string)$vector['$fixture']);
		}

		$period = (string)($vector['period'] ?? '');
		if ($period === '') {
			throw new DslException('Pack: golden vector #' . $run->index . ' mist "period".');
		}

		$result = $this->interpreter->run((array)($vector['input'] ?? []), $run->pack, $run->tables, $period);

		foreach ((array)($vector['expected'] ?? []) as $ref => $expected) {
			$this->assert($result, (string)$ref, (int)$expected, 'golden vector #' . $run->index);
		}

		return $result;
	}//end vector()

	/**
	 * Run a `$fixture` golden vector — a vector expressed in humaniq's OWN
	 * `CalculationInput`/`CalculationResult` fixture vocabulary (euros, and
	 * `awfTariff: low|high`).
	 *
	 * This form is BUNDLED-ONLY, for two reasons. It reads a file from the
	 * repository, which an uploaded pack must never be able to steer; and an
	 * uploaded pack must be self-contained (design.md D7) so its recipient can
	 * prove it before paying anyone. Uploads carry inline vectors instead.
	 *
	 * The fixture's input is mapped through the SAME boundary mapper the
	 * façade uses, so the vector proves the whole path a real wage takes —
	 * `CalculationInput` -> pack inputs -> interpreter -> components — and the
	 * two can never drift.
	 *
	 * @param PackSelfTestRun $run  The pack, its tables and the fixture map.
	 * @param string          $name The fixture path, e.g. `payroll-2026/anchor.json`.
	 *
	 * @return PackRunResult
	 *
	 * @throws DslException When the fixture is unusable or the vector mismatches.
	 */
	private function fixtureVector(PackSelfTestRun $run, string $name): PackRunResult {
		$pack = $run->pack;
		$map = $run->map;
		if ($pack->isBundled() === false) {
			throw new DslException('Pack: alleen een meegeleverd pack mag naar een fixture verwijzen ("' . $name . '"); een geüpload pack moet zijn golden vectors zelf meedragen.');
		}

		if ($map === []) {
			throw new DslException('Pack: een "$fixture"-vector vereist een "selfTest.fixtureMap" die de fixture-componenten op verwijzingen afbeeldt.');
		}

		$fixture = $this->fixture($name);
		$input = $this->inputFrom((array)$fixture['input'], $pack);
		$result = $this->interpreter->run($this->mapper->toPackInputs($input), $pack, $run->tables, $input->period);

		foreach ((array)$fixture['expected'] as $component => $euros) {
			$ref = ($map[$component] ?? null);
			if ($ref === null) {
				throw new DslException('Pack: "selfTest.fixtureMap" beeldt de component "' . $component . '" niet af (fixture ' . $name . ').');
			}

			$this->assert($result, $ref, (int)round(((float)$euros * 100)), $name);
		}

		return $result;
	}//end fixtureVector()

	/**
	 * Load and shape-check a fixture, refusing any path that could escape the
	 * fixtures directory.
	 *
	 * @param string $name The fixture path.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws DslException When the path is unsafe or the fixture is unusable.
	 */
	private function fixture(string $name): array {
		if (preg_match('#^[a-z0-9][a-z0-9-]*/[a-z0-9][a-z0-9-]*\.json$#', $name) !== 1) {
			throw new DslException('Pack: ongeldige fixtureverwijzing "' . $name . '".');
		}

		$path = self::fixturePath(name: $name);

		$decoded = json_decode((string)file_get_contents($path), true);
		if (is_array($decoded) === false || isset($decoded['input'], $decoded['expected']) === false) {
			throw new DslException('Pack: fixture "' . $name . '" mist een "input"- of "expected"-blok.');
		}

		return $decoded;
	}//end fixture()

	/**
	 * The real path of a fixture inside the fixtures directory.
	 *
	 * @param string $name The fixture path.
	 *
	 * @return string
	 *
	 * @throws DslException When the fixture does not exist or resolves outside the fixtures directory.
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-006
	 */
	private static function fixturePath(string $name): string {
		$base = realpath(__DIR__ . '/../../tests/fixtures');
		$path = realpath($base . '/' . $name);

		if ($base === false || $path === false || str_starts_with($path, $base . '/') === false) {
			throw new DslException('Pack: fixture "' . $name . '" niet gevonden.');
		}

		return $path;
	}//end fixturePath()

	/**
	 * Build a `CalculationInput` from a fixture's `input` block.
	 *
	 * @param array<string, mixed> $input The fixture's input block.
	 * @param JurisdictionPack $pack The pack (its declared jurisdiction).
	 *
	 * @return CalculationInput
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-006
	 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-003
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	private function inputFrom(array $input, JurisdictionPack $pack): CalculationInput {
		return new CalculationInput(
			wage: new CalculationWage(grossMonthlySalaryCents: (int)round(((float)$input['grossMonthly'] * 100)), dateOfBirth: (string)$input['dateOfBirth'], period: (string)$input['period'], jurisdiction: $pack->jurisdiction()),
			levies: new CalculationLevies(
				wageTax: new WageTaxElection(taxTableColor: (string)$input['taxTableColor'], loonheffingskortingToegepast: (bool)$input['loonheffingskortingToegepast'], thirtyPercentRulingRate: (float)($input['thirtyPercentRulingRate'] ?? 0.0)),
				insurance: new InsuranceTariffs(awfTariff: (string)$input['awfTariff'], aofTariff: (string)$input['aofTariff'], whkPercentage: (float)$input['whkPercentage'], verzekeringsplichtig: (bool)($input['verzekeringsplichtig'] ?? true), zvwMode: (string)($input['zvwMode'] ?? 'werkgeversheffing')),
				rvuThresholdCents: (int)round(((float)($input['rvuThreshold'] ?? 0.0) * 100)),
				rvuFinalLevyRate: (float)($input['rvuFinalLevyRate'] ?? 0.0)
			)
		);

	}//end inputFrom()

	/**
	 * Assert one expected component, reporting the expected and computed
	 * values on mismatch so a rejected pack is diagnosable by its author.
	 *
	 * @param PackRunResult $result The run's output.
	 * @param string $ref The result reference.
	 * @param int $expected The expected value, in cents.
	 * @param string $label A label for error messages.
	 *
	 * @return void
	 *
	 * @throws DslException When the values differ.
	 */
	private function assert(PackRunResult $result, string $ref, int $expected, string $label): void {
		$actual = $this->resultRef($result, $ref);

		if ($actual !== $expected) {
			throw new DslException(
				'Pack: selfTest ' . $label . ' faalt op "' . $ref . '": verwacht ' . $expected . ' cent, berekend ' . $actual . ' cent. Een pack dat zijn eigen golden vectors niet reproduceert wordt geweigerd.'
			);
		}

	}//end assert()

	/**
	 * Resolve a result-level reference: the DERIVED folds `@net`,
	 * `@employerCharges` and `@gross`, or a step/binding by id.
	 *
	 * @param PackRunResult $result The run's output.
	 * @param string $ref The result reference.
	 *
	 * @return int
	 *
	 * @throws DslException When the reference is unknown.
	 */
	private function resultRef(PackRunResult $result, string $ref): int {
		if ($ref === '@net') {
			return $result->net();
		}

		if ($ref === '@employerCharges') {
			return $result->employerCharges();
		}

		if ($ref === '@gross') {
			return $result->gross();
		}

		if (str_starts_with($ref, '@step.') === true) {
			return $result->cents(substr($ref, strlen('@step.')));
		}

		if (str_starts_with($ref, '@binding.') === true) {
			return (int)$result->binding(substr($ref, strlen('@binding.')));
		}

		throw new DslException('Pack: onbekende selfTest-verwijzing "' . $ref . '" (toegestaan: @net, @employerCharges, @gross, @step.*, @binding.*).');
	}//end resultRef()

}//end class
