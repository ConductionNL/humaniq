<?php

/**
 * WKR (Werkkostenregeling) Assessment Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Rolls the cross-object fiscale loonsom (Σ Payslip.grossPay) and the
 * administration's WkrDeclarations into an idempotent, per-(administrationId,
 * year) `WkrAssessment` (wkr-administration design.md D5): reads the SAME
 * aggregate `RuleAuditService::buildWkrContext()` builds (its own `loadAll`
 * pass over Payslip/PayrollRun/WkrDeclaration — same numbers, same year
 * derivation, same administration resolution), computes the available vrije
 * ruimte / used / excess / eindheffingDue / status via
 * `NlWkrChecks::availableVrijeRuimteCents()` (the single source of the tranche
 * arithmetic both the check and this service share, so they can never
 * disagree), and upserts the `WkrAssessment` keyed on (administrationId, year)
 * through OpenRegister's ObjectService — the `PayrollMutationService::persist()`
 * probe-then-upsert idiom.
 *
 * This service is PURE and read-only over Payslip/PayrollRun/WkrDeclaration:
 * it never constructs `PayrollCalculator`, never re-derives a payslip's
 * withholding, and never writes anything except the one idempotent
 * `WkrAssessment` per (administrationId, year) — the fiscale loonsom is Σ
 * already-persisted `grossPay`, so the assessment cannot drift from the
 * payroll engine (design.md D5, the PayrollMutationService "reads and
 * subtracts, never recomputes" discipline). All monetary arithmetic is
 * integer cents; euros only at the read/write boundary (the
 * PayrollMutationService cents<->euros convention).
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
 * @spec openspec/specs/wkr-administration/spec.md#REQ-WKR-003
 * @spec openspec/specs/wkr-administration/spec.md#REQ-WKR-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\WkrServiceInterface;
use OCA\Humaniq\Standards\Checks\NlWkrChecks;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Support\ResolvesObjectService;
use OCA\Humaniq\Support\LoadsAllRows;
use OCA\Humaniq\Support\RoundsToCents;

/**
 * Cross-object loonsom -> vrije-ruimte roll-up, upserted as an idempotent
 * WkrAssessment per (administrationId, year).
 */
class WkrService implements WkrServiceInterface {

	use ConvertsRowsToArrays;
	use ResolvesObjectService;
	use LoadsAllRows;
	use RoundsToCents;

	/**
	 * Max objects loaded per type.
	 *
	 * @var int
	 */
	private const LIMIT = 10000;

	/**
	 * The aggregate of an administration-year without payslips or declarations.
	 *
	 * @var array<string, float>
	 */
	private const EMPTY_AGGREGATE = [
		'loonsom' => 0.0,
		'payslipWkrUsed' => 0.0,
		'vrijeRuimteDeclared' => 0.0,
		'eindheffingDeclared' => 0.0,
	];

	/**
	 * The tables id the assessment stamps as `engineVersion` — the only NL
	 * table shipped today (the `NlWkrChecks::tables()` precedent).
	 *
	 * @var string
	 */
	private const ENGINE_VERSION = 'nl-2026';

	/**
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param SettingsService $settingsService Register slug source.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Compute and idempotently upsert the WkrAssessment for one
	 * (administrationId, year) pair (spec.md REQ-WKR-003). Reads the
	 * cross-object fiscale loonsom + vrije-ruimte-used aggregate, computes the
	 * available vrije ruimte / excess / eindheffingDue / status via
	 * `NlWkrChecks`'s shared tranche arithmetic, and upserts the persisted
	 * WkrAssessment keyed on (administrationId, year) — recomputing for the
	 * same pair updates the existing record in place, never duplicates.
	 *
	 * @param string $administrationId The administration to assess.
	 * @param int $year The fiscal year to assess.
	 *
	 * @return array<string, mixed> Outcome: {status, message, assessment}.
	 *
	 * @spec openspec/specs/wkr-administration/spec.md#REQ-WKR-003
	 */
	#[Override]
	public function assess(string $administrationId, int $year): array {
		$administrationId = trim($administrationId);
		$refusal = self::inputRefusal($administrationId, $year);
		if ($refusal !== null) {
			return $this->outcome('failed', $refusal);
		}

		$aggregate = ($this->buildAggregate()[$administrationId][$year] ?? self::EMPTY_AGGREGATE);
		$payload = ['administrationId' => $administrationId, 'year' => $year] + self::assessment($aggregate) + [
			'engineVersion' => self::ENGINE_VERSION,
			'assessedAt' => gmdate('Y-m-d\TH:i:s\Z'),
		];

		return $this->saveAssessment($payload);
	}//end assess()

