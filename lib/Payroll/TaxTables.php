<?php

/**
 * Tax Tables loader
 *
 * Loads one versioned tax-year parameter file (`lib/Standards/tables/{id}.json`,
 * the payroll-core-schema chain head's verified corpus) and exposes it as
 * strongly-typed, integer-CENTS getters for `PayrollCalculator` (design.md D1).
 * Every euro-denominated leaf in the JSON is converted to integer cents at load
 * time; percentage/ratio leaves (schijventarief `percentage`, AHK/ARK/OUK `a`
 * factors, Zvw/Awf/Aof/Wko/Whk rates, vakantiebijslag rate) are exposed
 * unconverted (as plain floats on the 0-100 percentage scale, or as dimensionless
 * ratios where the Rekenvoorschriften formula itself is a straight per-euro
 * factor) so `PayrollCalculator` multiplies them directly against cents-valued
 * operands (design.md D2 worked example verifies this holds byte-exact).
 *
 * Zero Nextcloud dependencies (design.md D1): file IO only, no container, no
 * clock.
 *
 * @category Payroll
 * @package  OCA\Humaniq\Payroll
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
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll;

use RuntimeException;

/**
 * Versioned NL tax-year parameter table, integer-cents-converted.
 */
final class TaxTables {

	/**
	 * Memoised list of available table ids (globbed once, design.md D7).
	 *
	 * @var array<int, string>|null
	 */
	private static ?array $availableIdsCache = null;

	/**
	 * The parameter groups every tables document must carry.
	 *
	 * @var array<int, string>
	 */
	public const REQUIRED_GROUPS = ['loonheffing', 'heffingskortingen', 'volksverzekeringen', 'aow', 'zvw', 'werknemersverzekeringen', 'vakantiebijslag'];

	/**
	 * The uploaded-tables source factory (payroll-pack-and-cao-updates D1).
	 *
	 * @var (\Closure(): ?TaxTableSourceInterface)|null
	 */
	private static ?\Closure $sourceFactory = null;

	/**
	 * The raw decoded JSON `parameters` object.
	 *
	 * @var array<string, mixed>
	 */
	private readonly array $parameters;

	/**
	 * @param string $id The table id (e.g. `nl-2026`).
	 * @param array<string, mixed> $parameters The raw decoded `parameters` object.
	 */
	private function __construct(
		private readonly string $id,
		array $parameters,
	) {
		$this->parameters = $parameters;

	}//end __construct()

	/**
	 * Load a tables corpus: `lib/Standards/tables/{id}.json` when a bundled
	 * file owns the id, otherwise the active uploaded set for it
	 * (payroll-pack-and-cao-updates design.md D1). The bundled file always
	 * wins for its own id, so an upload can never shadow a shipped year.
	 *
	 * @param string $id The table id (e.g. `nl-2026`).
	 *
	 * @return self
	 *
	 * @throws \RuntimeException When no bundled file or active upload has the id, or the document is malformed or missing required parameter groups.
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 * @spec openspec/specs/payroll-pack-and-table-updates/spec.md#REQ-PKU-001
	 */
	public static function load(string $id): self {
		$id = trim($id);
		if ($id === '' || preg_match('/^[a-zA-Z0-9_-]+$/', $id) !== 1) {
			throw new RuntimeException('TaxTables: ongeldige tabel-id "' . $id . '".');
		}

		$path = self::tablePath(id: $id);
		if (file_exists($path) === false) {
			return self::loadUploaded(id: $id, path: $path);
		}

		$decoded = self::readTableFile(path: $path);
		$decoded['id'] = ($decoded['id'] ?? $id);

		return self::fromDocument($decoded, $path);
	}//end load()

	/**
	 * The shipped table file for a validated id.
	 *
	 * The caller checks the id against [a-zA-Z0-9_-], so the path stays inside the
	 * tables directory; the escape tells psalm the id cannot steer the read.
	 *
	 * @param string $id The validated table id.
	 *
	 * @return string
	 *
	 * @psalm-taint-escape ssrf
	 */
	private static function tablePath(string $id): string {
		return self::tablesDir() . '/' . $id . '.json';
	}//end tablePath()

	/**
	 * The active uploaded tables for an id that has no shipped table file.
	 *
	 * @param string $id   The table id.
	 * @param string $path The shipped file path that does not exist.
	 *
	 * @return self
	 *
	 * @throws RuntimeException When no uploaded tables are active for the id.
	 */
	private static function loadUploaded(string $id, string $path): self {
		$uploaded = self::uploaded($id);
		if ($uploaded === null) {
			throw new RuntimeException('TaxTables: tabelbestand niet gevonden en geen actieve geüploade tabellen voor ' . $id . ': ' . $path);
		}

		return self::fromDocument($uploaded, 'geüploade tabellen ' . $id);
	}//end loadUploaded()

