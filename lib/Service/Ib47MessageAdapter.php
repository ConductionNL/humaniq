<?php

/**
 * Humaniq Ib47MessageAdapter
 *
 * The adapter for the yearly report of payments to third parties (UBD,
 * formerly IB47) of one administration (filings-ib47 D2). It computes no
 * figures: the totals per payee come from the `third-party-payments` report
 * template through ThirdPartyTemplateRender. It maps them into one melding per
 * payee, rounded down to whole euros and dated on the last payment
 * (Handleiding Deel 2, 2.3.4), renders the Belastingdienst's format, validates
 * it against its XSD, and stores it on the year's ThirdPartyReport in concept.
 * What stops the report (a payee without BSN, an administration without a
 * payroll tax number) is stored as a blocking finding; UbdReportReadyGuard then
 * refuses klaarzetten.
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
 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Humaniq\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Maps the third-party payments template's totals into the IB47 message.
 *
 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-001
 */
class Ib47MessageAdapter {

	/**
	 * The app config key holding the software developer's relation number
	 * with the Belastingdienst (SWOxxxxx), the message's relNr.
	 *
	 * @var string
	 */
	public const RELNR_KEY = 'ubd_relnr';

	/**
	 * The largest amount the format carries (n1..7).
	 *
	 * @var int
	 */
	private const MAX_AMOUNT = 9999999;