	/**
	 * Why an assessment cannot be made for these inputs, or null.
	 *
	 * @param string $administrationId The trimmed administration id.
	 * @param int    $year             The fiscal year.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/wkr-administration/spec.md#REQ-WKR-003
	 */
	private static function inputRefusal(string $administrationId, int $year): string|null {
		if ($administrationId === '') {
			return 'administrationId is verplicht.';
		}

		if ($year <= 0) {
			return 'year is verplicht en moet een positief jaartal zijn.';
		}

		return null;
	}//end inputRefusal()

	/**
	 * The assessed amounts of one administration-year: fiscal wage sum, the
	 * available and used vrije ruimte, the excess and the eindheffing due.
	 *
	 * @param array<string, float> $aggregate The year's loonsom and WKR use.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/wkr-administration/spec.md#REQ-WKR-003
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) NlWkrChecks holds the WKR tranche arithmetic as pure functions over the memoised tax tables, so the assessment and the audit rule compute with one formula; the NlFleetChecks precedent.
	 */
	private static function assessment(array $aggregate): array {
		$cents = self::assessmentCents($aggregate);
		$over = ($cents['excess'] > 0);

		return [
			'fiscaleLoonsom' => self::euros($cents['loonsom']),
			'vrijeRuimte' => self::euros($cents['available']),
			'vrijeRuimteUsed' => self::euros($cents['used']),
			'vrijeRuimteRemaining' => self::euros(max(0, ($cents['available'] - $cents['used']))),
			'excess' => self::euros($cents['excess']),
			'eindheffingRate' => ($over === true ? NlWkrChecks::eindheffingPercent() : null),
			'eindheffingDue' => self::euros((int)round($cents['excess'] * (NlWkrChecks::eindheffingPercent() / 100))),
			'status' => ($over === true ? 'eindheffing-verschuldigd' : 'binnen-vrije-ruimte'),
		];
	}//end assessment()

	/**
	 * The year's figures in cents, through NlWkrChecks' tranche arithmetic.
	 *
	 * @param array<string, float> $aggregate The year's loonsom and WKR use.
	 *
	 * @return array{loonsom: int, available: int, used: int, excess: int}
	 *
	 * @spec openspec/specs/wkr-administration/spec.md#REQ-WKR-003
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) NlWkrChecks holds the WKR tranche arithmetic as pure functions over the memoised tax tables, so the assessment and the audit rule compute with one formula; the NlFleetChecks precedent.
	 */
	private static function assessmentCents(array $aggregate): array {
		$loonsomCents = self::cents($aggregate['loonsom']);
		$usedCents = (self::cents($aggregate['payslipWkrUsed']) + self::cents($aggregate['vrijeRuimteDeclared']));
		$availableCents = NlWkrChecks::availableVrijeRuimteCents($loonsomCents);

		return ['loonsom' => $loonsomCents, 'available' => $availableCents, 'used' => $usedCents, 'excess' => max(0, ($usedCents - $availableCents))];
	}//end assessmentCents()