	/**
	 * The decoded contents of a shipped table file.
	 *
	 * @param string $path The table file.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the file cannot be read or parsed.
	 */
	private static function readTableFile(string $path): array {
		$content = file_get_contents($path);
		if ($content === false) {
			throw new RuntimeException('TaxTables: kon tabelbestand niet lezen: ' . $path);
		}

		$decoded = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE || is_array($decoded) === false) {
			throw new RuntimeException('TaxTables: kon tabelbestand niet parsen: ' . $path . ' (' . json_last_error_msg() . ')');
		}

		return $decoded;
	}//end readTableFile()

	/**
	 * Shape-validate a decoded tables document and wrap it. Shared by the
	 * bundled file and an uploaded set, so both pass the same checks.
	 *
	 * @param array<string, mixed> $decoded The decoded document (`id` plus `parameters`).
	 * @param string $label Where the document came from, for the error message.
	 *
	 * @return self
	 *
	 * @throws \RuntimeException When `parameters` or a required parameter group is missing.
	 *
	 * @spec openspec/specs/payroll-pack-and-table-updates/spec.md#REQ-PKU-001
	 */
	public static function fromDocument(array $decoded, string $label): self {
		$parameters = ($decoded['parameters'] ?? null);
		if (is_array($parameters) === false) {
			throw new RuntimeException('TaxTables: tabelbestand mist "parameters": ' . $label);
		}

		foreach (self::REQUIRED_GROUPS as $group) {
			if (isset($parameters[$group]) === false) {
				throw new RuntimeException('TaxTables: tabelbestand mist parametergroep "' . $group . '": ' . $label);
			}
		}

		return new self((string)($decoded['id'] ?? ''), $parameters);
	}//end fromDocument()

	/**
	 * Whether a bundled tables file owns this id.
	 *
	 * @param string $id The tables id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-pack-and-table-updates/spec.md#REQ-PKU-001
	 */
	public static function isBundled(string $id): bool {
		return in_array(trim($id), self::availableIds(), true);
	}//end isBundled()

	/**
	 * Install the uploaded-tables source, as a factory resolved on first need
	 * so booting the app never reaches OpenRegister. Null removes it.
	 *
	 * @param (\Closure(): ?TaxTableSourceInterface)|null $factory The source factory.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-pack-and-table-updates/spec.md#REQ-PKU-001
	 */
	public static function useSource(?\Closure $factory): void {
		self::$sourceFactory = $factory;
	}//end useSource()

	/**
	 * The active uploaded document for an id, or null.
	 *
	 * @param string $id The tables id.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function uploaded(string $id): ?array {
		if (self::$sourceFactory === null) {
			return null;
		}

		$source = (self::$sourceFactory)();
		if (($source instanceof TaxTableSourceInterface) === false) {
			return null;
		}

		return $source->activeTables($id);
	}//end uploaded()

	/**
	 * The table id (the run's `engineVersion` stamp).
	 *
	 * @return string
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 */
	public function documentId(): string {
		return $this->id;
	}//end documentId()

	/**
	 * All table ids present under `lib/Standards/tables/` (globbed once,
	 * memoised — design.md D7, so `NlEngineChecks` performs no per-object IO).
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-007
	 */
	public static function availableIds(): array {
		if (self::$availableIdsCache !== null) {
			return self::$availableIdsCache;
		}

		$ids = [];
		foreach ((glob(self::tablesDir() . '/*.json') ?: []) as $file) {
			$ids[] = basename($file, '.json');
		}

		self::$availableIdsCache = $ids;
		return $ids;
	}//end availableIds()

	/**
	 * Reset the memoised available-ids list (test hook).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-007
	 */
	public static function resetAvailableIdsCache(): void {
		self::$availableIdsCache = null;

	}//end resetAvailableIdsCache()

	/**
	 * `Lv` — the tabelloon rounding step, in cents (`54` euro).
	 *
	 * @return int
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 */
	public function roundingStepCents(): int {
		return self::euroToCents((float)$this->leaf(['loonheffing', 'Lv', 'value']));
	}//end roundingStepCents()

	/**
	 * `Lmax` — the tabelloon ceiling above which the "systematiek 1" linear
	 * extension applies (design.md D2 step 3), in cents.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 */
	public function lmax(): int {
		return self::euroToCents((float)$this->leaf(['loonheffing', 'Lmax', 'value']));
	}//end lmax()

	/**
	 * The tijdvak factor `F` for a given tijdvak (default `maand` = 12).
	 *
	 * @param string $tijdvak One of kwartaal/maand/vierweken/week/dag.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 */
	public function tijdvakFactor(string $tijdvak = 'maand'): int {
		$factoren = (array)$this->leaf(['loonheffing', 'tijdvakFactoren', 'value']);
		return (int)($factoren[$tijdvak] ?? 12);
	}//end tijdvakFactor()

	/**
	 * The schijventarief bracket rows for one schijven-set (`belowAow`,
	 * `aowBorn1946OrLater`, `aowBorn1945OrEarlier`), cents-converted.
	 *
	 * @param string $set The schijven-set key.
	 *
	 * @return array<int, array{tot: int|null, percentage: float, a: int, c: int}>
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 */
	public function schijven(string $set): array {
		$rows = (array)$this->leaf(['loonheffing', 'schijven', $set, 'value']);

		$out = [];
		foreach ($rows as $row) {
			$out[] = [
				'tot' => $row['tot'] === null ? null : self::euroToCents((float)$row['tot']),
				'percentage' => (float)$row['percentage'],
				'a' => self::euroToCents((float)$row['a']),
				'c' => self::euroToCents((float)$row['c']),
			];
		}

		return $out;
	}//end schijven()

	/**
	 * The AHK (algemene heffingskorting) parameters for the below-AOW or
	 * AOW-age column, cents-converted (`a1` stays a dimensionless ratio).
	 *
	 * @param bool $aow True for the AOW-age column, false for below-AOW.
	 *
	 * @return array{m1: int, g1: int, g2: int, a1: float}
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 */
	public function ahk(bool $aow): array {
		$col = $aow === true ? 'aowAge' : 'belowAow';

		return [
			'm1' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'ahkm1', 'value', $col])),
			'g1' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'ahkg1', 'value', $col])),
			'g2' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'ahkg2', 'value', $col])),
			'a1' => (float)$this->leaf(['heffingskortingen', 'ahka1', 'value', $col]),
		];

	}//end ahk()

	/**
	 * The ARK (arbeidskorting) parameters for the below-AOW or AOW-age column,
	 * cents-converted (`o1..o3`/`a1` stay dimensionless ratios).
	 *
	 * @param bool $aow True for the AOW-age column, false for below-AOW.
	 *
	 * @return array{o1: float, o2: float, o3: float, a1: float, g1: int, g2: int, g3: int, g4: int, m1: int, m2: int, m3: int}
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 */
	public function ark(bool $aow): array {
		$col = $aow === true ? 'aowAge' : 'belowAow';

		return [
			'o1' => (float)$this->leaf(['heffingskortingen', 'arko1', 'value', $col]),
			'o2' => (float)$this->leaf(['heffingskortingen', 'arko2', 'value', $col]),
			'o3' => (float)$this->leaf(['heffingskortingen', 'arko3', 'value', $col]),
			'a1' => (float)$this->leaf(['heffingskortingen', 'arka1', 'value', $col]),
			'g1' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'arkg1', 'value', $col])),
			'g2' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'arkg2', 'value', $col])),
			'g3' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'arkg3', 'value', $col])),
			'g4' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'arkg4', 'value', $col])),
			'm1' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'arkm1', 'value', $col])),
			'm2' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'arkm2', 'value', $col])),
			'm3' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'arkm3', 'value', $col])),
		];

	}//end ark()

	/**
	 * The OUK (ouderenkorting) parameters — AOW-age only (`belowAow` is null
	 * in the tables, n.v.t.), cents-converted (`a1` stays a ratio).
	 *
	 * @return array{m1: int, g1: int, g2: int, a1: float}
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-002
	 */
	public function ouk(): array {
		return [
			'm1' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'oukm1', 'value', 'aowAge'])),
			'g1' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'oukg1', 'value', 'aowAge'])),
			'g2' => self::euroToCents((float)$this->leaf(['heffingskortingen', 'oukg2', 'value', 'aowAge'])),
			'a1' => (float)$this->leaf(['heffingskortingen', 'ouka1', 'value', 'aowAge']),
		];

	}//end ouk()

	/**
	 * The informative volksverzekeringen split rates (percentage scale,
	 * design.md D2 step 7).
	 *
	 * @return array{aow: float, anw: float, wlz: float}
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 */
	public function volksverzekeringenRates(): array {
		return [
			'aow' => (float)$this->leaf(['volksverzekeringen', 'aow', 'value']),
			'anw' => (float)$this->leaf(['volksverzekeringen', 'anw', 'value']),
			'wlz' => (float)$this->leaf(['volksverzekeringen', 'wlz', 'value']),
		];

	}//end volksverzekeringenRates()

	/**
	 * The statutory AOW-leeftijd in whole years (`67`).
	 *
	 * @return int
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-002
	 */
	public function aowLeeftijdJaren(): int {
		return (int)$this->leaf(['aow', 'leeftijdJaren', 'value']);
	}//end aowLeeftijdJaren()

	/**
	 * Zvw rates (percentage scale) plus the monthly maximum bijdrageloon in
	 * cents (design.md D2 step 8 — the same monthly cap as the
	 * werknemersverzekeringen maximumpremieloon, since both share the same
	 * annual maximum in `nl-2026.json`).
	 *
	 * @return array{werkgeversheffing: float, inhouding: float, maximumBijdrageloonMaand: int}
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 */
	public function zvw(): array {
		return [
			'werkgeversheffing' => (float)$this->leaf(['zvw', 'werkgeversheffing', 'value']),
			'inhouding' => (float)$this->leaf(['zvw', 'inhouding', 'value']),
			'maximumBijdrageloonMaand' => self::euroToCents((float)$this->leaf(['werknemersverzekeringen', 'maximumpremieloon', 'value', 'maand'])),
		];

	}//end zvw()

	/**
	 * Werknemersverzekeringen rates (percentage scale) plus the monthly
	 * maximum premieloon in cents (design.md D2 step 9).
	 *
	 * @return array{maximumPremieloonMaand: int, awfLaag: float, awfHoog: float, aofLaag: float, aofHoog: float, wkoOpslag: float, whkDefault: float}
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 */
	public function werknemersverzekeringen(): array {
		return [
			'maximumPremieloonMaand' => self::euroToCents((float)$this->leaf(['werknemersverzekeringen', 'maximumpremieloon', 'value', 'maand'])),
			'awfLaag' => (float)$this->leaf(['werknemersverzekeringen', 'awf', 'value', 'laag']),
			'awfHoog' => (float)$this->leaf(['werknemersverzekeringen', 'awf', 'value', 'hoog']),
			'aofLaag' => (float)$this->leaf(['werknemersverzekeringen', 'aof', 'value', 'laag']),
			'aofHoog' => (float)$this->leaf(['werknemersverzekeringen', 'aof', 'value', 'hoog']),
			'wkoOpslag' => (float)$this->leaf(['werknemersverzekeringen', 'wkoOpslag', 'value']),
			'whkDefault' => (float)$this->leaf(['werknemersverzekeringen', 'whk', 'value']),
		];

	}//end werknemersverzekeringen()

	/**
	 * The vakantiebijslag minimum rate (percentage scale, `8.0`).
	 *
	 * @return float
	 *
	 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
	 */
	public function vakantiebijslagRate(): float {
		return (float)$this->leaf(['vakantiebijslag', 'minRatePercent', 'value']);
	}//end vakantiebijslagRate()

	/**
	 * The special-rate bands (tabel bijzondere beloningen) of one column, and
	 * whether the leaf may be used to tax a payment (payroll-reservation-payouts
	 * D1, D3): `usable` is false while the leaf is unverified or a placeholder.
	 *
	 * @param string $colour     The table colour, `wit` or `groen`.
	 * @param bool   $aow        Whether the employee has reached AOW age.
	 * @param bool   $withKorting Whether the loonheffingskorting is applied.
	 *
	 * @return array{bands: array<int, array{totCents: int|null, percentage: float}>, usable: bool}
	 *
	 * @throws RuntimeException When the group, the colour or the column is missing.
	 *
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-engine-shall-tax-a-special-payment-at-the-special-rate-req-rsp-001
	 */
	public function bijzondereBeloningen(string $colour, bool $aow, bool $withKorting): array {
		$leaf = $this->resolveLeaf(segments: ['bijzondereBeloningen', $colour, ($aow === true ? 'aowAge' : 'belowAow'), ($withKorting === true ? 'metKorting' : 'zonderKorting')]);
		if (is_array($leaf['value']) === false) {
			throw new RuntimeException('TaxTables (' . $this->id . '): bijzondereBeloningen.' . $colour . ' is geen bandenlijst.');
		}

		return ['bands' => self::bandsOf(rows: $leaf['value']), 'usable' => self::isVerified(provenance: ($leaf['provenance'] ?? null))];
	}//end bijzondereBeloningen()

	/**
	 * The special-rate bands as cents and percentages.
	 *
	 * @param array<int, array<string, mixed>> $rows The raw bands.
	 *
	 * @return array<int, array{totCents: int|null, percentage: float}>
	 */
	private static function bandsOf(array $rows): array {
		$bands = [];
		foreach ($rows as $band) {
			$tot = ($band['tot'] ?? null);
			$bands[] = [
				'totCents' => ($tot === null ? null : self::euroToCents((float)$tot)),
				'percentage' => (float)($band['percentage'] ?? 0),
			];
		}

		return $bands;
	}//end bandsOf()

	/**
	 * Whether the provenance marks the figures verified and not placeholders.
	 *
	 * @param mixed $provenance The leaf's provenance block.
	 *
	 * @return bool
	 */
	private static function isVerified(mixed $provenance): bool {
		return is_array($provenance) === true && ($provenance['verified'] ?? false) === true && ($provenance['placeholder'] ?? false) === false;
	}//end isVerified()

	/**
	 * The WML (Wet minimumloon) parameters: `referentiemaandloon`, the
	 * verified full-time statutory reference monthly wage, cents-converted
	 * (sick-pay-calc design.md D3 — the year-1 loondoorbetaling floor is
	 * scaled from this single verified table value, never a hard-coded
	 * number).
	 *
	 * @return array{referentiemaandloonCents: int}
	 *
	 * @spec openspec/specs/sick-pay-calc/spec.md#REQ-SICK-002
	 */
	public function wml(): array {
		return [
			'referentiemaandloonCents' => self::euroToCents((float)$this->leaf(['wml', 'referentiemaandloon', 'value'])),
		];

	}//end wml()

	/**
	 * The gebruikelijkloonregeling 2026 norm (dga-payroll-mode design.md D4):
	 * the minimum annual customary salary a DGA (director-major-shareholder)
	 * must be paid (Wet LB 1964 art. 12a), cents-converted. Not read by
	 * `PayrollCalculator` — this exists solely for `NlDgaChecks` and any
	 * future gebruikelijkloon-facing UI, the `wml()`/`referentiemaandloonCents`
	 * precedent (consumed only by `SickPayCalculator`, never
	 * `PayrollCalculator`).
	 *
	 * @return array{jaarnormCents: int}
	 *
	 * @spec openspec/specs/dga-payroll-mode/spec.md#REQ-DGA-003
	 */
	public function gebruikelijkloon(): array {
		return [
			'jaarnormCents' => self::euroToCents((float)$this->leaf(['gebruikelijkloon', 'jaarnorm', 'value'])),
		];

	}//end gebruikelijkloon()

	/**
	 * The 30%-ruling (expatregeling, Wet LB 1964 art. 31a) rate/cap/norm
	 * parameters from the `dertigProcentRegeling` table group
	 * (30-procent-regeling design.md D3): `percent` stays on the percentage
	 * scale (0-100) -- the vakantiebijslagRate()/zvw() precedent --
	 * `aftoppingsgrensMaandCents`/`salarisnormAlgemeenCents`/
	 * `salarisnormMasterOnder30Cents` are cents-converted since they are
	 * compared directly against wage amounts in cents, and `maxDurationMonths`
	 * is a plain month count. Not read by `PayrollCalculator` (the pack reads
	 * the raw corpus via `@table.*` refs); this exists for
	 * `PayrollRunService`'s exemption re-derivation and the `NlPayrollChecks`
	 * 30%-ruling corpus rules -- the `bijtellingPrivegebruikAuto()` precedent.
	 * `aftoppingsgrensJaarCents` is the SAME WNT-norm leaf's ANNUAL figure
	 * (`aftoppingsgrens.jaar`, EUR 262.000/jaar in 2026), read by `NlWntChecks`
	 * for the `nl-wnt-norm-overschrijding` check -- the single, shared home for
	 * the WNT-norm datum, never re-declared in a second corpus file
	 * (wnt-disclosure design.md D1).
	 *
	 * @return array{percent: float, maxDurationMonths: int, aftoppingsgrensMaandCents: int, aftoppingsgrensJaarCents: int, salarisnormAlgemeenCents: int, salarisnormMasterOnder30Cents: int}
	 *
	 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-001
	 * @spec openspec/specs/wnt-disclosure/spec.md#REQ-WNT-003
	 */
	public function dertigProcentRegeling(): array {
		return [
			'percent' => (float)$this->leaf(['dertigProcentRegeling', 'percent', 'value']),
			'maxDurationMonths' => (int)$this->leaf(['dertigProcentRegeling', 'maxDurationMonths', 'value']),
			'aftoppingsgrensMaandCents' => self::euroToCents((float)$this->leaf(['dertigProcentRegeling', 'aftoppingsgrens', 'value', 'maand'])),
			'aftoppingsgrensJaarCents' => self::euroToCents((float)$this->leaf(['dertigProcentRegeling', 'aftoppingsgrens', 'value', 'jaar'])),
			'salarisnormAlgemeenCents' => self::euroToCents((float)$this->leaf(['dertigProcentRegeling', 'salarisnormAlgemeen', 'value'])),
			'salarisnormMasterOnder30Cents' => self::euroToCents((float)$this->leaf(['dertigProcentRegeling', 'salarisnormMasterOnder30', 'value'])),
		];

	}//end dertigProcentRegeling()

	/**
	 * The werkkostenregeling (WKR) vrije-ruimte tranche + eindheffing
	 * parameters from the `wkr` table group (wkr-administration design.md
	 * D2/D4): `tranche1Percent`/`tranche2Percent`/`eindheffingPercent` stay on
	 * the percentage scale (0-100), `tranche1GrensCents` is cents-converted —
	 * the vakantiebijslagRate()/zvw() precedent.
	 *
	 * @return array{tranche1Percent: float, tranche1GrensCents: int, tranche2Percent: float, eindheffingPercent: float}
	 *
	 * @spec openspec/specs/wkr-administration/spec.md#REQ-WKR-002
	 */
	public function wkr(): array {
		return [
			'tranche1Percent' => (float)$this->leaf(['wkr', 'vrijeRuimteTranche1Percent', 'value']),
			'tranche1GrensCents' => self::euroToCents((float)$this->leaf(['wkr', 'vrijeRuimteTranche1Grens', 'value'])),
			'tranche2Percent' => (float)$this->leaf(['wkr', 'vrijeRuimteTranche2Percent', 'value']),
			'eindheffingPercent' => (float)$this->leaf(['wkr', 'eindheffingPercent', 'value']),
		];

	}//end wkr()

	/**
	 * The bijtelling privegebruik auto rate/cap parameters (fleet-bijtelling
	 * design.md D2): `standardPercent`/`evReducedPercent` stay on the
	 * percentage scale (0-100) -- the vakantiebijslagRate()/zvw() precedent --
	 * `evReducedCataloguswaardeCapCents` is cents-converted since it is
	 * compared directly against a Vehicle's cataloguswaarde in cents.
	 *
	 * @return array{standardPercent: float, evReducedPercent: float, evReducedCataloguswaardeCapCents: int}
	 *
	 * @spec openspec/specs/fleet-bijtelling/spec.md#REQ-FLEET-002
	 */
	public function bijtellingPrivegebruikAuto(): array {
		return [
			'standardPercent' => (float)$this->leaf(['bijtellingPrivegebruikAuto', 'standardPercent', 'value']),
			'evReducedPercent' => (float)$this->leaf(['bijtellingPrivegebruikAuto', 'evReducedPercent', 'value']),
			'evReducedCataloguswaardeCapCents' => self::euroToCents((float)$this->leaf(['bijtellingPrivegebruikAuto', 'evReducedCataloguswaardeCap', 'value'])),
		];

	}//end bijtellingPrivegebruikAuto()

	/**
	 * The treatment of one special regime from the `specialRegimes` table group
	 * (payroll-special-regimes design.md D2): the tax table colour, whether
	 * employee insurances apply, the Zvw mode and, for the early-retirement
	 * regime, the monthly final-levy threshold in cents and the final-levy rate
	 * on the percentage scale (0-100). A regime without the threshold leaves
	 * reports 0 for both, which the pack reads as "no final levy".
	 *
	 * `unverified` lists the dotted path of every leaf of the regime that is
	 * unverified or a placeholder; the run refuses to pay under a regime while
	 * that list is not empty.
	 *
	 * A regime whose treatment depends on how the pay qualifies carries a
	 * `wageKinds` object: one set of `taxTableColor`, `werknemersverzekeringen`
	 * and `zvwMode` leaves per wage kind (`former-employment`,
	 * `current-employment`). The wage kind picks that set; without one, the
	 * regime reads `former-employment`. A wage kind the regime does not carry
	 * is refused like a missing regime.
	 *
	 * @param string      $regime   The regime key (`rvu`, `wachtgeld`, `politiek-ambt`).
	 * @param string|null $wageKind The wage kind of the pay, or null for the default.
	 *
	 * @return array{taxTableColor: string, werknemersverzekeringen: bool, zvwMode: string, thresholdPerMonthCents: int, finalLevyRate: float, unverified: list<string>}
	 *
	 * @throws \RuntimeException When the tables carry no such regime or it lacks a required leaf.
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	public function specialRegime(string $regime, ?string $wageKind=null): array {
		$node = $this->leaf(['specialRegimes', $regime]);
		if (is_array($node) === false) {
			throw new RuntimeException('TaxTables (' . $this->id . '): ontbrekende parameter "specialRegimes.' . $regime . '".');
		}

		[$threshold, $rate] = $this->finalLevyOf(node: $node, regime: $regime);
		[$treatment, $unverified] = $this->regimeTreatment(regime: $regime, wageKind: $wageKind);
		return [
			'taxTableColor' => (string)$this->leaf([...$treatment, 'taxTableColor', 'value']),
			'werknemersverzekeringen' => (bool)$this->leaf([...$treatment, 'werknemersverzekeringen', 'value']),
			'zvwMode' => (string)$this->leaf([...$treatment, 'zvwMode', 'value']),
			'thresholdPerMonthCents' => $threshold,
			'finalLevyRate' => $rate,
			'unverified' => $unverified,
		];

	}//end specialRegime()

	/**
	 * The leaf path a special regime reads (its wage kind when it has any) and the unverified leaves under it.
	 *
	 * The caller has checked that the regime node exists (specialRegime()).
	 *
	 * @param string      $regime   The regime name.
	 * @param string|null $wageKind The wage kind for a regime with `wageKinds`.
	 *
	 * @return array{0: array<int, string>, 1: array<int, string>}
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	private function regimeTreatment(string $regime, ?string $wageKind): array {
		$treatment = ['specialRegimes', $regime];
		$node = (array)$this->leaf($treatment);
		$unverified = self::unverifiedLeaves(node: $node, path: 'specialRegimes.' . $regime);
		if (array_key_exists('wageKinds', $node) === true) {
			$kind = self::wageKindOrDefault($wageKind);
			$treatment = ['specialRegimes', $regime, 'wageKinds', $kind];
			$kindNode = $this->leaf($treatment);
			$unverified = array_merge(
				$unverified,
				self::unverifiedLeaves(node: (is_array($kindNode) === true ? $kindNode : []), path: implode('.', $treatment))
			);
		}

		return [$treatment, $unverified];

	}//end regimeTreatment()

	/**
	 * The wage kind a regime with `wageKinds` reads: the given one, or
	 * `former-employment` when none is given.
	 *
	 * @param string|null $wageKind The wage kind of the pay, or null.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	private static function wageKindOrDefault(?string $wageKind): string {
		$kind = trim((string)$wageKind);

		return $kind === '' ? 'former-employment' : $kind;
	}//end wageKindOrDefault()

	/**
	 * The paths of a regime's value leaves that are not verified, or still a placeholder.
	 *
	 * @param array<string, mixed> $node The regime's node, or one wage kind's node of it.
	 * @param string               $path The node's dotted path.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	private static function unverifiedLeaves(array $node, string $path): array {
		$unverified = [];
		foreach ($node as $key => $leaf) {
			if (is_array($leaf) === true && array_key_exists('value', $leaf) === true && self::isUnverified($leaf) === true) {
				$unverified[] = $path . '.' . $key;
			}
		}

		return $unverified;
	}//end unverifiedLeaves()

	/**
	 * Whether a value leaf is not verified yet or still a placeholder.
	 *
	 * @param array<string, mixed> $leaf The leaf.
	 *
	 * @return bool
	 */
	private static function isUnverified(array $leaf): bool {
		return ($leaf['verified'] ?? false) !== true || ($leaf['placeholder'] ?? false) === true;
	}//end isUnverified()

	/**
	 * A regime's final-levy threshold in cents and rate, or zero for a regime without one.
	 *
	 * @param array<string, mixed> $node   The regime's node.
	 * @param string               $regime The regime key.
	 *
	 * @return array{0: int, 1: float}
	 *
	 * @spec openspec/specs/payroll-special-regimes/spec.md
	 */
	private function finalLevyOf(array $node, string $regime): array {
		if (array_key_exists('thresholdPerMonth', $node) === false && array_key_exists('finalLevyRate', $node) === false) {
			return [0, 0.0];
		}

		return [
			self::euroToCents((float)$this->leaf(['specialRegimes', $regime, 'thresholdPerMonth', 'value'])),
			(float)$this->leaf(['specialRegimes', $regime, 'finalLevyRate', 'value']),
		];
	}//end finalLevyOf()

	/**
	 * Convert a euro amount to integer cents using this class's own rule
	 * (jurisdiction-packs design.md D4: the euro-to-cents conversion stays
	 * exactly where it is today rather than being reimplemented in the
	 * interpreter). Used by the DSL's `bracket` op, whose declared rows carry
	 * euro-denominated `tot`/`a`/`c` fields.
	 *
	 * @param float $euro The euro amount.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-002
	 */
	public function toCents(float $euro): int {
		return self::euroToCents($euro);
	}//end toCents()

	/**
	 * Resolve a jurisdiction-pack `@table.*` reference path against this
	 * table's `parameters` object (jurisdiction-packs design.md D4: the pack
	 * REFERENCES the verified corpus, it never copies it).
	 *
	 * Walking rule: each path segment descends one level; whenever the node
	 * reached is a `{value, source, verified}` provenance leaf, it is
	 * unwrapped to its `value` and any remaining segments continue into that
	 * value. This handles every shape the corpus uses uniformly --
	 * `loonheffing.Lv` (scalar leaf), `loonheffing.tijdvakFactoren.maand`
	 * (leaf holding a map), `loonheffing.schijven.belowAow` (a group of
	 * leaves), and `heffingskortingen.ahkm1.belowAow` (leaf holding a column
	 * map).
	 *
	 * `$toCents` applies this class's own euro-to-cents conversion, so the
	 * conversion stays exactly where it is today (design.md D4) rather than
	 * being reimplemented in the interpreter. The corpus carries no unit
	 * marker on its leaves (`Lv: 54` is euro, `zvw.werkgeversheffing: 6.1` is
	 * a percentage), so the unit is DECLARED by the referencing pack via the
	 * `:cents` ref suffix -- unit knowledge lives in config, not in the
	 * interpreter.
	 *
	 * @param array<int, string> $segments The `@table.` path segments (already index-resolved).
	 * @param bool $toCents Whether to convert the resolved euro value to integer cents.
	 *
	 * @return array{value: mixed, provenance: array{path: string, source: string, verified: bool, placeholder: bool}|null}
	 *
	 * @throws \RuntimeException When any path segment is missing.
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-001
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-006
	 */
	public function resolveLeaf(array $segments, bool $toCents = false): array {
		$current = [
			'value' => $this->parameters,
			'provenance' => null,
		];
		$walked = [];

		foreach ($segments as $segment) {
			$current = $this->unwrapped(current: $current, walked: $walked);
			$walked[] = $segment;
			$current['value'] = $this->childAt(node: $current['value'], walked: $walked);
		}

		$current = $this->unwrapped(current: $current, walked: $walked);
		if ($toCents === true) {
			$current['value'] = $this->inCents(node: $current['value'], walked: $walked);
		}

		return $current;

	}//end resolveLeaf()

	/**
	 * The resolution with its value unwrapped when it is a provenance leaf.
	 *
	 * @param array{value: mixed, provenance: array<string, mixed>|null} $current The resolution so far.
	 * @param array<int, string>                                          $walked  The path walked so far.
	 *
	 * @return array{value: mixed, provenance: array<string, mixed>|null}
	 */
	private function unwrapped(array $current, array $walked): array {
		$unwrapped = $this->unwrapLeaf($current['value'], $walked);
		if ($unwrapped === null) {
			return $current;
		}

		return [
			'value' => $unwrapped['value'],
			'provenance' => $unwrapped['provenance'],
		];

	}//end unwrapped()

	/**
	 * The child at the last walked segment.
	 *
	 * @param mixed              $node   The node.
	 * @param array<int, string> $walked The path walked, ending with the segment.
	 *
	 * @return mixed
	 *
	 * @throws RuntimeException When the node has no such child.
	 */
	private function childAt(mixed $node, array $walked): mixed {
		$segment = $walked[(count($walked) - 1)];
		if (is_array($node) === false || array_key_exists($segment, $node) === false) {
			throw new RuntimeException('TaxTables (' . $this->id . '): ontbrekende parameter "' . implode('.', $walked) . '".');
		}

		return $node[$segment];

	}//end childAt()

	/**
	 * An amount leaf in cents.
	 *
	 * @param mixed              $node   The leaf value.
	 * @param array<int, string> $walked The path walked.
	 *
	 * @return int
	 *
	 * @throws RuntimeException When the leaf is not an amount.
	 */
	private function inCents(mixed $node, array $walked): int {
		if (is_int($node) === false && is_float($node) === false) {
			throw new RuntimeException('TaxTables (' . $this->id . '): parameter "' . implode('.', $walked) . '" is geen bedrag en kan niet naar centen worden omgezet.');
		}

		return self::euroToCents((float)$node);

	}//end inCents()

	/**
	 * Unwrap a `{value, source, verified}` provenance leaf, returning its
	 * `value` plus the leaf's provenance, or null when the node is not a
	 * provenance leaf.
	 *
	 * @param mixed $node The current node.
	 * @param array<int, string> $walked The path walked so far (for the provenance stamp).
	 *
	 * @return array{value: mixed, provenance: array{path: string, source: string, verified: bool, placeholder: bool}}|null
	 */
	private function unwrapLeaf(mixed $node, array $walked): ?array {
		if (is_array($node) === false || array_key_exists('value', $node) === false) {
			return null;
		}

		return [
			'value' => $node['value'],
			'provenance' => [
				'path' => implode('.', $walked),
				'source' => (string)($node['source'] ?? ''),
				'verified' => (bool)($node['verified'] ?? false),
				'placeholder' => (bool)($node['placeholder'] ?? false),
			],
		];

	}//end unwrapLeaf()

	/**
	 * Read a nested leaf from `parameters` by path, throwing when absent —
	 * a malformed/incomplete table file must never silently compute a wrong
	 * amount.
	 *
	 * @param array<int, string> $path The nested key path.
	 *
	 * @return mixed
	 *
	 * @throws \RuntimeException When any path segment is missing.
	 */
	private function leaf(array $path): mixed {
		$node = $this->parameters;
		$walked = [];
		foreach ($path as $segment) {
			$walked[] = $segment;
			if (is_array($node) === false || array_key_exists($segment, $node) === false) {
				throw new RuntimeException('TaxTables (' . $this->id . '): ontbrekende parameter "' . implode('.', $walked) . '".');
			}

			$node = $node[$segment];
		}

		return $node;
	}//end leaf()

	/**
	 * Convert a euro amount to integer cents (round-half-away-from-zero).
	 *
	 * @param float $euro The euro amount.
	 *
	 * @return int
	 */
	private static function euroToCents(float $euro): int {
		return (int)round($euro * 100);
	}//end euroToCents()

	/**
	 * The absolute path to `lib/Standards/tables/`.
	 *
	 * @return string
	 */
	private static function tablesDir(): string {
		return __DIR__ . '/../Standards/tables';
	}//end tablesDir()

}//end class