	/**
	 * The payee fields the format needs, with the finding each one's absence raises.
	 *
	 * @var array<string, string>
	 */
	private const PAYEE_REQUIRED = [
		'bsn' => 'payee-without-bsn',
		'dateOfBirth' => 'payee-without-date-of-birth',
		'street' => 'payee-without-address',
		'houseNumber' => 'payee-without-address',
		'postcode' => 'payee-without-address',
		'city' => 'payee-without-address',
	];

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface     $gateway    The register plumbing.
	 * @param IAppConfig               $appConfig  The software relation number.
	 * @param LoggerInterface          $logger     The logger.
	 * @param ThirdPartyTemplateRender $figures    The totals per payee, from OpenRegister's report engine.
	 * @param IAppManager|null         $appManager The app version for versieSwPakket; 'dev' without it.
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ThirdPartyTemplateRender $figures,
		private readonly ?IAppManager $appManager = null,
	) {
	}//end __construct()

	/**
	 * Assemble (or assemble again, while in concept) the report of one
	 * administration and year.
	 *
	 * @param string $administrationId The administration.
	 * @param int    $year             The year whose payments are reported.
	 * @param string $userId           The account assembling it.
	 *
	 * @return array{status: string, reportId: string, lineCount?: int, totalAmount?: int, blockingFindings?: int, warningFindings?: int, message?: string}
	 *
	 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-001
	 */
	public function assemble(string $administrationId, int $year, string $userId): array {
		$run = new Ib47MessageRun();
		$run->administrationId = $administrationId;
		$run->year = $year;
		$run->userId = $userId;
		$run->current = $this->reportOf(administrationId: $administrationId, year: $year);

		$refusal = $this->loadTotals(run: $run);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->assembled(run: $run);
	}//end assemble()

	/**
	 * Load the engine's totals per payee into the run. Answers the outcome that
	 * stops assembling (the report is not in concept, the engine cannot render,
	 * or nothing was paid), or null when the run can be assembled.
	 *
	 * @param Ib47MessageRun $run The run, with its administration, year and current report.
	 *
	 * @return array{status: string, reportId: string, message: string}|null
	 */
	private function loadTotals(Ib47MessageRun $run): ?array {
		$reportId = (string)($run->current['id'] ?? '');
		if ($run->current !== null && (string)($run->current['status'] ?? '') !== 'concept') {
			return ['status' => 'refused-not-concept', 'reportId' => $reportId, 'message' => 'Dit overzicht is al klaargezet of verzonden; heropen het eerst.'];
		}

		if ($this->engineTotals(run: $run) === false) {
			return ['status' => 'engine-unavailable', 'reportId' => $reportId, 'message' => 'De cijfers kunnen nu niet worden berekend; probeer het later opnieuw.'];
		}

		if ($run->totals === []) {
			return ['status' => 'nothing-to-report', 'reportId' => $reportId, 'message' => 'Er zijn in ' . $run->year . ' geen betalingen aan derden geregistreerd.'];
		}

		return null;
	}//end loadTotals()

	/**
	 * Put the report engine's totals per payee on the run; false, logged, when the engine cannot render them.
	 *
	 * @param Ib47MessageRun $run The run, with its administration and year.
	 *
	 * @return bool
	 */
	private function engineTotals(Ib47MessageRun $run): bool {
		try {
			$run->totals = $this->figures->totalsPerPayee(administrationId: $run->administrationId, year: $run->year);
		} catch (RuntimeException $exception) {
			$this->logger->warning('Third-party payments report: the report engine could not render the figures', ['exception' => $exception]);
			return false;
		}

		return true;
	}//end engineTotals()

	/**
	 * Build the lines, the findings and the message, and store the report.
	 *
	 * @param Ib47MessageRun $run The report being assembled.
	 *
	 * @return array{status: string, reportId: string, lineCount: int, totalAmount: int, blockingFindings: int, warningFindings: int}
	 */
	private function assembled(Ib47MessageRun $run): array {
		$run->administration = ($this->gateway->findFiltered('hrAdministration', ['administrationId' => $run->administrationId])[0] ?? []);
		$run->findings = $this->administrationFindings($run->administration);
		$run->lines = $this->lines(run: $run);

		$payload = $this->reportPayload(run: $run);
		$saved = $this->gateway->save(payload: $payload, schema: 'ThirdPartyReport', uuid: (isset($run->current['id']) === true ? (string)$run->current['id'] : null));

		return [
			'status' => 'assembled',
			'reportId' => (string)$saved->getUuid(),
			'lineCount' => (int)$payload['lineCount'],
			'totalAmount' => (int)$payload['totalAmount'],
			'blockingFindings' => $payload['blockingFindings'],
			'warningFindings' => $payload['warningFindings'],
		];
	}//end assembled()

	/**
	 * The report to store: what was stored, the year's figures, the message
	 * when nothing blocks it, and the findings.
	 *
	 * @param Ib47MessageRun $run The report being assembled.
	 *
	 * @return array<string, mixed>
	 */
	private function reportPayload(Ib47MessageRun $run): array {
		$payload = array_merge(($run->current ?? []), [
			'administrationId' => $run->administrationId,
			'year' => $run->year,
			'status' => 'concept',
			'deadline' => ($run->year + 1) . '-01-31',
			'lineCount' => count($run->lines),
			'totalAmount' => array_sum(array_column($run->lines, 'amount')),
			'assembledAt' => gmdate('Y-m-d\TH:i:s\Z'),
			'assembledBy' => $run->userId,
		]);
		unset($payload['id'], $payload['messageXml'], $payload['messageFileName'], $payload['leveringsId']);

		if ($this->blocking($run->findings) === 0) {
			$payload = array_merge($payload, $this->message(run: $run));
		}

		return array_merge($payload, self::findingCounts(findings: $run->findings, blocking: $this->blocking($run->findings)));
	}//end reportPayload()

	/**
	 * The findings and how many of them block and warn.
	 *
	 * @param list<array<string, string>> $findings The findings.
	 * @param int                         $blocking How many block.
	 *
	 * @return array{findings: list<array<string, string>>, blockingFindings: int, warningFindings: int}
	 */
	private static function findingCounts(array $findings, int $blocking): array {
		return ['findings' => $findings, 'blockingFindings' => $blocking, 'warningFindings' => (count($findings) - $blocking)];
	}//end findingCounts()

	/**
	 * The initials as the format takes them: at most six characters, a
	 * longer value cut to five plus a hyphen (Deel 2, 4.5.4).
	 *
	 * @param string $initials The payee's initials.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-001
	 */
	public static function initials(string $initials): string {
		$initials = trim($initials);
		if (mb_strlen($initials) <= 6) {
			return $initials;
		}

		return mb_substr($initials, 0, 5) . '-';
	}//end initials()

	/**
	 * The administration's report of a year, or null.
	 *
	 * @param string $administrationId The administration.
	 * @param int    $year             The year.
	 *
	 * @return array<string, mixed>|null
	 */
	private function reportOf(string $administrationId, int $year): ?array {
		foreach ($this->gateway->findFiltered('ThirdPartyReport', ['administrationId' => $administrationId]) as $report) {
			if ((int)($report['year'] ?? 0) === $year) {
				return $report;
			}
		}

		return null;
	}//end reportOf()

	/**
	 * What stops the administration itself from reporting.
	 *
	 * @param array<string, mixed> $administration The hrAdministration.
	 *
	 * @return list<array<string, string>>
	 */
	private function administrationFindings(array $administration): array {
		$findings = [];
		if (preg_match('/^\d{9}L\d{2}$/', (string)($administration['loonheffingennummer'] ?? '')) !== 1) {
			$findings[] = ['kind' => 'administration-without-tax-number', 'severity' => 'blocking', 'message' => 'De administratie heeft geen geldig loonheffingennummer (negen cijfers, L, twee cijfers).'];
		}

		if (trim((string)($administration['postalAddress'] ?? '')) === '') {
			$findings[] = ['kind' => 'administration-without-address', 'severity' => 'blocking', 'message' => 'De administratie heeft geen postadres.'];
		}

		if (trim($this->appConfig->getValueString(Application::APP_ID, self::RELNR_KEY, '')) === '') {
			$findings[] = ['kind' => 'software-relation-number-missing', 'severity' => 'warning', 'message' => 'Het relatienummer van de softwareleverancier (SWO) is niet ingesteld; de Belastingdienst verwacht het in het bericht.'];
		}

		return $findings;
	}//end administrationFindings()

	/**
	 * One line per payee whose total is at least one euro; a payee that
	 * cannot be reported adds a blocking finding instead.
	 *
	 * @param Ib47MessageRun $run The report being assembled; its findings are appended to.
	 *
	 * @return list<array<string, string|int>>
	 */
	private function lines(Ib47MessageRun $run): array {
		$lines = [];
		foreach ($run->totals as $payeeId => $total) {
			$amount = intdiv($total['cents'], 100);
			if ($amount < 1) {
				continue;
			}

			$payee = new ReportedPayee(payeeId: (string)$payeeId, row: $this->gateway->findObjectData(uuid: (string)$payeeId, schema: 'ThirdPartyPayee'));
			$missing = $this->missing(payee: ($payee->row ?? []), amount: $amount);
			$run->findings = array_merge($run->findings, $this->payeeFindings(payee: $payee, missing: $missing));
			if ($missing === []) {
				$lines[] = self::line(run: $run, payee: $payee);
			}
		}

		return $lines;
	}//end lines()

	/**
	 * One blocking finding per kind a payee raises.
	 *
	 * @param ReportedPayee $payee   The payee.
	 * @param list<string>  $missing The finding kinds.
	 *
	 * @return list<array<string, string>>
	 */
	private function payeeFindings(ReportedPayee $payee, array $missing): array {
		$findings = [];
		foreach ($missing as $kind) {
			$findings[] = ['kind' => $kind, 'severity' => 'blocking', 'payeeId' => $payee->payeeId, 'message' => $this->missingMessage(kind: $kind, name: $payee->label())];
		}

		return $findings;
	}//end payeeFindings()

	/**
	 * The melding of one reportable payee.
	 *
	 * @param Ib47MessageRun $run   The report being assembled.
	 * @param ReportedPayee       $payee The payee, with every required field.
	 *
	 * @return array<string, string|int>
	 */
	private static function line(Ib47MessageRun $run, ReportedPayee $payee): array {
		$row = (array)$payee->row;
		$total = $run->totals[$payee->payeeId];

		return [
			'meldingsId' => substr(hash('sha256', $run->administrationId . '|' . $run->year . '|' . $payee->payeeId), 0, 32),
			'amount' => intdiv($total['cents'], 100),
			'paidOn' => $total['last'],
			'lastName' => (string)$row['lastName'],
			'prefix' => (string)($row['prefix'] ?? ''),
			'initials' => self::initials((string)($row['initials'] ?? '')),
			'dateOfBirth' => (string)$row['dateOfBirth'],
			'street' => (string)$row['street'],
			'houseNumber' => (string)$row['houseNumber'],
			'houseNumberAddition' => (string)($row['houseNumberAddition'] ?? ''),
			'postcode' => (string)$row['postcode'],
			'city' => (string)$row['city'],
			'country' => (string)($row['country'] ?? 'NL'),
			'bsn' => (string)$row['bsn'],
		];
	}//end line()

	/**
	 * The finding kinds a payee raises, without duplicates.
	 *
	 * @param array<string, mixed> $payee  The ThirdPartyPayee ([] when it does not resolve).
	 * @param int                  $amount The payee's reported amount.
	 *
	 * @return list<string>
	 */
	private function missing(array $payee, int $amount): array {
		if ($this->named($payee) === false) {
			return ['payee-not-found'];
		}

		$kinds = [];
		foreach (self::PAYEE_REQUIRED as $field => $kind) {
			if (trim((string)($payee[$field] ?? '')) === '') {
				$kinds[$kind] = true;
			}
		}

		if ($amount > self::MAX_AMOUNT) {
			$kinds['amount-too-large'] = true;
		}

		return array_keys($kinds);
	}//end missing()

	/**
	 * Whether the payee was found with a last name and initials.
	 *
	 * @param array<string, mixed> $payee The payee, empty when not found.
	 *
	 * @return bool
	 */
	private function named(array $payee): bool {
		return $payee !== [] && trim((string)($payee['lastName'] ?? '')) !== '' && trim((string)($payee['initials'] ?? '')) !== '';
	}//end named()

	/**
	 * The Dutch message of a payee finding.
	 *
	 * @param string $kind The finding kind.
	 * @param string $name The payee's name.
	 *
	 * @return string
	 */
	private function missingMessage(string $kind, string $name): string {
		return match ($kind) {
			'payee-without-bsn' => $name . ' heeft geen BSN.',
			'payee-without-date-of-birth' => $name . ' heeft geen geboortedatum.',
			'payee-without-address' => $name . ' heeft geen volledig adres (straat, huisnummer, postcode, plaats).',
			'amount-too-large' => 'Het totaal van ' . $name . ' past niet in het formaat (meer dan 9.999.999 euro).',
			default => 'Ontvanger ' . $name . ' is niet gevonden of mist naam of voorletters.',
		};
	}//end missingMessage()

	/**
	 * The rendered, validated message and its delivery fields; a message
	 * that does not validate adds a blocking finding instead.
	 *
	 * @param Ib47MessageRun $run The report being assembled; its findings are appended to.
	 *
	 * @return array<string, string>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) UbdMessage is a stateless renderer and validator.
	 */
	private function message(Ib47MessageRun $run): array {
		$now = new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam'));
		$leveringsId = 'UBD' . $run->year . $now->format('YmdHis');
		$taxNumber = (string)$run->administration['loonheffingennummer'];
		$xml = UbdMessage::render(
			header: [
				'aanmaakmoment' => $now->format('Y-m-d\TH:i:s'),
				'leveringsId' => $leveringsId,
				'relNr' => trim($this->appConfig->getValueString(Application::APP_ID, self::RELNR_KEY, '')),
				'software' => 'humaniq',
				'softwareVersion' => $this->softwareVersion(),
				'name' => mb_substr(trim((string)($run->administration['name'] ?? '')), 0, 200),
				'loonheffingennummer' => $taxNumber,
				'postalAddress' => mb_substr(trim((string)$run->administration['postalAddress']), 0, 250),
			],
			lines: $run->lines
		);

		$errors = UbdMessage::errors($xml);
		if ($errors !== []) {
			$this->logger->warning('Ib47MessageAdapter: the UBD message does not validate: ' . implode('; ', $errors));
			$run->findings[] = ['kind' => 'message-invalid', 'severity' => 'blocking', 'message' => 'Het bericht voldoet niet aan het XSD van de Belastingdienst: ' . implode('; ', $errors)];
			return [];
		}

		return ['messageXml' => $xml, 'messageFileName' => 'UBD_' . $taxNumber . '_' . $leveringsId . '.xml', 'leveringsId' => $leveringsId];
	}//end message()

	/**
	 * The number of blocking findings.
	 *
	 * @param list<array<string, string>> $findings The findings.
	 *
	 * @return int
	 */
	private function blocking(array $findings): int {
		return count(array_filter($findings, static fn (array $f): bool => $f['severity'] === 'blocking'));
	}//end blocking()

	/**
	 * The installed humaniq version, or 'dev'.
	 *
	 * @return string
	 */
	private function softwareVersion(): string {
		$version = ($this->appManager?->getAppVersion(Application::APP_ID) ?? '');
		return $version === '' ? 'dev' : mb_substr($version, 0, 27);
	}//end softwareVersion()

}//end class