	/**
	 * Upsert the WkrAssessment keyed on (administrationId, year).
	 *
	 * @param array<string, mixed> $payload The assessment.
	 *
	 * @return array<string, mixed> Outcome: {status, message, assessment}.
	 *
	 * @spec openspec/specs/wkr-administration/spec.md#REQ-WKR-003
	 */
	private function saveAssessment(array $payload): array {
		$existing = $this->findExistingAssessment($payload['administrationId'], $payload['year']);
		try {
			$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register(), schema: 'WkrAssessment'), uuid: ($existing === null ? null : $this->idOf($existing)));
			$saved = $this->toArray($this->objectService()->saveObject(object: $payload, options: $options, _rbac: false, _multitenancy: false));
		} catch (\Throwable $e) {
			$this->logger->error('WkrService: kon WkrAssessment niet opslaan: ' . $e->getMessage());
			return $this->outcome('failed', 'Opslaan van de WKR-beoordeling is mislukt: ' . $e->getMessage());
		}

		return $this->outcome('ok', 'WKR-beoordeling berekend.', $saved);
	}//end saveAssessment()

	/**
	 * `--all` path (spec.md REQ-WKR-005): assess every distinct
	 * (administrationId, year) pair found across the payslips.
	 *
	 * @return array<int, array<string, mixed>> One outcome per (administrationId, year) pair.
	 *
	 * @spec openspec/specs/wkr-administration/spec.md#REQ-WKR-005
	 */
	#[Override]
	public function assessAll(): array {
		$outcomes = [];
		foreach ($this->buildAggregate() as $administrationId => $byYear) {
			foreach (array_keys($byYear) as $year) {
				$outcomes[] = array_merge(
					['administrationId' => $administrationId, 'year' => $year],
					$this->assess($administrationId, (int)$year)
				);
			}
		}

		return $outcomes;
	}//end assessAll()

	/**
	 * Build the SAME per-(administrationId, year) fiscale-loonsom + vrije-
	 * ruimte-used aggregate `RuleAuditService::buildWkrContext()` builds (its
	 * own `loadAll` pass, design.md D5 — "reads the same cross-object
	 * aggregate"): resolves each Payslip's effective administrationId (own
	 * field, else via `payrollRunId` -> PayrollRun.administrationId), derives
	 * its year from `period`, and sums declarations by category.
	 *
	 * @return array<string, array<int, array<string, float>>>
	 */
	private function buildAggregate(): array {
		$aggregate = new WkrAggregate();
		$this->addPayslips($aggregate, $this->administrationIdsByRun());
		$this->addOpeningBalances($aggregate);
		$this->addDeclarations($aggregate);

		return $aggregate->toArray();
	}//end buildAggregate()

	/**
	 * Add every attributable Payslip's grossPay and wkrUsed to the bucket of
	 * its effective administrationId and wage year; a payslip without either
	 * is left out.
	 *
	 * @param WkrAggregate $aggregate The aggregate being built.
	 * @param array<string, string> $runsById Run administrationIds keyed by run id.
	 *
	 * @return void
	 */
	private function addPayslips(WkrAggregate $aggregate, array $runsById): void {
		foreach ($this->loadAll('Payslip') as $payslip) {
			$administrationId = $this->payslipAdministrationId($payslip, $runsById);
			if ($administrationId === '') {
				continue;
			}

			$year = self::yearFromPeriod((string)($payslip['period'] ?? ''));
			if ($year === null) {
				continue;
			}

			$aggregate->selectBucket($administrationId, $year)
				->add('loonsom', (float)($payslip['grossPay'] ?? 0))
				->add('payslipWkrUsed', (float)($payslip['wkrUsed'] ?? 0));
		}
	}//end addPayslips()

	/**
	 * Add every opening balance's gross wage to the loonsom of its
	 * administration and year: the months a previous package paid count
	 * towards the year's fiscal wage bill (payroll-period-edge-cases D6).
	 *
	 * @param WkrAggregate $aggregate The aggregate being built.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-003
	 */
	private function addOpeningBalances(WkrAggregate $aggregate): void {
		foreach ($this->loadAll('PayrollOpeningBalance') as $balance) {
			$administrationId = trim((string)($balance['administrationId'] ?? ''));
			$year = (int)($balance['year'] ?? 0);
			if ($administrationId === '' || $year === 0) {
				continue;
			}

			$aggregate->selectBucket($administrationId, $year)->add('loonsom', (float)($balance['grossWage'] ?? 0));
		}
	}//end addOpeningBalances()

	/**
	 * Add every counted WkrDeclaration's amount to its (administrationId,
	 * year) bucket; declarations without an administration or year, and
	 * gericht-vrijgesteld ones, are left out.
	 *
	 * @param WkrAggregate $aggregate The aggregate being built.
	 *
	 * @return void
	 */
	private function addDeclarations(WkrAggregate $aggregate): void {
		foreach ($this->loadAll('WkrDeclaration') as $declaration) {
			$administrationId = trim((string)($declaration['administrationId'] ?? ''));
			$year = (int)($declaration['year'] ?? 0);
			$category = (string)($declaration['wkrCategory'] ?? '');
			if ($administrationId === '' || $year === 0 || $category === 'gericht-vrijgesteld') {
				continue;
			}

			$aggregate->selectBucket($administrationId, $year)->addDeclared($category, (float)($declaration['amount'] ?? 0));
		}
	}//end addDeclarations()

	/**
	 * Each PayrollRun's administrationId, keyed by run id (runs without an id
	 * are left out).
	 *
	 * @return array<string, string>
	 */
	private function administrationIdsByRun(): array {
		$runsById = [];
		foreach ($this->loadAll('PayrollRun') as $run) {
			$id = $this->idOf($run);
			if ($id !== '') {
				$runsById[$id] = (string)($run['administrationId'] ?? '');
			}
		}

		return $runsById;
	}//end administrationIdsByRun()

	/**
	 * A Payslip's effective administrationId: its own field, else its
	 * `payrollRunId` -> PayrollRun.administrationId; '' when neither is set.
	 *
	 * @param array<string, mixed> $payslip The payslip row.
	 * @param array<string, string> $runsById Run administrationIds keyed by run id.
	 *
	 * @return string
	 */
	private function payslipAdministrationId(array $payslip, array $runsById): string {
		$administrationId = trim((string)($payslip['administrationId'] ?? ''));
		if ($administrationId !== '') {
			return $administrationId;
		}

		$runId = (string)($payslip['payrollRunId'] ?? '');
		return trim((string)($runsById[$runId] ?? ''));
	}//end payslipAdministrationId()

	/**
	 * Derive a calendar year from a wage period (`YYYY-MM`/`YYYY-Pnn`) — the
	 * leading four-digit year prefix (the `RuleAuditService::yearFromPeriod`
	 * precedent). Returns null when unparseable.
	 *
	 * @param string $period Wage period string.
	 *
	 * @return int|null
	 */
	private static function yearFromPeriod(string $period): ?int {
		if (preg_match('/^(\d{4})/', $period, $matches) !== 1) {
			return null;
		}

		return (int)$matches[1];
	}//end yearFromPeriod()

	/**
	 * The existing WkrAssessment for (administrationId, year), or null — the
	 * idempotency probe (design.md D5, the PayrollMutationService::
	 * findExistingReport precedent).
	 *
	 * @param string $administrationId The administration.
	 * @param int $year The fiscal year.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findExistingAssessment(string $administrationId, int $year): ?array {
		foreach ($this->loadAll('WkrAssessment') as $candidate) {
			if ((string)($candidate['administrationId'] ?? '') === $administrationId
				&& (int)($candidate['year'] ?? 0) === $year
			) {
				return $candidate;
			}
		}

		return null;
	}//end findExistingAssessment()

	/**
	 * Build the base outcome array.
	 *
	 * @param string $status Outcome status (ok/failed).
	 * @param string $message Human-readable outcome message.
	 * @param array<string, mixed>|null $assessment The saved WkrAssessment, when successful.
	 *
	 * @return array<string, mixed>
	 */
	private function outcome(string $status, string $message, ?array $assessment = null): array {
		return ['status' => $status, 'message' => $message, 'assessment' => $assessment];
	}//end outcome()

	/**
	 * Convert integer cents to a euro float rounded to 2 decimals — the
	 * write-time boundary (the PayrollMutationService::euros() precedent).
	 *
	 * @param int $cents The cents amount.
	 *
	 * @return float
	 */
	private static function euros(int $cents): float {
		return round(($cents / 100), 2);
	}//end euros()

	/**
	 * The object id of a row, falling back to `@self.id`.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private function idOf(array $row): string {
		return (string)($row['id'] ?? $row['@self']['id'] ?? '');
	}//end idOf()

	/**
	 * @return string The configured humaniq register slug.
	 */
	private function register(): string {
		return $this->settingsService->getRegisterSlug();
	}//end register()
}//end class
